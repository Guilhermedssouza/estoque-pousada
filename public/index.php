<?php
/** Tela do funcionário. Uma página só, trocando de passo por JavaScript. */
declare(strict_types=1);

require __DIR__ . '/_carregar.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f6b55">
<title>Estoque da Pousada</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icone.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icone.svg">
<link rel="stylesheet" href="assets/style.css?v=1">
</head>
<body>

<header class="topo" id="topo" hidden>
  <button type="button" class="voltar" id="btn-voltar" aria-label="Voltar">&#8592;</button>
  <span class="topo-titulo" id="topo-titulo">Estoque</span>
  <button type="button" class="sair" id="btn-sair">Sair</button>
</header>

<main id="palco">

  <!-- 1. Quem é você -->
  <section class="tela" id="tela-nome">
    <h1>Quem é você?</h1>
    <div class="lista" id="lista-funcionarios"></div>
  </section>

  <!-- 2. PIN -->
  <section class="tela" id="tela-pin" hidden>
    <h1 id="pin-titulo">Digite seu PIN</h1>
    <div class="pin-marcas" id="pin-marcas" aria-live="polite"></div>
    <div class="teclado" id="teclado-pin"></div>
  </section>

  <!-- 3. Produto -->
  <section class="tela" id="tela-produto" hidden>
    <h1>Qual produto?</h1>
    <input type="search" id="busca" class="busca" placeholder="Digite o nome" autocomplete="off"
           enterkeyhint="search" aria-label="Buscar produto pelo nome">
    <div class="filtros" id="filtros"></div>
    <div class="lista" id="lista-produtos"></div>
  </section>

  <!-- 4. Entrada ou saída -->
  <section class="tela" id="tela-acao" hidden>
    <div class="cartao-produto">
      <strong id="acao-produto"></strong>
      <div class="cartao-linha">
        <span class="saldo">Disponível: <b id="acao-saldo"></b></span>
        <span class="saldo" id="acao-categoria"></span>
      </div>
      <span id="acao-aviso" class="aviso" hidden></span>
    </div>
    <ul class="lotes" id="acao-lotes" hidden></ul>
    <div class="acoes">
      <button type="button" class="grandao entrada" data-tipo="ENTRADA">
        <span class="sinal">+</span> ENTRADA
      </button>
      <button type="button" class="grandao saida" data-tipo="SAIDA">
        <span class="sinal">&minus;</span> SAÍDA
      </button>
    </div>
  </section>

  <!-- 5. Quantidade -->
  <section class="tela" id="tela-quantidade" hidden>
    <h1 id="qtd-titulo"></h1>
    <div class="visor" id="visor">0</div>
    <div class="teclado" id="teclado-qtd"></div>
    <button type="button" class="grandao continuar" id="btn-qtd-ok">Continuar</button>
  </section>

  <!-- 6. Validade -->
  <section class="tela" id="tela-validade" hidden>
    <h1>Vence quando?</h1>
    <input type="date" id="validade" class="data" aria-label="Data de vencimento">
    <div class="data-grande" id="data-grande">--/--/----</div>
    <p class="dica" id="dica-validade">Confira a data antes de confirmar.</p>
    <button type="button" class="grandao continuar" id="btn-validade-ok">Confirmar data</button>
  </section>

  <!-- 7. Confirmação -->
  <section class="tela" id="tela-confirma" hidden>
    <h1>Confere?</h1>
    <dl class="resumo" id="resumo"></dl>
    <button type="button" class="grandao confirmar" id="btn-confirmar">CONFIRMAR</button>
    <button type="button" class="secundario" id="btn-cancelar">Cancelar</button>
  </section>

  <!-- 8. Pronto -->
  <section class="tela centrada" id="tela-ok" hidden>
    <div class="marca-ok" aria-hidden="true">&#10003;</div>
    <h1 id="ok-titulo">Registrado</h1>
    <p class="ok-detalhe" id="ok-detalhe"></p>
    <button type="button" class="grandao continuar" id="btn-novo">Registrar outro</button>
  </section>

</main>

<div class="aviso-erro" id="erro" role="alert" hidden></div>
<div class="carregando" id="carregando" hidden aria-live="polite">Aguarde...</div>

<script src="assets/app.js?v=1"></script>
</body>
</html>
