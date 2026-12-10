# App Android no Google Play

A app Android é a **app de cliente** da Luku: o invólucro Capacitor carrega
`https://luku.ao`, e o site percebe que está dentro da app Android
(`isCustomerOnlyApp()` em `src/lib/platform.ts`) e esconde tudo o que é de
restaurante ou de sistema.

## O que a app Android não tem (e porquê)

| Fora da app Android                                                                                                                       | Como                                                 |
| ----------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| Painel do restaurante (`/admin/*`), incluindo `/admin/entrar`                                                                             | `AuthGate` em `src/routes/__root.tsx` manda para `/` |
| Área de sistema (`/sistema/*`) e o gesto de 7 toques na home                                                                              | mesmo guarda + `index.tsx`                           |
| Registo de parceiros (`/parceiros`) e a opção "restaurante" em `/cadastro`                                                                | guarda + filtro em `cadastro.tsx`                    |
| "É dono de um restaurante? Aceder ao painel" em `/entrar`                                                                                 | `entrar.tsx`                                         |
| Convites "Tem um restaurante?" em `/luku` e `/sobre`, o cartão "Para restaurantes" e o mosaico "Gestão para o restaurante… direto da app" | `luku.tsx`, `sobre.tsx`                              |
| Promoções globais da Luku (anunciam a subscrição dos restaurantes)                                                                        | `use-offers.ts`                                      |
| Link para `/parceiros` nos Termos                                                                                                         | `termos.tsx`                                         |

**Porquê nem um link "crie a sua conta de restaurante no site":** a
subscrição dos restaurantes é um serviço digital (software de gestão) pago
fora do Google Play. A política de pagamentos proíbe levar o utilizador a
outro meio de pagamento, e diz expressamente que isso inclui links, botões,
mensagens e fluxos de criação de conta, mesmo que o pagamento só apareça
mais à frente (o período grátis acaba numa mensalidade). Também vale para a
ficha da loja. Um aviso destes é exatamente o que dispara a rejeição, por
isso a app e a ficha falam só de clientes. Os restaurantes chegam à Luku
pelo site e pela equipa comercial.

Os pedidos, reservas e cauções são **bens e serviços físicos** (comida, mesa),
pagos diretamente ao restaurante: o Google Play não exige a faturação dele
nesses casos, e a app não tem compras dentro da app.

A app iOS continua como estava: tem o painel do restaurante, mas sem preços
nem mudança de plano. Se um dia se quiser a iOS também só de cliente, basta
`isCustomerOnlyApp()` devolver `true` também para `"ios"`.

---

## 1. Antes de submeter (bloqueadores)

- [x] **API aberta** (10/12/2026). A migração para a Hostinger (passo 9, `docs/migracao-hostinger/`)
      tem de estar concluída: os revisores entram e fazem um pedido, e a app
      com a API em manutenção é rejeitada como "não funciona".
- [x] **Publicar o frontend** (10/12/2026) (push para `master` → `luku.ao`). A app carrega o
      site, por isso as alterações desta pasta só valem depois do deploy.
- [x] **Restaurante de demonstração no servidor novo** (criado a 10/12/2026; a senha de `revisao@luku.ao` está com o utilizador). A base foi refeita no
      passo 8B, por isso o "Luku Demo" tem de ser criado outra vez: no
      servidor, `php artisan store:demo-restaurant`. Os revisores fazem os
      pedidos de teste lá, nunca num restaurante real.
- [ ] **Login Google na app.** Ver a secção 3: sem o SHA-1 da chave de
      assinatura do Google Play, o login falha na app instalada pela loja
      (é a causa de rejeição mais provável).
- [ ] **Push Android.** Web push confirmado nos dois sentidos no teste do passo 9; o
      push Android (FCM) só se confirma no telemóvel, com `push:check <email>`.
- [ ] **Restaurantes visíveis.** A 10/12/2026 só 1 restaurante é público; os 39
      do menus.ao estão por ativar em `/sistema/importados`. Uma app quase vazia
      arrisca a rejeição por "funcionalidade mínima": ativar antes de enviar.
- [ ] **Testar num telemóvel real**, com o AAB instalado pela faixa de teste
      interno: login Google, pedido ao Luku Demo, notificação, leitor de QR,
      localização, modo avião (deve aparecer a página "sem ligação"), botão
      voltar, apagar conta.

## 2. Gerar o AAB

O Java do Android Studio é o 25, que o Gradle 8.14 não aceita. Usar o JDK 21
que já está em `C:\Users\Mena\.jdks\jbr-21.0.11`.

```powershell
# na raiz do repo
$env:CAP_SERVER_URL="https://luku.ao"; npx cap sync android
cd android
$env:JAVA_HOME="C:\Users\Mena\.jdks\jbr-21.0.11"; .\gradlew.bat bundleRelease
# resultado: android\app\build\outputs\bundle\release\app-release.aab
```

