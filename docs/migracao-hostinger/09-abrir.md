# Passo 9: abrir ao público, frontend e monitorização

**Objetivo:** a API fica no ar na Hostinger, o frontend passa a usar o Pusher e o UptimeRobot fica a vigiar.

## Tarefas
1. **Frontend.**
   - O utilizador põe `VITE_PUSHER_APP_KEY` e `VITE_PUSHER_APP_CLUSTER=eu` no hPanel, onde já estão as outras `VITE_`, e tira as `VITE_REVERB_*`.
   - Depois, no VS Code: `git checkout master && git merge feat/hostinger-mariadb && git push`. O deploy automático da Hostinger publica o frontend.
2. **Backend.** No servidor: `cd ~/luku && git checkout master && git pull && bash backend/deploy/hostinger/deploy.sh` e depois `php artisan up`.
3. **Verificação**, com `curl` a partir do host. Mostra só o código HTTP e o tempo.
   - `https://api.luku.ao/up` → 200;
   - `https://api.luku.ao/api/v1/restaurants?per_page=1` → 200;
   - um URL de `/storage/` → 200, com `Cache-Control` `immutable`.
4. **Teste manual**, feito pelo utilizador:
   - entrar como cliente e fazer um pedido;
   - o painel do restaurante recebe-o em segundos, e no Pusher → Debug Console aparece o evento;
   - o push chega em segundos e o email também.

   O tempo do pedido não pode incluir o envio do push. Se incluir, é sinal de que o `litespeed_finish_request` não está a funcionar e é preciso rever a drenagem da fila do passo 3.
5. **Fila.** Passado 1 minuto, `jobs` está vazia e `failed_jobs` não tem nada novo (consulta com `php artisan tinker --execute`).
6. **UptimeRobot.** O utilizador cria monitores HTTP de 5 em 5 min para `https://api.luku.ao/up` e `https://luku.ao`, com alerta por email.
7. **Documentação.**
   - `backend/DEPLOY.md`: nova secção "Hostinger (atual)", com caminhos, cron, `deploy.sh` e `.env`. A secção do Fly fica marcada como "suspensa — para voltar: …".
   - Memória: atualiza `kino-hostinger-migration.md` para concluída e anota, em `kino-notifications-push-state.md` e `kino-perf-findings-2026-10.md`, o que mudou: Pusher, fila na base de dados e imagens na Hostinger.

## Registo
- 2026-12-10: `/up` 200 (0,54 s), `/restaurants` 200 (1,36 s), `/storage` 200 com `immutable`. Frontend com Pusher no ar pelo merge para o `master` (deploy automático).
- Teste manual do utilizador (`teste_luku.txt`): candidatura, emails, painel, pedido com tempo real do Pusher e push nos dois sentidos, tudo OK. O restaurante do teste, "Dona Antónia", é real e fica.
- Fila: `jobs` 0, `failed_jobs` 0. Log com 6 erros, todos antes do teste: acesso negado à base e SMTP (configuração dos passos 7 e 8B) e 4 × "[2002] Operation not permitted" na MariaDB em 24 s, às 05:55 de 10/12 (transitório; vigiar).
- UptimeRobot: `api.luku.ao/up` e `luku.ao`, de 5 em 5 min. O `/up` não testa a base: um monitor em `/api/v1/restaurants?per_page=1` apanharia uma falha da MariaDB.
- `backend/DEPLOY.md` com a secção Hostinger; memória atualizada. Pendente: GEP (o dono regista-se, depois `menu:import-file`) e "Luku Demo" (`store:demo-restaurant`) para o Google Play.
