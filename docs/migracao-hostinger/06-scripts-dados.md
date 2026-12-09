# Passo 6: preparar os scripts de dados (antes da resposta da Fly)

**Objetivo:** se a Fly reativar a conta, a exportação tem de caber em poucas horas, por isso fica tudo pronto e testado antes. Também ficam escritos os comandos para reconstruir a base sem a Fly.

## Tarefas
1. **Comando `luku:copy-from-pgsql`** (`backend/app/Console/Commands/CopyFromPgsql.php`).
   - Origem: uma ligação `pgsql_source` em `config/database.php`, configurada pelas variáveis `SOURCE_DB_HOST/PORT/DATABASE/USERNAME/PASSWORD`. Destino: a ligação por omissão, MariaDB já migrada.
   - Antes de copiar, compara a tabela `migrations` dos dois lados. Se a origem tiver migrations que não estão no destino, aborta.
   - Tabelas: copia todas menos `migrations`, `jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks` e `sessions`. O `personal_access_tokens` **entra**, para os utilizadores continuarem com sessão iniciada.
   - Desliga `FOREIGN_KEY_CHECKS`, faz truncate a cada tabela do destino e insere em blocos de 1000, por chave primária.
   - Opções `--rewrite-from=` (repetível) e `--rewrite-to=`: troca o prefixo dos URLs em todas as colunas de texto e JSON. Exemplo: de `https://luku-media.fly.storage.tigris.dev/` e `https://fly.storage.tigris.dev/luku-media/` para `https://api.luku.ao/storage/`.
   - Se um insert falhar, por exemplo por um duplicado que em MariaDB não distingue maiúsculas, mostra a tabela e o id e continua. No fim, mostra uma tabela com as contagens origem/destino e as falhas.
   - Testa-o localmente: a origem é o Postgres de desenvolvimento (`docker compose up -d postgres`, base `luku`, porta 5433) e o destino uma base MariaDB `luku_copy_check`. Cria-a com `docker compose exec -T mariadb mariadb -uroot -proot -e "CREATE DATABASE luku_copy_check; GRANT ALL ON luku_copy_check.* TO 'luku'@'%';"` e migra-a. As contagens têm de bater certo. No fim, apaga a `luku_copy_check`.
2. **Script `backend/deploy/fly-export.ps1`**, que o utilizador corre durante a janela da Fly. Pasta de saída `C:\luku-export\`, fora do repositório. O script nunca mostra segredos no ecrã, e cada etapa diz OK ou ERRO e continua.
   1. `fly ssh console -a luku-api -C "printenv"` para `C:\luku-export\fly-env.txt`.
   2. Lê o `DB_URL` desse ficheiro e abre em segundo plano `fly proxy 15432:5432 -a luku-api-db`.
   3. Faz o `pg_dump -Fc` com `docker run --rm postgres:16-alpine`, ligado a `host.docker.internal:15432`, para `C:\luku-export\luku-prod.dump`.
   4. Sincroniza os buckets públicos (`AWS_BUCKET`) e privados (`R2_PRIVATE_BUCKET`) com `docker run --rm amazon/aws-cli s3 sync`, usando o endpoint `AWS_ENDPOINT` e as credenciais do `fly-env.txt` passadas como variáveis de ambiente, para `C:\luku-export\media\public` e `\private`.
   5. Mostra o tamanho do dump e o número de ficheiros.
   6. Só no fim corre `fly scale count app=0 worker=0 reverb=0 scheduler=0 -a luku-api --yes`, para os custos não crescerem.

   Valida a sintaxe com `powershell -NoProfile -Command "[scriptblock]::Create((Get-Content -Raw backend/deploy/fly-export.ps1)) | Out-Null"`.
3. Na secção "Comandos" do `08a-dados-fly.md`, escreve os comandos exatos da fase 2 (importar), já testados localmente:
   - restaurar o `luku-prod.dump` no Postgres local, numa base `luku_prod`, com `docker run --network <rede do compose>` (vê a rede com `docker network ls`);
   - `php artisan migrate` nessa cópia;
   - `luku:copy-from-pgsql` para uma MariaDB local `luku_prod` migrada;
   - `mariadb-dump` para um `.sql.gz`;
   - `scp -P 65002` do dump e de um zip com a media para o servidor;
   - no servidor, os comandos de importação e de descompactar a media em `storage/app/public` e `private`.
4. Na secção "Comandos" do `08b-reconstruir.md`, escreve os comandos de reconstrução no servidor, que correm a partir de `~/luku/backend` com `/opt/alt/php83/usr/bin/php`. Confirma primeiro, lendo `DatabaseSeeder` e as assinaturas dos comandos:
   - `migrate --force` e `db:seed --force`. Confirma que o `DatabaseSeeder` não corre o `DemoRestaurantSeeder`;
   - `-d memory_limit=512M artisan menus-ao:import` e depois `menus-ao:ingredients`;
   - `menu:import-file "<GEP>" database/data/menus/gep.json`. O restaurante GEP tem de existir antes.

## Registo
- 2026-12-09: `luku:copy-from-pgsql` testado com a `luku_copy_src` (JSON, maiúsculas, URLs da Tigris nos 2 formatos): 60 tabelas iguais, 9 URLs trocados. A `luku` de desenvolvimento está vazia (só migrations), por isso com ela só deu 0 = 0.
- `fly-export.ps1` ensaiado contra uma Fly falsa (`fly.cmd` + socat + S3 do rclone): todas as etapas OK, palavra-passe com `@:/#` bem lida, segredos fora do ecrã. Grava `postgres-version.txt` para o `pg_restore` da fase 2.
- Blocos A a E do 08a corridos tal como estão no .md; o E num servidor simulado (MariaDB 12.3, base já migrada): a importação substitui tudo e a media fica em `storage/app`. Juntei `--no-same-permissions` ao tar, porque o tar do Windows grava 666/777.
- O dump do MariaDB 12 começa com `/*M!999999\- enable the sandbox mode */`; o cliente da Hostinger (12.3.4) lê-o. Os `cdn.luku.com` que sobram são marcadores do `LukuInstitutionalSeeder` e ficam.
- 08b: o `DatabaseSeeder` não corre o `DemoRestaurantSeeder`, e o `OperatorSeeder` envia o email "definir senha" no `db:seed`, por isso o `MAIL_*` tem de estar certo antes. Suite (MariaDB): 559/559 (2122 asserções).
