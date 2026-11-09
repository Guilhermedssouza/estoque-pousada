<?php
/** GET: estado da sessão do admin + token CSRF. */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\RepositorioAdmin $REPO_ADMIN */
Http::executar(static function () use ($REPO_ADMIN): array {
    $logado = !empty($_SESSION['admin_id']);

    return [
        'csrf'            => Http::tokenCsrf(),
        'logado'          => $logado,
        'admin'           => $logado ? ['usuario' => (string) $_SESSION['admin_usuario']] : null,
        // Quando não existe nenhum admin, a tela manda instalar primeiro.
        'precisa_instalar' => $REPO_ADMIN->totalAdministradores() === 0,
    ];
});
