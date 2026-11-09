<?php
/** POST: encerra a sessão do funcionário. */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('POST');
Http::exigirCsrf();

Http::executar(static function (): array {
    Http::encerrarSessao();
    return [];
});
