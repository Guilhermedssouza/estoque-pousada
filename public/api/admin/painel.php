<?php
/** GET: indicadores, alertas e dados dos gráficos. */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAdmin $ADMIN */
Http::executar(static function () use ($ADMIN): array {
    Http::exigirAdmin();
    return $ADMIN->painel();
});