- Nome do pacote: **`com.luku.app`**. É o que está em `android/app/build.gradle`,
  no Firebase (`google-services.json`) e no cliente OAuth Android. Fica para
  sempre depois do primeiro envio. (O `appId` `ao.luku.app` do
  `capacitor.config.ts` é o da Apple e não muda o Android.)
- Android mínimo 8.0: `minSdkVersion = 26` em `android/variables.gradle` (o
  leitor de QR não compila abaixo). `targetSdkVersion = 36`, o que o Google
  Play exige desde 31/08/2026.
- Cada envio novo precisa de `versionCode` maior em `android/app/build.gradle`
  (1, 2, 3…); `versionName` é o que o utilizador vê ("1.0", "1.0.1"…).
- Assinatura: o `luku-release.keystore` é a **chave de upload**. Na Play
  Console, aceitar a "Assinatura de apps do Google Play": a Google guarda a
  chave final.
- Sempre que `android/` for recriado (`npx cap add android`), repor à mão o
  que está no `capacitor/README.md` (manifest, `LukuApplication.java`,
  `keystore.properties`, `google-services.json`).

## 3. Login Google (Google Cloud Console)

1. **Ecrã de consentimento OAuth** em estado **"Em produção"**, não "Em
   teste" (em teste, só as contas da lista de testadores conseguem entrar).
2. **Cliente OAuth do tipo Android**, pacote `com.luku.app`, com o SHA-1 de
   cada chave que assina a app (é preciso um cliente por SHA-1):
   - chave de upload (`luku-release.keystore`):
     `F9:E2:D2:D9:2F:1F:84:23:31:F0:D8:FF:A0:BD:1C:A0:3E:D8:E7:55`
   - chave de assinatura do Google Play: só existe depois do primeiro envio.
     Play Console → a app → _Teste e lançamento_ → _Integridade da app_ →
     _Assinatura de apps_ → "Certificado da chave de assinatura da app" → SHA-1.
     **Sem este, o login falha em qualquer instalação feita pela loja.**
   - (debug, para testar com `npm run android:run`:
     `8E:A2:E9:FD:59:6F:F8:A1:52:C4:FE:57:5E:05:F3:34:E0:B9:2E:EB`)

## 4. Play Console: criar a app

- Nome da app: **Luku: Restaurantes de Angola** (28 de 30 carateres)
- Idioma predefinido: Português (Portugal), pt-PT
- App, gratuita
- Declarações: cumpre as políticas do programa e as leis de exportação dos EUA

## 5. Ficha da loja

Sem "o melhor", "nº 1" e afins no nome ou na descrição breve (a política de
metadados proíbe), sem preços, e sem falar de contas de restaurante.

**Descrição breve** (até 80):

> Descubra restaurantes em Angola, veja o cardápio, faça o pedido e reserve mesa.

**Descrição completa:**

> Com a Luku, escolher onde comer em Angola é simples. Explore os restaurantes
> perto de si, veja o cardápio completo com preços e fotos, e faça o seu pedido
> ou reserve a sua mesa em poucos toques.
>
> O QUE PODE FAZER
> • Encontrar restaurantes perto de si, em qualquer província de Angola
> • Ver cardápios completos, sempre atualizados pelo próprio restaurante
> • Pedir para entrega, para levantar no restaurante ou à mesa, conforme o que
> cada restaurante oferece
> • Reservar mesa para o dia e a hora que quiser, sem telefonemas
> • Ler o QR Code da mesa e ver o cardápio desse restaurante na hora
> • Indicar preferências alimentares e ingredientes que não pode comer — o
> restaurante é avisado em cada pedido
> • Seguir os seus restaurantes, ver novidades, stories e promoções
> • Guardar pratos e restaurantes favoritos
> • Receber notificações sobre o estado dos seus pedidos e reservas
> • Avaliar os restaurantes onde comeu
>
> PAGAMENTO
> A Luku liga-o ao restaurante: o pagamento é feito diretamente ao
> restaurante, pelos meios que ele aceita. A app não cobra nada ao cliente.
>
> PRIVACIDADE
> Entra com a sua conta Google. Pode descarregar os seus dados ou apagar a conta
> a qualquer momento, no seu Perfil.
>
> Dúvidas ou sugestões: ola@luku.ao

- Categoria: **Comidas e bebidas**; etiquetas à escolha (restaurantes, entrega de comida)
- Email de contacto: `ola@luku.ao` · Site: `https://luku.ao`
- Política de privacidade: `https://luku.ao/privacidade`
- Gráficos: ícone 512×512 PNG; gráfico de destaque 1024×500; **pelo menos 4
  capturas do telemóvel** (9:16, 1080×1920 serve), tiradas **na app Android**.
  Só ecrãs de cliente: início, cardápio, restaurante, pedido, reserva. Nunca o
  painel do restaurante, e nada com preços de planos.

