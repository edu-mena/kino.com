<?php

use App\Support\DrainQueueAfterResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['queue.default' => 'database']);

    Route::post('/_teste/fila', function () {
        dispatch(function () {
            Cache::put('teste-fila-drenada', true, 60);
        });

        return response()->json(['ok' => true]);
    });
});

test('a drenagem depois da resposta vem desligada por omissão', function () {
    expect(config('queue.drain_after_response'))->toBeFalse();
});

test('com a flag, um pedido que põe um job na fila deixa-o processado depois da resposta', function () {
    config(['queue.drain_after_response' => true]);
    // O que o arranque faz num pedido HTTP real (os testes correm em consola).
    app(DrainQueueAfterResponse::class)->register();

    $this->postJson('/_teste/fila')->assertOk();
    $this->app->terminate();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(Cache::get('teste-fila-drenada'))->toBeTrue();
});

test('em consola nunca liga, mesmo com a flag: o job fica para o cron', function () {
    config(['queue.drain_after_response' => true]);
    app(DrainQueueAfterResponse::class)->registerIfEnabled();

    $this->postJson('/_teste/fila')->assertOk();
    $this->app->terminate();

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(Cache::get('teste-fila-drenada'))->toBeNull();
});
