<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;

/**
 * Hospedagem sem processos permanentes (Hostinger): não há worker à escuta,
 * por isso um pedido HTTP que pôs trabalhos na fila `database` (push, emails)
 * processa-os ele próprio, depois de a resposta já ter saído para o cliente.
 * O que sobrar (falhas, tentativas seguintes) apanha-o o `queue:work` da
 * agenda, a cada minuto (routes/console.php, SCHEDULE_QUEUE_WORKER).
 *
 * Desligado por omissão (QUEUE_DRAIN_AFTER_RESPONSE): no Fly quem processa a
 * fila é o Horizon.
 */
class DrainQueueAfterResponse
{
    private bool $jobsQueued = false;

    public function __construct(private readonly Application $app) {}

    /** No arranque da app: só liga num pedido HTTP com a flag ativa. */
    public function registerIfEnabled(): void
    {
        if (config('queue.drain_after_response') && ! $this->app->runningInConsole()) {
            $this->register();
        }
    }

    public function register(): void
    {
        Event::listen(JobQueued::class, function () {
            $this->jobsQueued = true;
        });

        $this->app->terminating(fn () => $this->drain());
    }

    private function drain(): void
    {
        if (! $this->jobsQueued) {
            return;
        }
        $this->jobsQueued = false;

        // A resposta já foi entregue (fastcgi/litespeed_finish_request): o
        // cliente pode fechar a ligação sem matar o processamento.
        ignore_user_abort(true);
        set_time_limit(60);

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'default',
            '--stop-when-empty' => true,
            '--max-time' => 20,
            '--tries' => 3,
        ]);
    }
}