## 6. Conteúdo da app (Política → Conteúdo da app)

**Acesso à app** → "Todas ou algumas funcionalidades estão restritas". Instruções
(em inglês, para os revisores):

> This is the customer app of Luku, a restaurant discovery, ordering and table
> reservation service in Angola. Sign in with any Google account (button
> "Continuar com Google"); no other credentials are needed.
> To place a test order or reservation, search for the restaurant "Luku Demo"
> (exact name) and use it — it is a test restaurant, please do not order from
> real restaurants.
> There are no in-app purchases: orders and reservations are for physical goods
> and services (food, tables) and are paid directly to the restaurant.

**Anúncios** → Não. A app não tem SDK de publicidade nem espaços pagos a
terceiros; as promoções são descontos dos próprios restaurantes sobre a comida.

**Classificação de conteúdo** (questionário IARC) → email `ola@luku.ao`;
categoria de loja/comércio. Responder com verdade:

- Interação entre utilizadores / conteúdo gerado: **sim** (avaliações públicas);
  há denúncia e bloqueio.
- Partilha da localização com outros utilizadores: não (o restaurante recebe a
  morada que o cliente escolhe para a entrega, não a posição do telemóvel).
- Compras digitais: não.
- Álcool: se os cardápios têm bebidas alcoólicas que se podem pedir, dizer que
  sim. Sobe a classificação etária, mas é o correto.

**Público-alvo** → **18 anos ou mais** (a app pode vender álcool e não é para
crianças; fica fora das regras de famílias). Não apelativa para crianças.

**Apps de notícias**: não · **Apps governamentais**: não ·
**Funcionalidades financeiras**: "A minha app não oferece funcionalidades
financeiras" · **Saúde**: nenhuma.

**Eliminação de conta** → sim, na app (Perfil) e na web:
`https://luku.ao/eliminar-conta`. Ao apagar, a conta e os dados pessoais saem;
os pedidos ficam no histórico do restaurante sem nome, contacto nem morada.

### Segurança dos dados

- Recolhe dados: **sim** · Partilha com terceiros: **não** (o restaurante
  recebe o pedido porque o cliente o envia, e os fornecedores técnicos tratam
  dados em nome da Luku: nada disso conta como "partilha")
- Encriptados em trânsito: **sim** (HTTPS) · Pode pedir a eliminação: **sim**

| Tipo de dados                         | Obrigatório? | Finalidade                                                                  |
| ------------------------------------- | ------------ | --------------------------------------------------------------------------- |
| Nome                                  | sim          | Funcionalidade da app, gestão da conta                                      |
| Endereço de email                     | sim          | Gestão da conta, comunicações                                               |
| IDs do utilizador                     | sim          | Gestão da conta                                                             |
| Número de telefone                    | opcional     | Funcionalidade da app (o restaurante contacta sobre o pedido)               |
| Morada                                | opcional     | Funcionalidade da app (entrega)                                             |
| Localização aproximada e precisa      | opcional     | Funcionalidade da app (restaurantes perto, preencher a morada)              |
| Histórico de compras                  | opcional     | Funcionalidade da app (pedidos e reservas)                                  |
| Fotos                                 | opcional     | Funcionalidade da app (comprovativos)                                       |
| Ficheiros e documentos                | opcional     | Funcionalidade da app (comprovativos em PDF)                                |
| Outro conteúdo gerado pelo utilizador | opcional     | Funcionalidade da app (avaliações, notas do pedido)                         |
| Outras mensagens na app               | opcional     | Apoio ao cliente (formulário de contacto)                                   |
| Interações na app                     | opcional     | Funcionalidade da app, personalização (favoritos, seguir, visitas a perfis) |
| IDs do dispositivo ou outros          | opcional     | Funcionalidade da app (notificações push)                                   |

A política em `/privacidade` foi atualizada (10/12/2026) para dizer o mesmo:
localização, identificador de notificações, câmara do QR, Firebase e mapas.

### Permissões que a app pede

Localização aproximada e precisa (só com a app aberta), notificações, câmara
(leitor de QR) e internet. Nenhuma permissão restrita (sem localização em
segundo plano, SMS, contactos ou acesso a todos os ficheiros), por isso não há
formulários de declaração de permissões.

## 7. Testes e lançamento

- **Conta pessoal criada depois de novembro de 2023:** antes de pedir acesso
  à produção, é obrigatório um **teste fechado com pelo menos 12 testadores
  inscritos durante 14 dias seguidos**. Começar já pela faixa de **teste
  interno** (até 100 pessoas, sem revisão demorada) para validar o login e o
  push, e depois passar ao teste fechado com os 12.
- Países: Angola (e Portugal, se fizer sentido para a diáspora).
- Ver o **relatório de pré-lançamento** de cada envio: os robôs da Google abrem
  a app e mostram falhas e capturas.
