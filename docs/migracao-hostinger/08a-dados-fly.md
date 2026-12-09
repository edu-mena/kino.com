# Passo 8A: recuperar os dados da Fly (só se a Fly reativar a conta)

**Objetivo:** exportar tudo dentro da janela que a Fly der e importar na Hostinger. O app continua em manutenção até ao passo 9.

## Fase 1: exportar (urgente, durante a janela)
- **Se o passo 6 já estiver feito:** o utilizador corre no PowerShell `powershell -ExecutionPolicy Bypass -File backend\deploy\fly-export.ps1`. Ajuda só se houver ERRO.
- **Se o passo 6 ainda não estiver feito:** guia-o à mão com estes passos, nesta ordem, e sem nunca ver os segredos:
  1. `printenv` para `C:\luku-export\fly-env.txt`;
  2. `fly proxy 15432:5432 -a luku-api-db`;
  3. `pg_dump -Fc` com `docker postgres:16-alpine`;
  4. `aws s3 sync` dos dois buckets com `docker amazon/aws-cli`;
  5. por fim, `fly scale count app=0 worker=0 reverb=0 scheduler=0 -a luku-api --yes`.
- Confirma que o `luku-prod.dump` tem mais de 0 bytes e que o número de ficheiros da media é plausível. Só depois disto o utilizador pode deixar a janela da Fly fechar.

## Fase 2: importar
1. Segue a secção "Comandos" abaixo, escrita no passo 6.
2. No `.env` do servidor, o utilizador troca `APP_KEY` e `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` pelos valores do `fly-env.txt`:
   - sem a `APP_KEY` original, os dados encriptados (por exemplo o 2FA) ficam ilegíveis;
   - sem as chaves VAPID originais, as subscrições de push web deixam de funcionar.

   Copia também do `fly-env.txt` o que faltar: `MAIL_*`, `GOOGLE_*` e `FIREBASE_CREDENTIALS`.
3. Corre `deploy.sh` e depois `php artisan tinker --execute` com as contagens de `users`, `restaurants`, `orders` e `menu_items`. Compara-as com o relatório do `luku:copy-from-pgsql`.
4. Testa 3 URLs de imagens tiradas da base: têm de devolver 200 em `https://api.luku.ao/storage/...`.
5. O `C:\luku-export\fly-env.txt` tem segredos. Diz ao utilizador para o guardar num sítio seguro ou apagar no fim.

