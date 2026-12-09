<?php

use App\Services\Status\HealthChecks;
use App\Services\Status\StatusMonitor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

test('verificações: base de dados e cache OK, erro HTTP da API e site em baixo ficam isolados', function () {
    config(['status.web_url' => 'https://www.luku.test', 'status.api_url' => 'https://api.luku.test/api/v1/restaurants']);
    Http::fake([
        'api.luku.test/*' => Http::response(['message' => 'Server Error'], 500),
        'www.luku.test*' => fn () => throw new ConnectionException('Connection timed out'),
    ]);

    $results = app(HealthChecks::class)->run();

    expect($results['database']['ok'])->toBeTrue()
        ->and($results['cache']['ok'])->toBeTrue()
        ->and($results['queue']['ok'])->toBeTrue() // fila `sync` nos testes
        ->and($results['web'])->toMatchArray(['ok' => false])
        ->and($results['web']['error'])->toContain('Connection timed out')
        ->and($results['api']['error'])->toContain('HTTP 500');
});

test('cache e fila com failover: Redis primeiro, base de dados como reserva', function () {
    expect(config('cache.stores.failover.stores'))->toBe(['redis', 'database'])
        ->and(config('queue.connections.failover.connections'))->toBe(['redis', 'database']);
});

function pendingJob(int $availableMinutesAgo, ?int $reservedMinutesAgo = null): void
{
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => $reservedMinutesAgo === null ? 0 : 1,
        'reserved_at' => $reservedMinutesAgo === null ? null : now()->subMinutes($reservedMinutesAgo)->getTimestamp(),
        'available_at' => now()->subMinutes($availableMinutesAgo)->getTimestamp(),
        'created_at' => now()->subMinutes($availableMinutesAgo)->getTimestamp(),
    ]);
}

test('fila database (Hostinger): sem Redis nem Horizon, e trabalhos recentes ou em curso não contam', function () {
    config(['queue.default' => 'database']);
    Http::fake();
    Redis::spy();
    pendingJob(2);                          // à espera há 2 min
    pendingJob(10, reservedMinutesAgo: 0);  // um worker está a tratá-lo agora
    pendingJob(-3);                         // adiado para daqui a 3 min

    $results = app(HealthChecks::class)->run();

    expect($results['queue']['ok'])->toBeTrue();
    Redis::shouldNotHaveReceived('connection');
});

test('fila database: trabalho pendente há mais de 5 min conta como problema nas notificações', function () {
    config(['queue.default' => 'database']);
    Http::fake();
    pendingJob(7);

    $results = app(HealthChecks::class)->run();

    expect($results['queue']['ok'])->toBeFalse()
        ->and($results['queue']['error'])->toContain('espera há 7 min')
        ->and(app(StatusMonitor::class)->failingComponents($results))->toBe(['notifications']);
});

test('fila database: reservado há mais que o retry_after (worker morreu) volta a contar como pendente', function () {
    config(['queue.default' => 'database']);
    Http::fake();
    pendingJob(8, reservedMinutesAgo: 6);

    expect(app(HealthChecks::class)->run()['queue']['ok'])->toBeFalse();
});
