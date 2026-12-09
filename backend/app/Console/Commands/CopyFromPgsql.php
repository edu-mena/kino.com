<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copia os dados de um Postgres (ligação `pgsql_source`, variáveis
 * SOURCE_DB_*) para a base por omissão, uma MariaDB já migrada. Serve a
 * migração Fly → Hostinger (docs/migracao-hostinger/08a-dados-fly.md).
 *
 *   SOURCE_DB_PORT=5433 SOURCE_DB_DATABASE=luku_prod SOURCE_DB_PASSWORD=luku \
 *   DB_CONNECTION=mariadb DB_PORT=3307 DB_DATABASE=luku_prod ... \
 *   php artisan luku:copy-from-pgsql --force \
 *     --rewrite-from=https://luku-media.fly.storage.tigris.dev/ --rewrite-to=https://api.luku.ao/storage/
 *
 * Apaga (truncate) as tabelas copiadas do destino. Fica de fora o estado
 * efémero (fila, cache, sessões) e a tabela `migrations` do destino.
 */
class CopyFromPgsql extends Command
{
    protected $signature = 'luku:copy-from-pgsql
        {--rewrite-from=* : Início de URL a trocar nas colunas de texto e JSON (repetível)}
        {--rewrite-to= : Novo início para os URLs de --rewrite-from}
        {--chunk=1000 : Linhas por insert}
        {--force : Não pede confirmação antes de apagar os dados do destino}';

    protected $description = 'Copia os dados do Postgres (pgsql_source) para a MariaDB por omissão, já migrada';

    private const SOURCE = 'pgsql_source';

