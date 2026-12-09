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
(Escritos no passo 6.)

## Registo
