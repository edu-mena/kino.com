#!/usr/bin/env bash
# Deploy da API na Hostinger (SSH): bash ~/luku/backend/deploy/hostinger/deploy.sh
# Pode correr as vezes que for preciso: cada passo é seguro de repetir.
# Não mexe no modo de manutenção: o `artisan down`/`up` é feito à mão.
set -euo pipefail

PHP=/opt/alt/php83/usr/bin/php
# O composer do servidor corre com o PHP 8.1 por omissão; aqui corre com o 8.3.
# (Não chamar a esta variável COMPOSER: o composer lê-a como nome do composer.json.)
COMPOSER_BIN="$(command -v composer)"

cd ~/luku
git pull --ff-only

cd backend
if [ ! -f .env ]; then
    echo "erro: falta o backend/.env (copiar de .env.hostinger.example e preencher)" >&2
    exit 1
fi

"$PHP" "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force

if [ ! -L public/storage ]; then
    "$PHP" artisan storage:link
fi

"$PHP" artisan optimize
"$PHP" artisan queue:restart

echo "deploy concluído: $(git rev-parse --short HEAD)"
