# Migração do backend: Fly → Hostinger

Faz um passo por sessão: cola o prompt do passo e, quando ele terminar, faz `/clear`. Os passos 1 a 6 são só código e não dependem da Fly. O passo 7 precisa de ti no hPanel e no SSH. Depois vem o 8A, se a Fly reativar a conta, ou o 8B, se não reativar. O último é o 9.

## Estado
- [x] 1: testes e migrations em MariaDB
- [x] 2: código da app portável entre MariaDB e Postgres
- [x] 3: fila, cache, agenda e Pusher, sem Redis, Horizon nem Reverb
- [x] 4: ficheiros no disco da Hostinger e vídeo sem ffmpeg
- [x] 5: frontend com Pusher
- [x] 6: scripts de dados (exportar da Fly e reconstruir)
- [x] 7: preparar a Hostinger e publicar em manutenção
- [x] 8B: base reconstruída sem os dados da Fly (o 8A ainda é possível se a Fly reativar até 2027-01-09)
- [x] 9: abrir ao público, frontend e monitorização

## Tarefas tuas, em paralelo
- **Antes do passo 1:** ver a versão do MariaDB da Hostinger. No SSH, `mysql -u u727672645_ymr -p -e "select version()"`, com a base que o site ymr já tem, ou no phpMyAdmin, onde aparece "Versão do servidor".
- **Fly:** enviar o email para billing@fly.io e acompanhar a resposta. Se a Fly reativar a conta, salta logo para o prompt do 8A, mesmo que os outros passos não estejam feitos.
- **Antes do passo 7:**
  - criar uma conta no Pusher → Channels → app `luku`, cluster `eu` → guardar o app_id, a key e o secret;
  - na consola do Firebase → Definições do projeto → Contas de serviço → Gerar nova chave privada → guardar o JSON fora do repositório;
  - ter à mão as credenciais do email de envio (`MAIL_*`).
- **Antes do passo 9:** criar uma conta no UptimeRobot, que é grátis.

## Prompts

**Passo 1**
```
Passo 1 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/01-testes-mariadb.md e executa-o à letra, no ramo feat/hostinger-mariadb. Versão do MariaDB da Hostinger: ____. Objetivo: migrations a correr em MariaDB e em Postgres, e lista dos testes que falham em MariaDB, sem mexer no código da app. No fim: commit, README atualizado e resposta curta.
```

**Passo 2**
```
Passo 2 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/02-codigo-portavel.md e executa-o à letra. Objetivo: suite completa a passar em MariaDB e em Postgres. No fim: commit, README atualizado e resposta curta.
```

**Passo 3**
```
Passo 3 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/03-fila-cache-pusher.md e executa-o à letra. Objetivo: fila na base de dados drenada logo após a resposta, agenda pelo cron, health checks sem Redis, Horizon nem Reverb, Pusher e .env.hostinger.example. No Fly não pode mudar nada. No fim: commit, README atualizado e resposta curta.
```

**Passo 4**
```
Passo 4 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/04-ficheiros-video.md e executa-o à letra. Objetivo: disco de media configurável (r2 no Fly, public/local na Hostinger), cache longa em /storage e vídeo MP4 até 20 MB sem ffmpeg. No fim: commit, README atualizado e resposta curta.
```

**Passo 5**
```
Passo 5 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/05-frontend-pusher.md e executa-o à letra. Objetivo: frontend com Pusher, Reverb opcional e poll de 10 s como reserva. Sem merge para o master. No fim: commit, README atualizado e resposta curta.
```

**Passo 6**
```
Passo 6 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/06-scripts-dados.md e executa-o à letra. Objetivo: comando luku:copy-from-pgsql testado localmente, script fly-export.ps1 e comandos exatos escritos no 08a e no 08b. No fim: commit, README atualizado e resposta curta.
```

**Passo 7**
```
Passo 7 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/07-hostinger-publicar.md. Prepara o deploy.sh e depois guia-me no hPanel e no SSH, um bloco de cada vez, à espera do meu OK. Tenho as chaves do Pusher, o JSON do Firebase e os dados do email à mão, mas não as vou colar no chat. Objetivo: API instalada em api.luku.ao, em manutenção, com cron a correr.
```

**Passo 8A** (a Fly reativou a conta)
```
URGENTE. Passo 8A da migração para a Hostinger: a Fly reativou a conta por tempo limitado. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/08a-dados-fly.md. Começa já pela fase 1 (exportar) e só depois passa à fase 2 (importar). Guia-me um bloco de cada vez.
```

**Passo 8B** (a Fly não liberta os dados)
```
Passo 8B da migração para a Hostinger: a Fly não liberta os dados. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/08b-reconstruir.md e guia-me um bloco de cada vez. Objetivo: base reconstruída com os seeders, o menus.ao e o GEP, com a app ainda em manutenção.
```

**Passo 9**
```
Passo 9 da migração para a Hostinger. Lê só docs/migracao-hostinger/00-contexto.md e docs/migracao-hostinger/09-abrir.md e guia-me um bloco de cada vez. Objetivo: API aberta, frontend com Pusher, verificações feitas, UptimeRobot configurado, e DEPLOY.md e memória atualizados.
```