## Comandos
Fase 2, nesta ordem. Os blocos A a D correm no PowerShell do VS Code, a partir da raiz do repositório, e usam o que o `fly-export.ps1` deixou em `C:\luku-export\`. A rede do Docker Compose é `backend_luku`.

**A. Restaurar o dump num Postgres local e criar a MariaDB de destino.** O `pg_restore` tem de ser da versão do Postgres da Fly, que o script gravou em `postgres-version.txt`. Se for maior que 16, o Postgres local (16) pode mostrar um erro sobre `transaction_timeout` no fim: é inofensivo.
```powershell
cd backend
docker compose up -d postgres mariadb
$pg = (Get-Content C:\luku-export\postgres-version.txt).Trim()
docker compose exec -T postgres psql -U luku -d postgres -c "DROP DATABASE IF EXISTS luku_prod;" -c "CREATE DATABASE luku_prod OWNER luku;"
docker run --rm --network backend_luku -e PGPASSWORD=luku -v C:\luku-export:/in "postgres:$pg-alpine" pg_restore -h postgres -U luku -d luku_prod --no-owner --no-acl /in/luku-prod.dump
docker compose exec -T mariadb mariadb -uroot -proot -e "DROP DATABASE IF EXISTS luku_prod; CREATE DATABASE luku_prod; GRANT ALL ON luku_prod.* TO 'luku'@'%';"
```

**B. Migrar as duas cópias e copiar Postgres → MariaDB**, trocando os URLs da Tigris e do `R2_PUBLIC_URL` pelo disco da Hostinger. No fim, a tabela de contagens tem de dizer "Cópia completa". Guarda esse relatório para comparar no servidor.
```powershell
$env:CACHE_STORE = 'array'; $env:DB_HOST = '127.0.0.1'; $env:DB_DATABASE = 'luku_prod'; $env:DB_USERNAME = 'luku'; $env:DB_PASSWORD = 'luku'
$env:DB_CONNECTION = 'pgsql'; $env:DB_PORT = '5433'
php artisan migrate --force
$env:DB_CONNECTION = 'mariadb'; $env:DB_PORT = '3307'
php artisan migrate --force
$env:SOURCE_DB_HOST = '127.0.0.1'; $env:SOURCE_DB_PORT = '5433'; $env:SOURCE_DB_DATABASE = 'luku_prod'; $env:SOURCE_DB_USERNAME = 'luku'; $env:SOURCE_DB_PASSWORD = 'luku'
$rw = @('--rewrite-from=https://luku-media.fly.storage.tigris.dev/', '--rewrite-from=https://fly.storage.tigris.dev/luku-media/')
$m = Select-String -Path C:\luku-export\fly-env.txt -Pattern '^R2_PUBLIC_URL=(.+)$'
if ($m) { $rw += '--rewrite-from=' + $m.Matches[0].Groups[1].Value.Trim().TrimEnd('/') + '/' }
php artisan luku:copy-from-pgsql --force @rw --rewrite-to=https://api.luku.ao/storage/
Remove-Item Env:DB_*, Env:SOURCE_DB_*, Env:CACHE_STORE
```

**C. Exportar a MariaDB para `.sql.gz` e listar os domínios dos URLs que ficaram.** Na lista, a media só pode aparecer em `api.luku.ao`. A `cdn.luku.com` é exceção: são os marcadores fixos do `LukuInstitutionalSeeder` e ficam como estão. Se aparecer outro domínio da Tigris ou do R2, junta-o com mais um `--rewrite-from` e repete o bloco B.
```powershell
docker compose exec -T mariadb sh -c "mariadb-dump -uroot -proot --single-transaction --default-character-set=utf8mb4 luku_prod | gzip > /tmp/luku-prod.sql.gz"
docker compose cp mariadb:/tmp/luku-prod.sql.gz C:\luku-export\luku-prod.sql.gz
docker compose exec -T mariadb sh -c "zcat /tmp/luku-prod.sql.gz | grep -oE 'https?://[a-z0-9.-]+' | sort | uniq -c | sort -rn | head -15"
```

**D. Arquivar a media e enviar os dois ficheiros.** O `tar` é o do Windows. O IP SSH é o do passo 7 (hPanel → Avançado → Acesso SSH).
```powershell
tar -czf C:\luku-export\media.tar.gz -C C:\luku-export\media public private
cd C:\luku-export
scp -P 65002 luku-prod.sql.gz media.tar.gz u727672645@<IP-SSH>:~/
```

**E. No servidor (SSH): importar a base e descompactar a media.** A palavra-passe da base é pedida no terminal e não vai para o chat. O dump substitui todas as tabelas, incluindo a `migrations`.
```bash
cd ~/luku/backend
DBH=$(grep '^DB_HOST=' .env | cut -d= -f2- | tr -d '"'); DBN=$(grep '^DB_DATABASE=' .env | cut -d= -f2- | tr -d '"'); DBU=$(grep '^DB_USERNAME=' .env | cut -d= -f2- | tr -d '"')
gunzip -c ~/luku-prod.sql.gz | mariadb -h "$DBH" -u "$DBU" -p "$DBN"
mkdir -p storage/app/public storage/app/private
tar --no-same-permissions -xzf ~/media.tar.gz -C storage/app
echo "públicos: $(find storage/app/public -type f | wc -l)  privados: $(find storage/app/private -type f | wc -l)"
```
Depois segue os pontos 2 a 5 da fase 2. Quando as contagens e as imagens estiverem confirmadas, apaga `~/luku-prod.sql.gz` e `~/media.tar.gz` no servidor.

## Registo
