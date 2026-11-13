<?php
/** GET: baixa o histórico filtrado em Excel (.xlsx); CSV só se a hospedagem não tiver a extensão zip. */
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
$tipo = (string) ($_GET['tipo'] ?? '');
if (in_array($tipo, ['ENTRADA', 'SAIDA', 'ESTOQUE_INICIAL', 'AJUSTE', 'DESCARTE_VENCIMENTO'], true)) {
    $filtros['tipo'] = $tipo;
}
foreach (['de', 'ate'] as $campo) {
    $v = (string) ($_GET[$campo] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $filtros[$campo] = $v;
    }
}

$xlsx = null;
$csv = null;
try {
    if (Estoque\PlanilhaXlsx::disponivel()) {
        try {
            $xlsx = $ADMIN->historicoXlsx($filtros, $admin['usuario']);
        } catch (Throwable $e) {
            // Sem zip ou sem pasta temporária: entrega CSV em vez de falhar.
            error_log('[estoque] xlsx indisponível, usando CSV: ' . $e->getMessage());
        }
    }
    if ($xlsx === null) {
        $csv = $ADMIN->historicoCsv($filtros);
    }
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

$base = 'historico-estoque-' . date('Y-m-d');
header('Cache-Control: no-store');
if ($xlsx !== null) {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $base . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    echo $xlsx;
} else {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $base . '.csv"');
    header('Content-Length: ' . strlen((string) $csv));
    echo $csv;
}
