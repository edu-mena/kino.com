# Passo 5: frontend com Pusher (Reverb opcional, poll como reserva)

**Objetivo:** se houver `VITE_PUSHER_APP_KEY`, o frontend liga-se ao Pusher; se houver `VITE_REVERB_APP_KEY`, ao Reverb, como hoje; se não houver nenhuma, faz poll a cada 10 s.

## Tarefas
1. Em `src/lib/echo.ts`, dentro do `getEcho`, a ordem é esta:
   - **Pusher:** se `VITE_PUSHER_APP_KEY` estiver definida, usa `broadcaster: "pusher"`, `key`, `cluster: VITE_PUSHER_APP_CLUSTER`, `forceTLS: true`, e o mesmo `authEndpoint`/`bearerToken`;
   - **Reverb:** se não, usa o código atual com `VITE_REVERB_*`;
   - **nenhum:** se não houver chave nenhuma, devolve `null`, com um único `console.warn`.

   Ajusta os tipos `EchoType<...>`.
2. Em `src/lib/notifications.tsx:441`, `REALTIME_CONFIGURED` passa a ser verdadeiro com qualquer das duas chaves.
3. No `.env.example` da raiz, acrescenta `VITE_PUSHER_APP_KEY=` e `VITE_PUSHER_APP_CLUSTER=eu`, com um comentário de uma linha.
4. Testes: se existir um teste do `echo` ou das notificações, atualiza-o. Corre `npx vitest run src/lib` e `npm run typecheck`. Não corras o build completo.
5. Não faças merge para o master, porque publicaria o frontend.

## Registo
- 2026-12-09: `getEcho` (src/lib/echo.ts) tenta Pusher (`VITE_PUSHER_APP_KEY`, cluster omissão `eu`), depois Reverb, senão `null` com um só aviso; tipo `EchoClient` = `EchoType<"pusher"> | EchoType<"reverb">`.
- `REALTIME_CONFIGURED` (notifications.tsx) aceita qualquer das duas chaves; sem nenhuma, poll de 10 s. `.env.example` com `VITE_PUSHER_APP_KEY=`/`VITE_PUSHER_APP_CLUSTER=eu`.
- Não havia teste do echo nem do `REALTIME_CONFIGURED`. `npx vitest run src/lib`: 180/180; `npm run typecheck`: limpo.
- Nota para o passo 9: a CSP Report-Only (src/lib/security-headers.ts) só lista o host do Reverb em `connect-src`; não bloqueia o Pusher, mas falta `wss://ws-eu.pusher.com` antes de a CSP ser imposta.
