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
(Escritos no passo 6.)

## Registo
