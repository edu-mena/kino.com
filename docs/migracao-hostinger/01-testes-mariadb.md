# Passo 1: testes e migrations em MariaDB

**Objetivo:** `migrate:fresh` funciona em MariaDB e em Postgres, e fica gravada a lista de testes que falham em MariaDB. Neste passo **não mexes no código da app**, só em migrations e na configuração de testes.

## Tarefas
1. O serviço `mariadb` já está no `backend/docker-compose.yml` (por commitar): imagem `mariadb:11.8`, porta 3307, base `luku_test`, utilizador `luku`/`luku`.
   - Ajusta a tag da imagem à versão do servidor da Hostinger, que o utilizador indica no prompt.
   - Arranca com `cd backend && docker compose up -d mariadb`. Se o Docker não responder, pede ao utilizador para abrir o Docker Desktop.
2. Em `backend/config/database.php`, garante que a ligação `mariadb` usa `utf8mb4` e `utf8mb4_unicode_ci` por omissão. Assim um dump local importa num servidor de versão mais antiga.
3. No `backend/phpunit.xml`, a base de testes passa a ser `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=luku_test`. Não uses `force="true"`. Confirma que o guarda em `tests/TestCase.php` aceita `luku_test`.
4. Torna portáveis as migrations abaixo. Em MariaDB, um `enum` do Laravel é um ENUM nativo, por isso para mudar os valores usa `$table->enum(...)->change()`; em Postgres mantém o SQL atual. Distingue com `DB::getDriverName()`. Para saber os valores atuais do enum, faz grep na migration que cria a tabela.
   - `2026_09_26_090001_add_no_show_status_to_reservations_table.php`: CHECK `reservations_status_check`.
   - `2026_10_10_090100_add_follower_updates_to_notifications.php`: CHECK com `kind::text`.
   - `2026_10_14_090000_add_two_factor_to_users.php` (linhas 60–65): CHECK com `event::text`.
   - `2026_09_30_090000_add_buffet_to_menu_items_table.php`: troca o `ALTER COLUMN price DROP/SET NOT NULL` por `->nullable()->change()`, que funciona nos dois motores. Mantém a precisão original da coluna.
   - `2026_09_13_015852_create_notifications_table.php`: o CHECK `notifications_scope_check` deve funcionar em MariaDB. Confirma.
   - `2026_10_10_090000_replace_user_favorites_with_restaurant_follows.php`: o INSERT…SELECT deve ser portável. Confirma.
5. Corre `migrate:fresh --force` em MariaDB, na base `luku_test` (regra 4 do contexto), e em Postgres (`DB_CONNECTION=pgsql DB_PORT=5433 DB_DATABASE=luku_test`). As duas têm de passar. Corrige outras migrations que falhem.
6. Corre a suite completa em MariaDB uma única vez. Grava em `docs/migracao-hostinger/falhas-mariadb.txt` só o nome de cada teste que falha e a primeira linha do erro.
7. Grep rápido por datas depois de 2038 (`addYears(`, `2099`, `9999-`): em MySQL/MariaDB o tipo TIMESTAMP acaba em 2038-01-19. Anota no mesmo ficheiro o que encontrares, sem corrigir.

## Pronto quando
- `migrate:fresh` passa nos dois motores;
- o ficheiro `falhas-mariadb.txt` existe;
- o commit está feito.

## Registo
- 2026-12-09: imagem `mariadb:12.3` (servidor Hostinger: 12.3.4-MariaDB-log). `config/database.php` já tinha utf8mb4/utf8mb4_unicode_ci; `phpunit.xml` passou para mariadb:3307. O guarda do TestCase aceita `luku_test`.
- Migrations: enum por driver (reservations.status, notifications.kind, system_security_events.event), `price` com `decimal(10,2)->nullable()->change()`. CHECK `scope` e INSERT…SELECT funcionam tal como estão.
- Também corrigidas: 2 índices únicos com nome automático acima de 64 caracteres ganharam nome explícito (em Postgres de produção mantêm o nome truncado antigo); `device_tokens.token` → `text` em MariaDB exige índice próprio em `user_id` para a FK e o único passa a HASH.
- `migrate:fresh` passa em MariaDB e em Postgres. Correr `artisan` contra a MariaDB local precisa de `CACHE_STORE=array` (o `.env` usa Redis).
- Suite em MariaDB: 485/536 passam; 51 falhas em `falhas-mariadb.txt` (39 `pg_advisory_xact_lock`, 8 SQL Postgres, 4 asserções). Nenhuma data depois de 2038.
