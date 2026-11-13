<?php
/** GET ?id=: dados do produto e aviso de vencido (sem quantidades). */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;
use Estoque\VisaoFuncionario;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoEstoque $ESTOQUE */
Http::executar(static function () use ($ESTOQUE): array {
    Http::exigirFuncionario();

    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null) {
        throw new Estoque\ErroDeValidacao('Produto inválido.', 'produto_invalido');
    }

    // Sem quantidades: só o administrador vê saldo.
    return VisaoFuncionario::situacao($ESTOQUE->situacao($id));
});
