<?php
/** GET: estado da sessão + token CSRF + lista de nomes para a tela de entrada. */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAuth $AUTH */
Http::executar(static function () use ($AUTH): array {
    $logado = !empty($_SESSION['funcionario_id']);

    return [
        'csrf'         => Http::tokenCsrf(),
        'logado'       => $logado,
        'funcionario'  => $logado
            ? ['id' => (int) $_SESSION['funcionario_id'], 'nome' => (string) $_SESSION['funcionario_nome']]
            : null,
        'funcionarios' => $logado ? [] : $AUTH->funcionariosParaTela(),
    ];
});
