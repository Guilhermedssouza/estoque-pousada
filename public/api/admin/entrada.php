<?php
/**
 * POST {produto_id, quantidade, validade, observacao, chave, confirmado}
 *
 * Lança uma entrada de estoque pelo painel — a mesma operação que o
 * funcionário faz pelo celular, só que digitada pelo admin (produto que já
 * tinha lote e chegou mais, com validade igual ou diferente). O tipo da
 * movimentação é decidido aqui, não pelo navegador: ESTOQUE_INICIAL se o
 * produto ainda não tem nenhum lote, ENTRADA se já tem. Mesma validação de
 * data nos dois casos — recusa vencida, confirma se longe demais do prazo
 * plausível do produto (Requisito 12). Não existe atalho sem checagem só
 * porque é o admin digitando.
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

    // Decidido pelo servidor, com o estado atual do banco — não pelo que o
    // navegador viu quando abriu a gaveta, que pode já estar desatualizado.
    $situacao = $ESTOQUE->situacao($produtoId);
    $temLote = $situacao['lotes'] !== [] || $situacao['lotes_vencidos'] !== [];
    $tipo = $temLote ? 'ENTRADA' : 'ESTOQUE_INICIAL';

    $resultado = $ESTOQUE->registrarEntrada(
        $produtoId,
        $quantidade,
        $validade !== '' ? $validade : null,
        null,
        $admin['id'],
        $chave,
        $confirmado,
        $tipo,
        $observacao !== '' ? $observacao : null
    );

    $REPO_ADMIN->registrarAcaoAdmin(
        $admin['id'],
        'estoque.entrada_painel',
        'produto',
        $produtoId,
        $tipo . ' ' . $resultado['quantidade'],
        Http::ip(),
        $RELOGIO->agoraUtc()
    );

    return ['movimentacao' => $resultado];
});
