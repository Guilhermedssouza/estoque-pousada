<?php
/**
 * GET  : lista produtos com saldo, categorias, unidades e o próximo código livre.
 * POST : cria ou edita produto (com `id` = edita).
 */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

/** @var Estoque\ServicoAdmin $ADMIN */
Http::executar(static function () use ($ADMIN): array {
    $admin = Http::exigirAdmin();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        return $ADMIN->listarProdutos();
    }

    Http::exigirMetodo('POST');
    Http::exigirCsrf();

    return $ADMIN->salvarProduto(Http::corpoJson(), $admin['id'], Http::ip());
});
