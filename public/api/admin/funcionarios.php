<?php
/**
 * GET  : lista funcionários (sem hash nenhum) e quantas movimentações cada um tem.
 * POST : cria ou edita. PIN em branco na edição mantém o atual.
 */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

/** @var Estoque\ServicoAdmin $ADMIN */
Http::executar(static function () use ($ADMIN): array {
    $admin = Http::exigirAdmin();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        return $ADMIN->listarFuncionarios();
    }

    Http::exigirMetodo('POST');
    Http::exigirCsrf();

    return $ADMIN->salvarFuncionario(Http::corpoJson(), $admin['id'], Http::ip());
});
