<?php
/** POST {usuario, senha}: entra no painel admin. */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('POST');
Http::exigirCsrf();

/** @var Estoque\ServicoAuth $AUTH */
/** @var Estoque\RepositorioAdmin $REPO_ADMIN */
Http::executar(static function () use ($AUTH, $REPO_ADMIN): array {
    $dados = Http::corpoJson();
    $usuario = Http::texto($dados, 'usuario', 60);
    $senha   = Http::texto($dados, 'senha', 200);

    $admin = $AUTH->loginAdmin($REPO_ADMIN, $usuario, $senha, Http::ip());

    session_regenerate_id(true);
    $_SESSION['admin_id']      = $admin['id'];
    $_SESSION['admin_usuario'] = $admin['usuario'];
    $_SESSION['ultimo_acesso'] = time();

    return ['admin' => ['usuario' => $admin['usuario']], 'csrf' => Http::tokenCsrf()];
});
