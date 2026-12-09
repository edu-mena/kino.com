# Passo 3: sem Redis, Horizon nem Reverb (fila, cache, agenda e Pusher)

**Objetivo:** o backend funciona só com MariaDB e cron. Os jobs, como push e emails, correm logo a seguir à resposta, e o tempo real vai pelo Pusher. **No Fly nada muda:** tudo o que é novo liga-se por variáveis de ambiente.

## Tarefas
1. Confirma que existem as migrations das tabelas `jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks` e `sessions`. Se faltar alguma, cria-a.
2. **Drenar a fila depois da resposta.** Cria uma flag de configuração `queue.drain_after_response`, que lê `QUEUE_DRAIN_AFTER_RESPONSE` e vale `false` por omissão. Quando estiver ativa:
   - num pedido HTTP, ouve `Illuminate\Queue\Events\JobQueued` e regista que houve pelo menos um job;
   - em `app()->terminating(...)`, se houve jobs, chama `ignore_user_abort(true)` e `set_time_limit(60)`, e corre `Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--stop-when-empty' => true, '--max-time' => 20, '--tries' => 3])`;
   - em consola nunca faz nada.

   Só há a fila `default`. Escreve um teste de feature: um pedido que despacha um job, seguido de `$this->app->terminate()`, deixa o job processado.
3. **Agenda** (`routes/console.php`). Quando `SCHEDULE_QUEUE_WORKER=true`:
   - `Schedule::command('queue:work database --queue=default --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5)`;
   - `Schedule::command('status:check --quiet')->everyMinute()->withoutOverlapping(2)`.

   O cron da Hostinger corre só o `schedule:run`.
4. **Verificações de estado** (`app/Services/Status/HealthChecks.php`, `config/status.php`). Não verifiques serviços que não estejam configurados: Redis e Horizon só se `QUEUE_CONNECTION` ou `CACHE_STORE` forem `redis`, Reverb só se `BROADCAST_CONNECTION=reverb`. Com a fila `database`, acrescenta esta verificação: o job pendente mais antigo há mais de 5 min conta como degradado. Atualiza os testes.
5. **Pusher.** O `config/broadcasting.php` já tem a ligação `pusher` e o `pusher/pusher-php-server` já está no `composer.lock`. Confirma que `app/Events/NotificationCreated.php` e a rota `/broadcasting/auth` (Sanctum) funcionam com `BROADCAST_CONNECTION=pusher`. Sem chaves, um teste com `Broadcast::fake`/`Event::fake` chega.
6. Cria `backend/.env.hostinger.example` a partir de `backend/.env.production.example`, com:
   - `DB_CONNECTION=mariadb`, `DB_HOST=localhost`, `DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` em branco;
   - `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`;
   - `QUEUE_DRAIN_AFTER_RESPONSE=true`, `SCHEDULE_QUEUE_WORKER=true`;
   - `BROADCAST_CONNECTION=pusher`, `PUSHER_APP_ID`/`KEY`/`SECRET` em branco, `PUSHER_APP_CLUSTER=eu`;
   - `APP_URL=https://api.luku.ao`.

   Tira as linhas de `REDIS_*`, `REVERB_*` e `AWS_*`. Os discos de ficheiros ficam para o passo 4. Comenta cada grupo numa linha.
7. Corre os testes afetados e, no fim, a suite completa em MariaDB.

## Registo
- 2026-12-09: as 6 tabelas já existiam (`0001_01_01_*`). Drenagem em `App\Support\DrainQueueAfterResponse`, ligada no `AppServiceProvider` só fora da consola; as flags estão em `config/queue.php` (`drain_after_response`, `schedule_worker`), porque com `config:cache` um `env()` no `routes/console.php` dava null.
- Status: Redis e Horizon só com a fila `redis`/`failover`, como já acontecia no Fly; não existia verificação do Reverb. Com a fila `database`, um job pendente (por reservar, ou reservado há mais que o `retry_after`) há mais de `STATUS_QUEUE_MAX_WAIT`=5 min faz falhar `queue`, e "Notificações" passa a ter problemas. Não há um estado "degradado" à parte.
- Pusher: o Laravel 13 não tem `Broadcast::fake`, por isso o teste usa o driver `pusher` real com um handler Guzzle simulado (assinatura HMAC no `/broadcasting/auth` e `notification.created` enviado para `api-eu.pusher.com`).
- `.env.hostinger.example` sem `FILESYSTEM_DISK`/`DOCUMENTS_DISK`/`R2_*` (ficam para o passo 4) e sem `DB_URL`. `PUSHER_HOST/PORT/SCHEME` ficam de fora porque, vazios, estragavam o host e a porta calculados.
- Suite MariaDB 545/545; os testes afetados também passam em Postgres (20/20).
