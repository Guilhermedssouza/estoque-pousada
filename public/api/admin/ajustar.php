<?php
/**
 * POST {produto_id, lote_id, quantidade, observacao, chave}
 *
 * Ajuste de estoque pelo painel. NÃO existe edição direta de saldo: isto
 * grava uma movimentação do tipo AJUSTE (positiva acrescenta, negativa
 * retira), do mesmo jeito que qualquer outra entrada ou saída. Motivo
 * obrigatório. O saldo continua sendo a soma das movimentações do lote.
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

    if ($observacao === '') {
        throw new ErroDeValidacao('Informe o motivo do ajuste.', 'observacao_obrigatoria');
    }
    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $chave)) {
        throw new ErroDeValidacao('Identificador da operação inválido.', 'chave_invalida');
    }

    $resultado = $ESTOQUE->registrarAjuste(
        $produtoId,
        $loteId,
        $quantidade,
        $observacao,
        $admin['id'],
        null,
        $chave
    );

    $REPO_ADMIN->registrarAcaoAdmin(
        $admin['id'],
        'estoque.ajustar',
        'lote',
        $loteId,
        'produto ' . $produtoId . ', ' . $resultado['quantidade'] . ' — ' . $observacao,
        Http::ip(),
        $RELOGIO->agoraUtc()
    );

    return ['movimentacao' => $resultado];
});
