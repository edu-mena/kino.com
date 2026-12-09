# Passo 7: preparar a Hostinger e publicar o backend, em modo de manutenção

**Objetivo:** o backend fica instalado em `https://api.luku.ao`, com cron, ainda em manutenção (503), à espera dos dados. Quem faz as ações no hPanel e no SSH é o utilizador. O teu papel é preparar os ficheiros e guiá-lo **um bloco de cada vez**.

## Tarefas para ti (antes de guiar)
1. Cria `backend/deploy/hostinger/deploy.sh`, que tem de poder correr várias vezes sem estragar nada. Usa `set -e` e `PHP=/opt/alt/php83/usr/bin/php`. O script:
   - faz `cd ~/luku && git pull`;
   - `cd backend`;
   - `$PHP $(which composer) install --no-dev --optimize-autoloader --no-interaction`;
   - `$PHP artisan migrate --force`;
   - `$PHP artisan storage:link` (só se o link não existir);
   - `$PHP artisan optimize`;
   - `$PHP artisan queue:restart`.
2. Faz commit e pede ao utilizador para correr no VS Code: `git push -u origin feat/hostinger-mariadb`.

## Guião para o utilizador (um bloco de cada vez, à espera do OK)
1. **Base de dados.** hPanel → Websites → luku.ao → Bases de dados → MySQL: criar a base `u727672645_luku` e um utilizador com uma palavra-passe forte, que o utilizador guarda e não cola no chat. Pedir a versão: `mysql -u <user> -p -e "select version()"`. Se for diferente da registada no passo 1, anota-a no `00-contexto.md`.
2. **DNS.** hPanel → Domínios → luku.ao → DNS: apagar o CNAME `api` que aponta para `luku-api.fly.dev`.
3. **Subdomínio.** hPanel → Websites → luku.ao → Subdomínios: criar `api`. Depois:
   - PHP 8.3 para este site (hPanel → Avançado → Configuração PHP);
   - extensões: `gmp`, `intl`, `bcmath`, `pdo_mysql`, `fileinfo`, `gd`, `exif`, `zip`, `sodium`;
   - `upload_max_filesize=32M`, `post_max_size=32M`, `memory_limit=256M`, `max_execution_time=120`;
   - SSL grátis para `api.luku.ao`.
4. **Chave de deploy.** No SSH:
   - `ssh-keygen -t ed25519 -f ~/.ssh/luku_deploy -N ""` e `cat ~/.ssh/luku_deploy.pub`;
   - o utilizador cola a chave pública no GitHub → repositório → Settings → Deploy keys, só com leitura;
   - criar o `~/.ssh/config` com `Host github.com` e `IdentityFile ~/.ssh/luku_deploy`;
   - `git clone -b feat/hostinger-mariadb git@github.com:edu-mena/kino.com.git ~/luku`.
5. **Pasta pública.** O utilizador corre `ls -d ~/domains/*/public_html*` e cola o resultado. Tu dás os comandos exatos para trocar a pasta do subdomínio `api` por um link simbólico para `~/luku/backend/public`, guardando antes uma cópia da pasta original.
6. **.env.** `cp ~/luku/backend/.env.hostinger.example ~/luku/backend/.env` e o utilizador edita-o com `nano`:
   - credenciais da base de dados;
   - `MAIL_*`;
   - `PUSHER_*`;
   - `GOOGLE_*`;
   - `FIREBASE_CREDENTIALS`, que aponta para o JSON enviado para `~/luku/backend/storage/app/firebase.json`.

   Depois: `/opt/alt/php83/usr/bin/php artisan key:generate` e `/opt/alt/php83/usr/bin/php artisan webpush:vapid`, ou o comando VAPID que existir (faz grep). Explica-lhe que estas duas chaves são **provisórias**: no passo 8A são substituídas pelas do Fly.
7. **Manutenção e deploy.** `php artisan down --secret=<texto aleatório>` e depois `bash ~/luku/backend/deploy/hostinger/deploy.sh`. Verificar com `curl -s -o /dev/null -w "%{http_code}" https://api.luku.ao/up`: em manutenção o esperado é 503.
8. **Cron.** hPanel → Avançado → Cron Jobs → personalizado → `* * * * *` com o comando `/opt/alt/php83/usr/bin/php /home/u727672645/luku/backend/artisan schedule:run >> /dev/null 2>&1`. Passados 2 minutos, confirmar com `php artisan schedule:list` e verificar se `storage/logs/laravel.log` tem erros (só as últimas 20 linhas).

Anota no Registo os caminhos reais (pasta pública, IP e porta de SSH), sem segredos.

## Registo
- 2026-12-09: MariaDB 12.3.4 (igual ao passo 1), base e utilizador `u727672645_luku`. SSH `93.127.189.106`, porta `65002`. Pasta pública `~/domains/luku.ao/public_html/api` → link para `~/luku/backend/public` (original em `~/backup-api-public_html-20261209`). O luku.ao é uma app Node (Passenger, em `hbuilds/`) e não toca no `api`.
- PHP 8.3.37 na web e na CLI com as 9 extensões; o `sodium` é obrigatório (`lcobucci/jwt`, do Firebase). Mínimos do hPanel: upload/post 256M, memory 512M. Clone por deploy key só de leitura, com o alias SSH `github-luku` (`git@github-luku:edu-mena/kino.com.git`). Segredo de bypass em `~/.luku-bypass` (600).
- No `.env` faltam `PUSHER_*`, `MAIL_*` (`smtp.hostinger.com:465`, caixa `nao-responder@luku.ao`), `SECURITY_ALERT_EMAIL` e `PARTNERS_NOTIFICATION_EMAIL`. Preencher antes do 8B (o seeder envia emails) ou do 9, e voltar a correr o `deploy.sh`.
- O `/up` fica fora da manutenção no Laravel 13 (dá 200 mesmo em `down`, e não testa a base). Manutenção verifica-se com uma rota inexistente (503); o bypass com `/api/v1/restaurants` (200).
- Cron sem redirecionamento: o hPanel embrulha o comando (flock/timeout) e manda a saída para `~/.logs/cronjob_vOv5xtOb7z`, ignorando o nosso `>`. Confirmado: `No scheduled commands are ready to run.` a cada minuto.
