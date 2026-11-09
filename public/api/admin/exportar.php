<?php
/** GET: baixa o histórico filtrado em CSV, para abrir no Excel. */
declare(strict_types=1);

require __DIR__ . '/../../_carregar.php';

use Estoque\Http;

Http::exigirMetodo('GET');

/** @var Estoque\ServicoAdmin $ADMIN */
/** @var Estoque\RepositorioAdmin $REPO_ADMIN */
/** @var Estoque\Relogio $RELOGIO */

$admin = Http::exigirAdmin();

$filtros = [];
foreach (['produto_id', 'categoria_id', 'funcionario_id'] as $campo) {
    if (($_GET[$campo] ?? '') !== '') {
        $v = filter_var($_GET[$campo], FILTER_VALIDATE_INT);
        if ($v !== false) {
            $filtros[$campo] = $v;
        }
    }
}
foreach (['de', 'ate'] as $campo) {
    $v = (string) ($_GET[$campo] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $filtros[$campo] = $v;
    }
}

try {
    $csv = $ADMIN->historicoCsv($filtros);
    $REPO_ADMIN->registrarAcaoAdmin(
        $admin['id'],
        'historico.exportar',
        null,
        null,
        json_encode($filtros, JSON_UNESCAPED_UNICODE) ?: null,
        Http::ip(),
        $RELOGIO->agoraUtc()
    );
} catch (Throwable $e) {
    error_log('[estoque] exportar: ' . $e->getMessage());
    Http::json(['ok' => false, 'codigo' => 'interno', 'erro' => 'Não consegui gerar o arquivo.'], 500);
}

$nome = 'historico-estoque-' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nome . '"');
header('Content-Length: ' . strlen($csv));
header('Cache-Control: no-store');
echo $csv;
