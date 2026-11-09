<?php
/** GET ?busca=&categoria_id=: lista produtos para a busca por nome. */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\Repositorio $REPO */
/** @var Estoque\Relogio $RELOGIO */
Http::executar(static function () use ($REPO, $RELOGIO): array {
    Http::exigirFuncionario();

    $busca = isset($_GET['busca']) ? trim((string) $_GET['busca']) : null;
    $categoria = isset($_GET['categoria_id']) && $_GET['categoria_id'] !== ''
        ? filter_var($_GET['categoria_id'], FILTER_VALIDATE_INT)
        : null;

    if ($categoria === false) {
        throw new Estoque\ErroDeValidacao('Categoria inválida.', 'categoria_invalida');
    }

    return [
        'categorias' => $REPO->categorias(),
        'produtos'   => $REPO->buscarProdutos($busca, $categoria, $RELOGIO->hoje(), 50),
    ];
});
