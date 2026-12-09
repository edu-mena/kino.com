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