    private const SKIP = ['migrations', 'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'sessions'];

    private const TEXT_TYPES = ['varchar', 'text', 'bpchar', 'char', 'json', 'jsonb'];

    private const ORDERABLE_SKIP = ['json'];

    /** @var array<string, string> */
    private array $rewrite = [];

    private int $rewritten = 0;

    public function handle(): int
    {
        $source = DB::connection(self::SOURCE);
        $target = DB::connection();

        if (! in_array($target->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->error("O destino tem de ser MariaDB (DB_CONNECTION=mariadb); é {$target->getDriverName()}.");

            return self::FAILURE;
        }

        if (! $this->parseRewrite()) {
            return self::FAILURE;
        }

        try {
            $sourceMigrations = $source->table('migrations')->pluck('migration')->all();
        } catch (Throwable $e) {
            $this->error('Não consegui ler a origem: '.strtok($e->getMessage(), "\n"));

            return self::FAILURE;
        }
        $missing = array_values(array_diff($sourceMigrations, $target->table('migrations')->pluck('migration')->all()));
        if ($missing !== []) {
            $this->error('A origem tem migrations que o destino não tem. Corre `php artisan migrate` no destino:');
            foreach ($missing as $migration) {
                $this->line("  {$migration}");
            }

            return self::FAILURE;
        }

        $tables = collect($source->getSchemaBuilder()->getTables('public'))
            ->pluck('name')
            ->reject(fn (string $t) => in_array($t, self::SKIP, true))
            ->sort()
            ->values();
        $targetTables = collect($target->getSchemaBuilder()->getTables($target->getDatabaseName()))->pluck('name')->flip();

        $this->line(sprintf(
            'Origem %s:%s/%s (%d migrations), destino %s:%s/%s, %d tabelas.',
            $source->getConfig('host'), $source->getConfig('port'), $source->getDatabaseName(), count($sourceMigrations),
            $target->getConfig('host'), $target->getConfig('port'), $target->getDatabaseName(), $tables->count(),
        ));

        if (! $this->option('force') && ! $this->confirm("Apagar os dados destas tabelas em {$target->getDatabaseName()} e copiar da origem?")) {
            return self::FAILURE;
        }

        $report = [];
        $target->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $report[] = isset($targetTables[$table])
                    ? $this->copyTable($source, $target, $table)
                    : [$table, $source->table($table)->count(), '—', 'sem tabela no destino'];
            }
        } finally {
            $target->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $bad = array_filter($report, fn (array $r) => $r[1] !== $r[2] || $r[3] !== 0);
        $this->table(['Tabela', 'Origem', 'Destino', 'Falhas'], array_map(
            fn (array $r) => in_array($r, $bad, true) ? array_map(fn ($v) => "<comment>{$v}</comment>", $r) : $r,
            $report,
        ));
        $this->line(sprintf(
            'Linhas: %d na origem, %d no destino. URLs trocados: %d valores.',
            array_sum(array_column($report, 1)),
            array_sum(array_map(fn ($r) => is_int($r[2]) ? $r[2] : 0, $report)),
            $this->rewritten,
        ));

        if ($bad !== []) {
            $this->error(count($bad).' tabela(s) com diferenças ou falhas (a amarelo).');

            return self::FAILURE;
        }
        $this->info('Cópia completa: todas as contagens batem certo.');

        return self::SUCCESS;
    }

    private function parseRewrite(): bool
    {
        $from = array_values(array_filter((array) $this->option('rewrite-from'), fn ($p) => is_string($p) && $p !== ''));
        $to = (string) $this->option('rewrite-to');

        if (($from === []) !== ($to === '')) {
            $this->error('--rewrite-from e --rewrite-to usam-se juntos.');

            return false;
        }
        foreach ($from as $prefix) {
            $this->rewrite[$prefix] = $to;
            // JSON gravado pelo json_encode do PHP escapa as barras (`https:\/\/…`).
            $this->rewrite[str_replace('/', '\/', $prefix)] = str_replace('/', '\/', $to);
        }

        return true;
    }

    /** @return array{0: string, 1: int, 2: int, 3: int|string} */
    private function copyTable(Connection $source, Connection $target, string $table): array
    {
        $sourceColumns = collect($source->getSchemaBuilder()->getColumns($table))->keyBy('name');
        $targetColumns = collect($target->getSchemaBuilder()->getColumns($table))
            ->filter(fn (array $c) => empty($c['generation']))
            ->keyBy('name');

        $columns = $sourceColumns->keys()->intersect($targetColumns->keys())->values()->all();
        foreach ($sourceColumns->keys()->diff($targetColumns->keys()) as $lost) {
            $this->warn("  {$table}.{$lost} não existe no destino: fica de fora.");
        }

        $types = $sourceColumns->only($columns)->map(fn (array $c) => strtolower($c['type_name']));
        $text = $types->filter(fn ($t) => in_array($t, self::TEXT_TYPES, true))->keys()->flip()->all();
        $timestampTz = $types->filter(fn ($t) => $t === 'timestamptz')->keys()->flip()->all();
        $binary = $types->filter(fn ($t) => $t === 'bytea')->keys()->flip()->all();

        $primary = collect($source->getSchemaBuilder()->getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];

        $target->table($table)->truncate();

        $failures = 0;
        $insert = function (array $rows) use ($target, $table, $primary, &$failures): void {
            try {
                $target->table($table)->insert($rows);

                return;
            } catch (QueryException) {
                // Um bloco falhou: repete linha a linha para isolar as culpadas.
            }
            foreach ($rows as $row) {
                try {
                    $target->table($table)->insert($row);
                } catch (QueryException $e) {
                    $failures++;
                    $id = $primary === [] ? '?' : implode('/', array_map(fn ($c) => (string) $row[$c], $primary));
                    $this->warn("  {$table} #{$id}: ".($e->errorInfo[2] ?? strtok($e->getMessage(), "\n")));
                }
            }
        };

        $convert = fn ($chunk) => $chunk
            ->map(fn (object $row) => $this->convertRow((array) $row, $text, $timestampTz, $binary))
            ->all();

        $chunk = max(1, (int) $this->option('chunk'));
        $query = $source->table($table)->select($columns);
        if (count($primary) === 1) {
            $query->chunkById($chunk, fn ($rows) => $insert($convert($rows)), $primary[0]);
        } else {
            $order = $primary ?: $types->reject(fn ($t) => in_array($t, self::ORDERABLE_SKIP, true))->keys()->all();
            foreach ($order as $column) {
                $query->orderBy($column);
            }
            $query->chunk($chunk, fn ($rows) => $insert($convert($rows)));
        }

        return [$table, $source->table($table)->count(), $target->table($table)->count(), $failures];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $text
     * @param  array<string, int>  $timestampTz
     * @param  array<string, int>  $binary
     * @return array<string, mixed>
     */
    private function convertRow(array $row, array $text, array $timestampTz, array $binary): array
    {
        foreach ($row as $column => $value) {
            if ($value === null) {
                continue;
            }
            if (isset($binary[$column]) && is_resource($value)) {
                $row[$column] = stream_get_contents($value);
            } elseif (isset($timestampTz[$column])) {
                // A MariaDB não aceita o sufixo de fuso (`+00`).
                $row[$column] = Carbon::parse($value)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            } elseif ($this->rewrite !== [] && isset($text[$column]) && is_string($value)) {
                $new = strtr($value, $this->rewrite);
                if ($new !== $value) {
                    $this->rewritten++;
                    $row[$column] = $new;
                }
            }
        }

        return $row;
    }
}
