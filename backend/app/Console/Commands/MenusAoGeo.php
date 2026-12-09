<?php

namespace App\Console\Commands;

use App\Models\RestaurantImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repõe as coordenadas revistas à mão dos restaurantes importados do
 * menus.ao (OSM, Ver Angola e moradas, 2026-10-12). O importador só traz as
 * coordenadas que o próprio menus.ao publica, e um `--refresh` volta a
 * escrevê-las por cima. O ficheiro guarda também a confiança de cada pino
 * em `restaurant_imports.stats.geo` (exato, proximo, zona, nenhuma).
 * Restaurantes já ativados são do dono: nunca lhes mexe.
 *
 *   php artisan menus-ao:geo --dry-run
 *   php artisan menus-ao:geo
 */
class MenusAoGeo extends Command
{
    protected $signature = 'menus-ao:geo
        {file=database/data/menus-ao-geo.json : JSON com slug, lat, lng, precision e source}
        {--dry-run : Só conta, sem gravar}';

    protected $description = 'Repõe as coordenadas dos restaurantes importados do menus.ao';

    public function handle(): int
    {
        $path = base_path($this->argument('file'));
        if (! is_file($path)) {
            $this->error("Ficheiro não encontrado: {$path}");

            return self::FAILURE;
        }

        $rows = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $imports = RestaurantImport::query()
            ->with('restaurant')
            ->where('source', RestaurantImport::SOURCE_MENUS_AO)
            ->get()
            ->keyBy('source_slug');

        $dryRun = (bool) $this->option('dry-run');
        $counts = ['atualizados' => 0, 'sem coordenadas' => 0, 'ativados (saltados)' => 0, 'não importados' => 0];

        foreach ($rows as $row) {
            $import = $imports->get($row['slug']);
            if (! $import?->restaurant) {
                $counts['não importados']++;
                $this->warn("Não importado: {$row['slug']}");

                continue;
            }
            if ($import->activated_at) {
                $counts['ativados (saltados)']++;

                continue;
            }

            $hasCoords = $row['lat'] !== null && $row['lng'] !== null;
            $counts[$hasCoords ? 'atualizados' : 'sem coordenadas']++;
            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($import, $row, $hasCoords) {
                if ($hasCoords) {
                    $import->restaurant->forceFill(['lat' => $row['lat'], 'lng' => $row['lng']])->save();
                }
                $import->update(['stats' => [
                    ...($import->stats ?? []),
                    'geo' => ['precision' => $row['precision'], 'source' => $row['source']],
                ]]);
            });
        }

        $this->table(array_keys($counts), [array_values($counts)]);
        if ($dryRun) {
            $this->info('Ensaio: nada foi gravado.');
        }

        return self::SUCCESS;
    }
}
