<?php
// DIAGNOSTICO TEMPORARIO. Mostra por que o site da erro 500. Nao mostra senha.
// Suba na mesma pasta do index.php, abra no navegador e APAGUE em seguida.
header('Content-Type: text/plain; charset=utf-8');
ini_set('display_errors', '1');
error_reporting(E_ALL);

function linha($rotulo, $valor) { echo str_pad($rotulo, 34) . $valor . "\n"; }

echo "DIAGNOSTICO DO ESTOQUE\n======================\n";
linha('Versao do PHP', PHP_VERSION . (version_compare(PHP_VERSION, '8.3.0', '>=') ? '  (ok)' : '  (PRECISA SER 8.3 OU MAIS NOVA)'));
linha('Extensao pdo_mysql', extension_loaded('pdo_mysql') ? 'sim (ok)' : 'NAO (ative no cPanel > Selecionar versao do PHP)');
linha('Extensao mbstring', extension_loaded('mbstring') ? 'sim' : 'nao');
linha('Pasta desta pagina', __DIR__);

$base = null;
$candidatos = array(__DIR__ . '/app', __DIR__ . '/../../estoque_app', __DIR__ . '/../../../estoque_app', __DIR__ . '/..');
foreach ($candidatos as $c) {
    $achou = is_file($c . '/src/bootstrap.php');
    $real = realpath($c);
    linha('Procurando o codigo em', ($real ? $real : $c) . '  ->  ' . ($achou ? 'ENCONTRADO' : 'nao tem'));
    if ($achou && $base === null) { $base = $c; }
}
if ($base === null) {
    echo "\nPROBLEMA: a pasta estoque_app (com a subpasta src) nao esta no lugar certo.\n";
    echo "Ela deve ficar duas pastas acima desta, ao lado do public_html.\n";
    exit;
}
linha('src/Db.php', is_file($base . '/src/Db.php') ? 'existe' : 'FALTA');
linha('config.php', is_file($base . '/config.php') ? 'existe' : 'FALTA (copie config.example.php como config.php)');
if (!is_file($base . '/config.php')) { exit; }

$cfg = include $base . '/config.php';
if (!is_array($cfg) || !isset($cfg['db'])) { echo "\nPROBLEMA: config.php nao devolve a lista com a chave 'db'.\n"; exit; }
$d = $cfg['db'];
linha('Banco (nome)', isset($d['nome']) ? $d['nome'] : '(vazio)');
linha('Usuario do banco', isset($d['usuario']) ? $d['usuario'] : '(vazio)');
linha('Host', isset($d['host']) ? $d['host'] : '(vazio)');
linha('Senha preenchida?', (!empty($d['senha']) && strpos($d['senha'], 'TROQUE') === false) ? 'sim' : 'NAO (ainda esta o texto de exemplo)');

try {
    $dsn = 'mysql:host=' . $d['host'] . ';port=' . (isset($d['porta']) ? (int) $d['porta'] : 3306) . ';dbname=' . $d['nome'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $d['usuario'], $d['senha'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
    echo "\nConexao com o banco: OK\n";
    linha('Versao do banco', $pdo->query('SELECT VERSION()')->fetchColumn());
    foreach (array('produto', 'categoria', 'funcionario', 'administrador', 'movimentacao', 'lote') as $t) {
        try {
            $n = $pdo->query('SELECT COUNT(*) FROM `' . $t . '`')->fetchColumn();
            linha('Tabela ' . $t, $n . ' linhas');
        } catch (Exception $e) {
            linha('Tabela ' . $t, 'NAO EXISTE (o SQL nao foi importado neste banco?)');
        }
    }
} catch (Exception $e) {
    echo "\nPROBLEMA NA CONEXAO COM O BANCO:\n" . $e->getMessage() . "\n";
}
linha('Pasta de sessoes do PHP', session_save_path() === '' ? '(padrao)' : session_save_path());
linha('Validade padrao da sessao (s)', ini_get('session.gc_maxlifetime'));
$ps = $base . '/sessoes';
linha('Pasta de sessoes do app', is_dir($ps) ? ($ps . (is_writable($ps) ? '  (ok, gravavel)' : '  (SEM PERMISSAO DE ESCRITA)')) : 'sera criada no primeiro login');
linha('Pasta app gravavel?', is_writable($base) ? 'sim (ok)' : 'NAO (o app nao consegue criar a pasta de sessoes)');
echo "\nAgora APAGUE este arquivo (diagnostico.php).\n";
