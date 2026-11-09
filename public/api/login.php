<?php
/** POST {funcionario_id, pin}: entra no sistema. */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('POST');
Http::exigirCsrf();

/** @var Estoque\ServicoAuth $AUTH */
Http::executar(static function () use ($AUTH): array {
    $dados = Http::corpoJson();
    $id  = Http::inteiro($dados, 'funcionario_id');
    $pin = Http::texto($dados, 'pin', 20);

    $funcionario = $AUTH->login($id, $pin, Http::ip());

    // Troca o id da sessão depois de autenticar, contra fixação de sessão.
    session_regenerate_id(true);
    $_SESSION['funcionario_id']   = $funcionario['id'];
    $_SESSION['funcionario_nome'] = $funcionario['nome'];
    $_SESSION['ultimo_acesso']    = time();

    return ['funcionario' => $funcionario, 'csrf' => Http::tokenCsrf()];
});
