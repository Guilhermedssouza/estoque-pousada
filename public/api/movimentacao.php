<?php
/**
 * POST: grava a movimentação do funcionário.
 *
 * Corpo: {
 *   produto_id: int,
 *   tipo: "ENTRADA" | "SAIDA" | "DESCARTE_VENCIMENTO",
 *   quantidade: "2,5",
 *   validade: "AAAA-MM-DD"   (só em ENTRADA de produto com validade)
 *   observacao: string|null,
 *   chave: uuid              (gerado no celular, evita registro em dobro)
 *   confirmado: bool         (true depois que o funcionário confirmou a data)
 * }
 */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\ErroDeValidacao;
use Estoque\ErroDeNegocio;
use Estoque\Http;
use Estoque\VisaoFuncionario;

Http::exigirMetodo('POST');
Http::exigirCsrf();

/** @var Estoque\ServicoEstoque $ESTOQUE */
Http::executar(static function () use ($ESTOQUE): array {
    $funcionario = Http::exigirFuncionario();
    $dados = Http::corpoJson();

    $produtoId  = Http::inteiro($dados, 'produto_id');
    $tipo       = Http::texto($dados, 'tipo', 20);
    $quantidade = Http::texto($dados, 'quantidade', 20);
    $observacao = Http::texto($dados, 'observacao', 500);
    $chave      = Http::texto($dados, 'chave', 36);
    $confirmado = ($dados['confirmado'] ?? false) === true;
    $validade   = Http::texto($dados, 'validade', 10);

    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $chave)) {
        throw new ErroDeValidacao('Identificador da operação inválido.', 'chave_invalida');
    }

    try {
    $resultado = match ($tipo) {
        'ENTRADA' => $ESTOQUE->registrarEntrada(
            $produtoId,
            $quantidade,
            $validade !== '' ? $validade : null,
            $funcionario['id'],
            null,
            $chave,
            $confirmado,
            'ENTRADA',
            $observacao !== '' ? $observacao : null
        ),
        'SAIDA' => $ESTOQUE->registrarSaida(
            $produtoId,
            $quantidade,
            $funcionario['id'],
            null,
            $chave,
            $observacao !== '' ? $observacao : null
        ),
        // DESCARTE_VENCIMENTO NÃO entra aqui de propósito: dar baixa em lote
        // vencido é ação do admin, no painel. O funcionário só faz entrada e
        // saída. Deixar o tipo aberto neste endpoint permitiria sumir com
        // estoque vencido sem o responsável saber.
        default => throw new ErroDeValidacao('Tipo de movimentação inválido.', 'tipo_invalido'),
    };
    } catch (ErroDeNegocio $e) {
        // A recusa por saldo não pode revelar quanto tem: só o admin vê isso.
        if ($e->codigo() === 'saldo_insuficiente') {
            throw new ErroDeNegocio(VisaoFuncionario::MENSAGEM_RECUSA, 'saldo_insuficiente');
        }
        throw $e;
    }

    return ['movimentacao' => VisaoFuncionario::movimentacao($resultado)];
});
