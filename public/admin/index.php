<?php
/** Painel admin. Uma página, cinco abas, carregadas por JavaScript. */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0f6b55">
<title>Painel — Estoque da Pousada</title>
<link rel="icon" href="../assets/icone.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/admin.css?v=3">
</head>
<body>

<!-- Entrada -->
<section class="tela-entrada" id="tela-login">
  <main class="caixa-entrada">
    <h1>Estoque da Pousada</h1>
    <h2>Painel do responsável</h2>
    <p class="aviso-bloqueio" id="aviso-instalar" hidden>
      Nenhum administrador cadastrado ainda. <a class="link" href="instalar.php">Criar agora</a>.
    </p>
    <form id="form-login" autocomplete="off">
      <label for="usuario">Usuário</label>
      <input id="usuario" name="usuario" type="text" required autocomplete="username">
      <label for="senha">Senha</label>
      <input id="senha" name="senha" type="password" required autocomplete="current-password">
      <button type="submit" class="botao-principal">Entrar</button>
    </form>
  </main>
</section>

<!-- Painel -->
<div id="app" hidden>
  <header class="barra">
    <span class="marca">Estoque da Pousada</span>
    <nav class="abas" id="abas">
      <button type="button" class="aba" data-aba="painel" aria-pressed="true">Painel</button>
      <button type="button" class="aba" data-aba="produtos" aria-pressed="false">Produtos</button>
      <button type="button" class="aba" data-aba="funcionarios" aria-pressed="false">Funcionários</button>
      <button type="button" class="aba" data-aba="historico" aria-pressed="false">Histórico</button>
      <button type="button" class="aba" data-aba="logs" aria-pressed="false">Logs</button>
    </nav>
    <span class="quem" id="quem"></span>
    <button type="button" class="botao-simples" id="btn-sair">Sair</button>
  </header>

  <main class="conteudo">

    <!-- PAINEL -->
    <section class="pagina" id="pg-painel">
      <div class="tiles" id="tiles"></div>

      <div class="grade-graficos">
        <figure class="cartao">
          <figcaption>
            <h3>Produtos por categoria</h3>
            <p class="sub">Quantos itens do catálogo têm e não têm estoque. É contagem de produtos, não soma de quantidade: somar 10 KG com 36 UN não significa nada.</p>
          </figcaption>
          <div class="legenda" id="legenda-categoria"></div>
          <div id="gr-categoria" class="grafico"></div>
        </figure>

        <figure class="cartao">
          <figcaption>
            <h3>Lotes vencendo nas próximas 4 semanas</h3>
            <p class="sub">Número de lotes com saldo que vencem em cada semana.</p>
          </figcaption>
          <div id="gr-vencimento" class="grafico"></div>
        </figure>
      </div>

      <div class="cartao">
        <h3>Vencidos ainda em estoque</h3>
        <p class="sub">Só o responsável dá baixa. Cada baixa fica registrada como movimentação, com seu usuário.</p>
        <div id="lista-vencidos"></div>
      </div>

      <div class="cartao">
        <h3>Vencendo em breve</h3>
        <div id="lista-vencendo"></div>
      </div>

      <div class="cartao">
        <h3>Abaixo do estoque mínimo</h3>
        <div id="lista-minimo"></div>
      </div>
    </section>

    <!-- PRODUTOS -->
    <section class="pagina" id="pg-produtos" hidden>
      <div class="acoes-topo">
        <input type="search" id="busca-produto" class="campo" placeholder="Buscar produto">
        <button type="button" class="botao-simples" id="btn-imprimir-estoque">Imprimir estoque</button>
        <button type="button" class="botao-principal" id="btn-novo-produto">Novo produto</button>
      </div>
      <div class="cartao sem-padding"><div id="tabela-produtos"></div></div>
    </section>

    <!-- FUNCIONÁRIOS -->
    <section class="pagina" id="pg-funcionarios" hidden>
      <div class="acoes-topo">
        <p class="sub">Funcionário nunca é apagado: só fica inativo, para o histórico continuar fazendo sentido.</p>
        <button type="button" class="botao-principal" id="btn-novo-funcionario">Novo funcionário</button>
      </div>
      <div class="cartao sem-padding"><div id="tabela-funcionarios"></div></div>
    </section>

    <!-- HISTÓRICO -->
    <section class="pagina" id="pg-historico" hidden>
      <form class="filtros-linha" id="filtros-historico">
        <label>De <input type="date" name="de" class="campo"></label>
        <label>Até <input type="date" name="ate" class="campo"></label>
        <label>Funcionário <select name="funcionario_id" class="campo"><option value="">Todos</option></select></label>
        <label>Categoria <select name="categoria_id" class="campo"><option value="">Todas</option></select></label>
        <label>Tipo <select name="tipo" class="campo">
          <option value="">Todos</option>
          <option value="ENTRADA">Entrada</option>
          <option value="SAIDA">Saída</option>
          <option value="ESTOQUE_INICIAL">Estoque inicial</option>
          <option value="AJUSTE">Ajuste</option>
          <option value="DESCARTE_VENCIMENTO">Descarte por vencimento</option>
        </select></label>
        <button type="submit" class="botao-principal">Filtrar</button>
        <button type="button" class="botao-simples" id="btn-exportar">Exportar para Excel</button>
      </form>
      <div class="cartao sem-padding"><div id="tabela-historico"></div></div>
      <div class="paginacao" id="pag-historico"></div>
    </section>

    <!-- LOGS -->
    <section class="pagina" id="pg-logs" hidden>
      <div class="sub-abas" id="sub-abas-logs">
        <button type="button" class="chip" data-log="acesso" aria-pressed="true">Entradas no sistema</button>
        <button type="button" class="chip" data-log="falhas" aria-pressed="false">Só as falhas</button>
        <button type="button" class="chip" data-log="admin" aria-pressed="false">Ações do responsável</button>
      </div>
      <p class="sub">Nenhum log pode ser apagado pelo sistema: não existe tela nem endpoint para isso.</p>
      <div class="cartao sem-padding"><div id="tabela-logs"></div></div>
      <div class="paginacao" id="pag-logs"></div>
    </section>

  </main>
</div>

<!-- Formulário lateral (produto / funcionário / baixa) -->
<div class="fundo-modal" id="fundo-modal" hidden></div>
<aside class="gaveta" id="gaveta" hidden aria-label="Formulário">
  <header class="gaveta-topo">
    <h2 id="gaveta-titulo"></h2>
    <button type="button" class="botao-simples" id="btn-fechar-gaveta">Fechar</button>
  </header>
  <form id="gaveta-form" autocomplete="off"></form>
</aside>

<div class="aviso-erro" id="erro" role="alert" hidden></div>
<div class="aviso-ok-flutuante" id="ok" role="status" hidden></div>
<div class="carregando" id="carregando" hidden>Carregando...</div>

<script src="assets/admin.js?v=3"></script>
</body>
</html>
