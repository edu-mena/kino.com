# Contexto fixo: migração do backend do Fly para a Hostinger

Lê este ficheiro e o ficheiro do teu passo. Não leias os outros passos nem o README.

## Porquê
A organização no Fly ficou suspensa por falta de pagamento a 2026-12-09, e a API dá 502. O backend Laravel passa para a Hostinger (plano **Cloud Startup**), onde o frontend já está alojado. O código tem de continuar a funcionar **em MariaDB e em Postgres**, porque o utilizador quer poder voltar ao Fly no futuro. Os testes correm em MariaDB.

## Factos
- Servidor `br-asc-web1432`, no Brasil; utilizador SSH `u727672645`. Na mesma conta há outro site (ymr).
- PHP: usar sempre `/opt/alt/php83/usr/bin/php`, a mesma versão do `Dockerfile.prod`. O `php` por omissão é o 8.1.
- O Composer do servidor corre com o PHP 8.1. Usa-o assim: `/opt/alt/php83/usr/bin/php $(which composer) ...`.
- Base de dados: MariaDB; o cliente é a versão 12.3.4. A versão do servidor está no topo do passo 1.
- Não há ffmpeg nem processos permanentes. Só há cron, configurado no hPanel.
- O DNS de `luku.ao` é gerido no hPanel. `api.luku.ao` é hoje um CNAME para `luku-api.fly.dev`.
- As apps Capacitor carregam o site remoto (`server.url`), por isso mudanças no frontend chegam às apps sem nova versão nas lojas.
- O frontend é publicado na Hostinger por Git, com deploy automático. As variáveis `VITE_` de produção estão no hPanel, não no repositório.
- Repositório: `github.com/edu-mena/kino.com`. Ramo de trabalho: `feat/hostinger-mariadb`. **Nunca fazer merge para o master antes do passo 9**, porque isso publica o frontend.

## Decisões tomadas pelo utilizador
- Imagens e ficheiros ficam no disco da Hostinger: os públicos em `storage/app/public`, os privados em `storage/app/private`.
- Vídeo: só MP4 até 20 MB, publicado tal como vem, sem recompressão.
- Tempo real: Pusher Channels no plano grátis (Sandbox: 100 ligações em simultâneo, 200 mil mensagens por dia). Sem Pusher, a app faz poll a cada 10 s.
- Fila na base de dados. Os jobs são processados logo a seguir à resposta HTTP, e o cron a cada minuto apanha o que sobrar e repete as tentativas.
- Cache e sessões na base de dados. Na Hostinger não há Redis, Horizon nem Reverb.
- Observabilidade: o `status:check` e os emails de alerta correm pelo cron, e o UptimeRobot vigia de fora.

## Dados de produção
Os dados só existem no Fly:
- Postgres: app `luku-api-db`;
- Tigris: bucket `luku-media`, mais o bucket privado indicado em `R2_PRIVATE_BUCKET`.

O utilizador pediu à Fly (billing@fly.io) uma reativação temporária. Se a Fly reativar, segue-se o passo 8A; se não, o passo 8B.

## Regras para poupar tokens
1. Num ficheiro com mais de 150 linhas, usa `grep -n` e `sed -n 'A,Bp'`. Nunca o leias inteiro.
2. Lê só os ficheiros que o teu passo indica. Se precisares de mais, faz um grep dirigido, sem exploração geral. Sem subagentes, sem browser, sem screenshots.
3. Testes do backend correm no host, nunca dentro do Docker: `cd backend && php vendor/bin/pest`.
   - Primeiro corre só os testes afetados, com `--filter`.
   - A suite completa corre uma só vez, no fim: `php vendor/bin/pest --compact 2>&1 | tail -40`.
   - Para correr em Postgres: `DB_CONNECTION=pgsql DB_PORT=5433 php vendor/bin/pest ...`. As variáveis passadas na linha de comando sobrepõem-se às do `phpunit.xml`.
4. O `backend/.env` local aponta para o Postgres de desenvolvimento. Para correr `artisan` contra a MariaDB: `DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=3307 DB_DATABASE=<db> DB_USERNAME=luku DB_PASSWORD=luku php artisan ...`.
5. Não há Composer no host. Usa `docker compose exec -T app composer ...` a partir de `backend/`, e só se o passo o pedir.
6. Não instales o Laravel Boost, embora o `backend/CLAUDE.md` o peça. Fica para depois da migração.
7. Os comandos no servidor da Hostinger e no Fly são corridos pelo utilizador. Dá-lhe um só bloco para copiar e pede-lhe só as últimas linhas do resultado. Nunca peças palavras-passe nem chaves no chat.
8. Scripts Python escrevem com `newline=''`, porque o repositório usa LF.
9. No fim do passo:
   - marca o teu passo no `README.md` (só essa linha);
   - acrescenta até 5 linhas na secção "Registo" do ficheiro do passo;
   - faz commit no ramo `feat/hostinger-mariadb`, sem incluir `docs/apresentacao-restaurantes/`, e não faças push;
   - responde ao utilizador em português, em 10 linhas ou menos.
10. Se precisares de uma decisão do utilizador, pára e pergunta. Não faças nada fora do teu passo.
