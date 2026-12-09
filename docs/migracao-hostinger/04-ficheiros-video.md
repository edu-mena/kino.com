# Passo 4: ficheiros no disco da Hostinger e vídeo sem ffmpeg

**Objetivo:** os ficheiros vão para o disco que a configuração indicar (`r2` no Fly, `public`/`local` na Hostinger), e o vídeo publica-se sem ffmpeg quando o `VIDEO_TRANSCODE=false`.

## Tarefas
1. Cria `filesystems.media_disk` a partir de `MEDIA_DISK`, com `r2` por omissão. Troca o `Storage::disk('r2')` fixo por `Storage::disk(config('filesystems.media_disk'))` nestes sítios:
   - `app/Services/MediaUploadService.php`: 105, 112 e 311;
   - `app/Jobs/ProcessUploadedVideoJob.php`: 89;
   - `app/Services/MenusAo/MenusAoImporter.php`: 173;
   - `app/Console/Commands/GenerateMediaThumbnails.php`: 25;
   - `routes/console.php`: 164.

   Confirma com grep que não ficou nenhum `disk('r2')`.
2. Documentos privados: hoje usam `filesystems.documents_disk` (`DOCUMENTS_DISK`, `r2-private` por omissão).
   - Vê como são servidos: grep `documents_disk` e `temporaryUrl`.
   - Garante que funcionam com `DOCUMENTS_DISK=local` (raiz `storage/app/private`). Se usarem `temporaryUrl`, o disco `local` precisa de `'serve' => true`.
   - Escreve um teste.
3. Em `backend/public/.htaccess`, acrescenta para `/storage/` um `Cache-Control: public, max-age=31536000, immutable`, dentro de `<IfModule mod_headers.c>`. Os nomes dos ficheiros são UUIDs e nunca mudam.
4. Vídeo: cria `media.video_transcode` a partir de `VIDEO_TRANSCODE`, com `true` por omissão. Quando é `false`:
   - a validação dos uploads de vídeo passa a ser `mimetypes:video/mp4|max:20480`, com mensagem em português: "Envia um vídeo MP4 até 20 MB.". Os uploads estão em `OfferController` (94, 143), `StoryController` (102) e `SiteContentController` (106, 116), ou nos FormRequests que usam; faz grep;
   - o `ProcessUploadedVideoJob` move o ficheiro bruto para o disco de media tal como está, grava o URL, marca o estado como `ready` e deixa a miniatura a `null`;
   - confirma com grep no `src/` que o frontend aguenta a miniatura a `null`;
   - se o `<input>` de vídeo do frontend aceitar outros formatos, muda-o para `video/mp4` e mostra o limite.

   Escreve testes para os dois modos.
5. No `backend/.env.hostinger.example`, acrescenta `FILESYSTEM_DISK=public`, `MEDIA_DISK=public`, `DOCUMENTS_DISK=local` e `VIDEO_TRANSCODE=false`.
6. Corre os testes afetados e a suite completa em MariaDB. Se mexeste no frontend, corre também `npm run typecheck` na raiz.

## Registo
- 2026-12-09: `media_disk` em todo o lado, e `MediaUploadService::publicBaseUrl()` no `deleteByUrl` e no `documents:privatize`. O disco `local` já tinha `serve`, mas passou a ser servido em `/private` (URL assinado, `no-store`), para os documentos nunca apanharem a cache de `/storage`. Teste em `LocalDocumentsDiskTest`.
- `.htaccess`: `SetEnvIf Request_URI ^/storage/` + `Header set ... env=`, para não tocar no que cai no `index.php`. A Hostinger usa LiteSpeed: no passo 7, confirmar com `curl -I` que uma imagem traz a cache de um ano e um documento em `/private` traz `no-store`.
- Vídeo: regras em `App\Support\VideoUploads`. MOV e WEBM passam o `mimes` de propósito, para a mensagem ser a do MP4. O `storeRawVideo` também recusa, e o job publica o bruto em `publishRaw`. Os dois modos estão testados em `VideoUploadModesTest`.
- Frontend: a miniatura a null já era tratada. O `<input>` ficou com `video/*`, porque o corte (`video-trim.ts`) recodifica tudo no browser, agora com MP4 primeiro (Chrome 126+ e Safari). Só o Firefox ainda gera WebM, que o servidor recusa. O `image-cdn.ts` passou a reconhecer `/storage/`; sem isso, as miniaturas não eram usadas.
- Suite MariaDB 559/559; os testes novos também passam em Postgres (23/23); typecheck, Pint e Prettier OK.
