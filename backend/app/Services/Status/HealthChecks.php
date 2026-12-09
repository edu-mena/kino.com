<?php

namespace App\Services\Status;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * As verificações internas por trás da página de estado. Cada uma corre
 * isolada (uma exceção numa nunca impede as outras) e devolve sempre o erro
 * exato — esse texto só chega ao operador (email/painel de sistema), nunca à
 * API pública.
 */
class HealthChecks
{
    /** @return array<string, array{ok: bool, error: ?string, ms: int}> */
    public function run(): array
    {
        return [
            'database' => $this->measure(fn () => DB::select('select 1')),
            'cache' => $this->measure(fn () => $this->checkCache()),
            'queue' => $this->measure(fn () => $this->checkQueue()),
            'web' => $this->measure(fn () => $this->checkUrl((string) config('status.web_url'))),
            'api' => $this->measure(fn () => $this->checkUrl((string) config('status.api_url'))),
        ];
    }

    /** @return array{ok: bool, error: ?string, ms: int} */
    private function measure(callable $check): array
    {
        $start = hrtime(true);
        try {
            $check();
            $result = ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $result = ['ok' => false, 'error' => $this->describe($e)];
        }

        return $result + ['ms' => (int) ((hrtime(true) - $start) / 1_000_000)];
    }

    private function checkCache(): void
    {
        $key = 'status-check:'.bin2hex(random_bytes(4));
        Cache::put($key, 'ok', 10);
        if (Cache::pull($key) !== 'ok') {
            throw new \RuntimeException('A cache aceitou a escrita mas não devolveu o valor.');
        }
    }

    /**
     * Só verifica o que está configurado (na Hostinger não há Redis, Horizon
     * nem Reverb):
     * - fila com Redis (Fly, `redis`/`failover`): a fila é o Horizon, tem de
     *   haver pelo menos um supervisor vivo, senão os trabalhos (push,
     *   emails) ficam parados;
     * - fila `database` (Hostinger): o trabalho pendente mais antigo não pode
     *   esperar mais de `status.queue_max_wait_minutes` — se esperar, nem a
     *   drenagem depois da resposta nem o cron o apanharam.
     */
    private function checkQueue(): void
    {
        $default = config('queue.default');
        $usesRedis = $default === 'redis'
            || ($default === 'failover' && in_array('redis', (array) config('queue.connections.failover.connections'), true));

        if ($usesRedis) {
            Redis::connection()->ping();

            if (app(MasterSupervisorRepository::class)->all() === []) {
                throw new \RuntimeException('Nenhum supervisor do Horizon ativo — a fila não está a ser processada.');
            }

            return;
        }

        if ($default === 'database') {
            $this->checkDatabaseQueueBacklog();
        }
    }

    /** Pendente = por reservar, ou reservado há mais que o `retry_after` (o
     * processo que o tinha morreu e outro worker ainda não o apanhou). */
    private function checkDatabaseQueueBacklog(): void
    {
        $queue = (array) config('queue.connections.database');
        $now = now()->getTimestamp();
        $retryAfter = (int) ($queue['retry_after'] ?? 90);

        $oldest = DB::connection($queue['connection'] ?? null)
            ->table($queue['table'] ?? 'jobs')
            ->where('available_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<=', $now - $retryAfter))
            ->min('available_at');

        $maxWait = (int) config('status.queue_max_wait_minutes', 5);
        if ($oldest !== null && $now - (int) $oldest > $maxWait * 60) {
            $minutes = intdiv($now - (int) $oldest, 60);
            throw new \RuntimeException("Fila atrasada: o trabalho pendente mais antigo espera há {$minutes} min (o cron com o schedule:run está a correr?).");
        }
    }

    private function checkUrl(string $url): void
    {
        $response = Http::timeout((int) config('status.http_timeout', 8))
            ->withHeaders(['User-Agent' => 'LukuStatusMonitor/1.0'])
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException("HTTP {$response->status()} em {$url}");
        }
    }

    private function describe(Throwable $e): string
    {
        return class_basename($e).': '.mb_strimwidth($e->getMessage(), 0, 500, '…');
    }
}
