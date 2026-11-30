<?php
/**
 * GET ?produto_id=NN : lotes do produto (saldo por lote, validade), sem o
 * filtro que a tela do funcionário usa. Só o painel admin chama isto — é
 * o que alimenta a gaveta de "Ajustar estoque".
 */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\ErroDeValidacao;
use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoEstoque $ESTOQUE */
Http::executar(static function () use ($ESTOQUE): array {
    Http::exigirAdmin();

    $produtoId = filter_var($_GET['produto_id'] ?? null, FILTER_VALIDATE_INT);
    if ($produtoId === false || $produtoId === null) {
        throw new ErroDeValidacao('Produto inválido.', 'produto_invalido');
    }

    return $ESTOQUE->situacao($produtoId);
});
