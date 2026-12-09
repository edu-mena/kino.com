# Passo 8B: reconstruir sem os dados da Fly

**Objetivo:** voltar a pôr a base de pé com o que existe fora do Fly. Só se faz se o utilizador confirmar que a Fly não vai libertar os dados.

**Recupera-se:**
- a configuração base (seeders);
- os 39 restaurantes do menus.ao com os pratos e as fotos, se o menus.ao ainda estiver online;
- o cardápio do GEP.

**Perde-se:**
- contas de utilizadores e de donos;
- restaurantes criados à mão;
- pedidos, reservas e avaliações;
- mesas e QR codes;
- uploads.

## Tarefas
1. Confirma com o utilizador que quer avançar sem os dados.
2. Guia-o nos "Comandos" abaixo (escritos no passo 6), um bloco de cada vez. O `menus-ao:import` é demorado. Para saber se ainda está a correr, usa `ps -eo args | grep -c "[a]rtisan menus-ao:import"`.
3. As localizações dos restaurantes do menus.ao perderam-se. Se o artifact de revisão do mapa (`https://claude.ai/artifact/J2JWJqGwReVCM1RM9ZBjt7`) tiver as coordenadas, propõe um comando para as repor. Se não tiver, ficam por geolocalizar.
4. Lembra o utilizador:
   - os donos dos restaurantes parceiros têm de se registar outra vez;
   - os QR codes de mesa já impressos deixam de funcionar.

## Comandos
Correm no SSH da Hostinger, a partir de `~/luku/backend`, com a app em manutenção. Confirmado no passo 6: o `DatabaseSeeder` corre `PaymentMethodSeeder`, `DeliveryPolicySeeder`, `OperatorSeeder`, `LukuInstitutionalSeeder` e `PackageTypeSeeder`, e **não** o `DemoRestaurantSeeder`.

**1. Estrutura e dados base.** O `OperatorSeeder` envia logo o email "definir senha" aos 2 operadores, por isso o `MAIL_*` do `.env` tem de estar certo antes.
```bash
cd ~/luku/backend
/opt/alt/php83/usr/bin/php artisan migrate --force
/opt/alt/php83/usr/bin/php artisan db:seed --force
```

**2. Restaurantes do menus.ao.** Demora, por isso corre em segundo plano e sobrevive se o SSH cair. As fotos vão para o disco de media (`MEDIA_DISK=public`).
```bash
cd ~/luku/backend
nohup /opt/alt/php83/usr/bin/php -d memory_limit=512M artisan menus-ao:import > ~/menus-ao-import.log 2>&1 &
```
Para acompanhar: `ps -eo args | grep -c "[a]rtisan menus-ao:import"` dá 1 enquanto corre e 0 quando acaba; `tail -5 ~/menus-ao-import.log` mostra o resumo. Os restaurantes ficam invisíveis até serem ativados em `/sistema/importados`.

**3. Ingredientes**, só depois de o passo 2 acabar:
```bash
cd ~/luku/backend
/opt/alt/php83/usr/bin/php artisan menus-ao:ingredients
```

**4. Cardápio do GEP.** O restaurante GEP tem de existir antes: o dono volta a registar-se e o pedido de parceria é aprovado em `/sistema`. O primeiro argumento é o id ou parte do nome; se aparecerem vários restaurantes, repete com o id. Primeiro corre o ensaio, depois a importação:
```bash
cd ~/luku/backend
/opt/alt/php83/usr/bin/php artisan menu:import-file "GEP" database/data/menus/gep.json --dry-run
/opt/alt/php83/usr/bin/php artisan menu:import-file "GEP" database/data/menus/gep.json
```

**5. Contagens:**
```bash
cd ~/luku/backend
/opt/alt/php83/usr/bin/php artisan tinker --execute 'echo json_encode(["users" => App\Models\User::count(), "restaurants" => App\Models\Restaurant::count(), "menu_items" => App\Models\MenuItem::count()]), PHP_EOL;'
```

## Registo
- 2026-12-09: `migrate` + `db:seed`. O SMTP é `smtp.hostinger.com:465` com remetente `ola@luku.ao`, porque a Hostinger recusa `nao-responder@`. Os 2 operadores foram criados, mas os links "definir senha" expiram em 60 min: reenviar no passo 9.
- menus.ao: 39 restaurantes, 6 252 pratos, 3 225 com foto. A Hostinger matou o processo no 97/109 e, ao relançá-lo, ficaram 2 a correr: 5 restaurantes duplicados, já apagados. Nunca correr 2 importações ao mesmo tempo.
- Ingredientes: já vêm da importação (1 940 pratos), o `menus-ao:ingredients` não acrescentou nenhum.
- Coordenadas: novo `menus-ao:geo` com `database/data/menus-ao-geo.json` (tirado do mapa de revisão): 38 repostas, o 16 à Esquina continua por localizar.
- Fica para o passo 9: o GEP (o dono regista-se, aprova-se em `/sistema`, depois `menu:import-file`). A Fly guarda os dados até 2027-01-09, mas só os devolve com as faturas pagas na totalidade.
