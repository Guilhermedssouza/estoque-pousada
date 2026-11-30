<?php
/**
 * Conferência de estoque, pronta para imprimir ou "salvar como PDF" pelo
 * próprio navegador — sem biblioteca de PDF no servidor (shared hosting
 * nem sempre libera a extensão, e a VM de desenvolvimento não dá pra testar
 * isso direito). Mostra o saldo do sistema e deixa colunas em branco para o
 * funcionário anotar a contagem física ao lado, na hora da conferência.
 *
 * Só leitura: nenhuma gravação acontece aqui.
 */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;
use Estoque\Relogio;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAdmin $ADMIN */
/** @var Estoque\Relogio $RELOGIO */

$admin = Http::exigirAdmin();

$dados = $ADMIN->listarProdutos();
$produtos = array_values(array_filter($dados['produtos'], static fn(array $p): bool => $p['ativo']));

$categoriaId = filter_var($_GET['categoria_id'] ?? null, FILTER_VALIDATE_INT);
if ($categoriaId !== false && $categoriaId !== null) {
    $produtos = array_values(array_filter(
        $produtos,
        static fn(array $p): bool => $p['categoria_id'] === $categoriaId
    ));
}

$busca = trim((string) ($_GET['busca'] ?? ''));
if ($busca !== '') {
    $termo = mb_strtolower($busca);
    $produtos = array_values(array_filter($produtos, static function (array $p) use ($termo): bool {
        return mb_strpos(mb_strtolower($p['nome']), $termo) !== false
            || str_contains($p['codigo'], $termo);
    }));
}

// Agrupado por categoria, na mesma ordem que o painel já usa (categoria, nome).
$porCategoria = [];
foreach ($produtos as $p) {
    $porCategoria[$p['categoria']][] = $p;
}

$categoriaNome = null;
foreach ($dados['categorias'] as $c) {
    if ((int) $c['id'] === $categoriaId) {
        $categoriaNome = $c['nome'];
        break;
    }
}

$agora = $RELOGIO->agora()->setTimezone(new \DateTimeZone(Relogio::FUSO_LOCAL));
$geradoEm = $agora->format('d/m/Y H:i');
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Conferência de estoque — <?= htmlspecialchars($geradoEm) ?></title>
<link rel="stylesheet" href="assets/relatorio.css?v=1">
</head>
<body>

<div class="barra-impressao">
  <button type="button" id="btn-imprimir" class="botao-principal">Imprimir / salvar em PDF</button>
  <span class="dica">No diálogo de impressão, escolha "Salvar como PDF" para baixar o arquivo em vez de imprimir no papel.</span>
</div>

<header class="cabecalho-relatorio">
  <h1>Conferência de estoque — Pousada</h1>
  <p>Gerado em <?= htmlspecialchars($geradoEm) ?> (horário de São Paulo) por <?= htmlspecialchars($admin['usuario']) ?>.</p>
  <?php if ($categoriaNome !== null): ?>
    <p>Categoria: <?= htmlspecialchars($categoriaNome) ?></p>
  <?php endif; ?>
  <?php if ($busca !== ''): ?>
    <p>Filtro de busca: "<?= htmlspecialchars($busca) ?>"</p>
  <?php endif; ?>
  <p class="aviso-relatorio">
    "Saldo no sistema" é o estoque disponível no banco agora. As colunas em
    branco são para preencher à mão durante a conferência — nada aqui grava
    de volta no sistema. Para corrigir o saldo depois de contar, use
    "Ajustar" no painel, produto por produto.
  </p>
</header>

<div class="campos-cabecalho">
  <label>Responsável pela contagem <span class="linha-preencher"></span></label>
  <label>Data <span class="linha-preencher linha-curta"></span></label>
</div>

<?php if ($produtos === []): ?>
  <p>Nenhum produto ativo encontrado com esse filtro.</p>
<?php endif; ?>

<?php foreach ($porCategoria as $categoria => $itens): ?>
  <h2 class="titulo-categoria"><?= htmlspecialchars($categoria) ?></h2>
  <table class="tabela-relatorio">
    <thead>
      <tr>
        <th class="col-codigo">Código</th>
        <th class="col-produto">Produto</th>
        <th class="col-un">Un.</th>
        <th class="col-num">Saldo no sistema</th>
        <th class="col-num col-preencher">Contagem física</th>
        <th class="col-obs col-preencher">Observação</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($itens as $p): ?>
      <tr>
        <td class="col-codigo"><?= htmlspecialchars($p['codigo']) ?></td>
        <td class="col-produto">
          <?= htmlspecialchars($p['nome']) ?><?php if ($p['vencido_mil'] > 0): ?><span class="aviso-vencido"> (<?= htmlspecialchars($p['vencido']) ?> vencido em estoque)</span><?php endif; ?>
        </td>
        <td class="col-un"><?= htmlspecialchars($p['unidade_sigla']) ?></td>
        <td class="col-num"><?= htmlspecialchars($p['disponivel']) ?></td>
        <td class="col-num col-preencher"></td>
        <td class="col-obs col-preencher"></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endforeach; ?>

<section class="observacoes-gerais">
  <h2>Observações gerais da conferência</h2>
  <div class="linha-observacao"></div>
  <div class="linha-observacao"></div>
  <div class="linha-observacao"></div>
</section>

<script src="assets/relatorio.js?v=1"></script>
</body>
</html>
