<?php
/**
 * POST {produto_id, lote_id, quantidade, observacao, chave}
 * Dá baixa em lote VENCIDO. É a única forma de tirar vencido do estoque,
 * e só o admin faz. Fica registrado como movimentação, com o responsável.
 */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\ErroDeValidacao;
use Estoque\Http;

Http::exigirMetodo('POST');
Http::exigirCsrf();

/** @var Estoque\ServicoEstoque $ESTOQUE */
/** @var Estoque\RepositorioAdmin $REPO_ADMIN */
/** @var Estoque\Relogio $RELOGIO */
Http::executar(static function () use ($ESTOQUE, $REPO_ADMIN, $RELOGIO): array {
    $admin = Http::exigirAdmin();
    $dados = Http::corpoJson();

    $produtoId  = Http::inteiro($dados, 'produto_id');
    $loteId     = Http::inteiro($dados, 'lote_id');
    $quantidade = Http::texto($dados, 'quantidade', 20);
    $observacao = Http::texto($dados, 'observacao', 500);
    $chave      = Http::texto($dados, 'chave', 36);

    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $chave)) {
        throw new ErroDeValidacao('Identificador da operação inválido.', 'chave_invalida');
    }

    $resultado = $ESTOQUE->registrarDescarte(
        $produtoId,
        $quantidade,
        null,
        $admin['id'],
        $chave,
        $observacao !== '' ? $observacao : 'Baixa de lote vencido pelo painel',
        $loteId
    );

    $REPO_ADMIN->registrarAcaoAdmin(
        $admin['id'],
        'estoque.descartar_vencido',
        'lote',
        $loteId,
        'produto ' . $produtoId . ', ' . $resultado['quantidade'],
        Http::ip(),
        $RELOGIO->agoraUtc()
    );

    return ['movimentacao' => $resultado];
});
