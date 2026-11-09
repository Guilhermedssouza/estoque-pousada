<?php
/**
 * GET ?qual=acesso|falhas|admin : logs do sistema.
 *
 * Só leitura. Não existe endpoint para apagar log, de propósito.
 */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAdmin $ADMIN */
Http::executar(static function () use ($ADMIN): array {
    Http::exigirAdmin();

    $qual = (string) ($_GET['qual'] ?? 'acesso');
    if (!in_array($qual, ['acesso', 'falhas', 'admin'], true)) {
        $qual = 'acesso';
    }

    $pagina = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT);
    if ($pagina === false || $pagina < 1) {
        $pagina = 1;
    }

    return $ADMIN->logs($qual, min($pagina, 10000));
});
