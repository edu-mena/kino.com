# Passo 2: código da app portável entre MariaDB e Postgres

**Objetivo:** a suite inteira passa em MariaDB e continua a passar em Postgres.

## Tarefas
1. Lê `docs/migracao-hostinger/falhas-mariadb.txt`, que vem do passo 1.
2. Corrige estes pontos, que já se sabe serem específicos do Postgres:
   - `app/Http/Controllers/Api/V1/RestaurantController.php:76` e `app/Console/Commands/ImportMenuFile.php:38`: troca `where(..., 'ilike', ...)` por `whereLike(..., caseSensitive: false)`.
   - `app/Http/Middleware/EnsureIdempotency.php:~48`: o `pg_advisory_xact_lock` fica só em Postgres. Em MariaDB usa `GET_LOCK(?, 10)` com uma chave `sha1` de 40 caracteres e `RELEASE_LOCK` num `finally`. O `GET_LOCK` é por sessão e não por transação, por isso lê as linhas 30–90 para pôr o release no sítio certo.
   - `app/Services/CustomerLoyaltyService.php:90,95`: troca `SUM(x) FILTER (WHERE c)` por `SUM(CASE WHEN c THEN x ELSE 0 END)`, que é portável.
   - `app/Services/CustomerLoyaltyService.php:100`: a chave construída com `||` e `::text` fica só em Postgres. Em MariaDB usa `COALESCE(CONCAT('user:', t.user_id), CONCAT('email:', LOWER(NULLIF(t.customer_email,''))), CONCAT('phone:', NULLIF(t.customer_phone,'')))`. O `CONCAT` do MySQL devolve NULL quando um argumento é NULL, o que dá a mesma semântica.
   - `app/Services/Status/StatusMonitor.php:176-177`: `excluded.ok_minutes` só existe em Postgres. Em MariaDB usa `VALUES(ok_minutes)`.
   - `app/Services/Engagement/EngagementNotifier.php:~211`: confirma que usa `insertOrIgnore`/`upsert`, que são portáveis, e não SQL cru.
3. Corrige o resto da lista de falhas. Causas típicas:
   - comparações que em MariaDB ignoram maiúsculas e minúsculas;
   - NULLs, que em MariaDB aparecem primeiro num ORDER BY ASC;
   - booleanos lidos como `0`/`1` (resolve com casts no model);
   - JSON;
   - ordem sem ORDER BY explícito.

   Quando o comportamento mudar de forma visível para o utilizador, por exemplo um email que passa a ser único sem distinguir maiúsculas, anota-o no Registo.
4. Corre a suite completa em MariaDB e depois uma vez em Postgres (`docker compose up -d postgres`). As duas têm de passar.

## Pronto quando
As duas suites passam, `falhas-mariadb.txt` foi apagado e o commit está feito.

## Registo
- 2026-12-09: idempotência com `GET_LOCK(sha1)` antes da transação e `RELEASE_LOCK` no `finally` depois do commit (Postgres mantém `pg_advisory_xact_lock`); se o lock esperar mais de 10 s, a resposta é 409.
- `ilike` → `whereLike`; fidelização com `SUM(CASE…)`, `CONCAT` só em MariaDB e GROUP BY pelo alias `ckey` (exigido pelo ONLY_FULL_GROUP_BY); `status_daily` usa `VALUES()` em MariaDB; `EngagementNotifier` já usava `insertOrIgnore`.
- Também: cast `is_demo` → boolean no `Restaurant`; o teste da reconquista passou a ordenar por `id`.
- Visível em MariaDB (collation `utf8mb4_unicode_ci`): a pesquisa de restaurantes ignora maiúsculas e acentos ("cafe" encontra "Café"); o email é único e o login aceita-o sem distinguir maiúsculas; restaurantes sem avaliação passam para o fim da lista (em Postgres, `rating DESC` punha-os primeiro).
- Suites completas: MariaDB 536/536, Postgres 536/536.
