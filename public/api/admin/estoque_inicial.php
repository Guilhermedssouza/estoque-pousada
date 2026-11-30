<?php
/**
 * POST {produto_id, quantidade, validade, observacao, chave, confirmado}
 *
 * Lança o primeiro lote de um produto direto pelo painel (sem precisar
 * passar pelo celular). Reaproveita a MESMA validação de data que a tela
 * do funcionário usa — recusa data já vencida e pede confirmação se a data
 * passar do prazo plausível do produto (Requisito 12) — não existe um
 * caminho "sem checagem" só porque é o admin digitando.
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
    $quantidade = Http::texto($dados, 'quantidade', 20);
    $validade   = Http::texto($dados, 'validade', 10);
    $observacao = Http::texto($dados, 'observacao', 500);
    $chave      = Http::texto($dados, 'chave', 36);
    $confirmado = ($dados['confirmado'] ?? false) === true;

    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $chave)) {
        throw new ErroDeValidacao('Identificador da operação inválido.', 'chave_invalida');
    }

    $resultado = $ESTOQUE->registrarEntrada(
        $produtoId,
        $quantidade,
        $validade !== '' ? $validade : null,
        null,
        $admin['id'],
        $chave,
        $confirmado,
        'ESTOQUE_INICIAL',
        $observacao !== '' ? $observacao : null
    );

    $REPO_ADMIN->registrarAcaoAdmin(
        $admin['id'],
        'estoque.inicial_painel',
        'produto',
        $produtoId,
        $resultado['quantidade'],
        Http::ip(),
        $RELOGIO->agoraUtc()
    );

    return ['movimentacao' => $resultado];
});
