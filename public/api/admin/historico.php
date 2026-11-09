<?php
/** GET: histórico de movimentações, filtrável. Append-only: só leitura. */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAdmin $ADMIN */
Http::executar(static function () use ($ADMIN): array {
    Http::exigirAdmin();
    return $ADMIN->historico(filtrosDaUrl(), paginaDaUrl());
});

function filtrosDaUrl(): array
{
    $f = [];
    foreach (['produto_id', 'categoria_id', 'funcionario_id'] as $campo) {
        if (($_GET[$campo] ?? '') !== '') {
            $v = filter_var($_GET[$campo], FILTER_VALIDATE_INT);
            if ($v !== false) {
                $f[$campo] = $v;
            }
        }
    }
    foreach (['de', 'ate'] as $campo) {
        $v = (string) ($_GET[$campo] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $f[$campo] = $v;
        }
    }
    $tipo = (string) ($_GET['tipo'] ?? '');
    if (in_array($tipo, ['ENTRADA', 'SAIDA', 'ESTOQUE_INICIAL', 'AJUSTE', 'DESCARTE_VENCIMENTO'], true)) {
        $f['tipo'] = $tipo;
    }
    return $f;
}

function paginaDaUrl(): int
{
    $p = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT);
    return ($p === false || $p < 1) ? 1 : min($p, 10000);
}
