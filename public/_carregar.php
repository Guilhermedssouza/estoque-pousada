<?php
/**
 * Carrega config + classes, achando a pasta privada sozinho.
 *
 * Na HostGator o código fica assim (ver DEPLOY.md):
 *   ~/estoque_app/config.php      <- credenciais, FORA do público
 *   ~/estoque_app/src/            <- classes, FORA do público
 *   ~/public_html/estoque/        <- só o que o navegador pode ver
 *
 * No repositório, config.php e src/ ficam na raiz. Os dois casos funcionam.
 */
declare(strict_types=1);

// Erro de PHP vai para o log do servidor, NUNCA para a tela.
// Mensagem de erro bruta entrega caminho de arquivo, nome de tabela e, em
// erro de PDO, até trecho de consulta. A hospedagem costuma já vir assim,
// mas "costuma" não serve para decidir isto.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

$bases = [
    __DIR__ . '/../../estoque_app', // servidor
    __DIR__ . '/..',                // repositório / desenvolvimento
];

$base = null;
foreach ($bases as $candidato) {
    if (is_file($candidato . '/src/bootstrap.php')) {
        $base = $candidato;
        break;
    }
}

if ($base === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'erro' => 'Instalação incompleta: pasta do aplicativo não encontrada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_file($base . '/config.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'erro' => 'Instalação incompleta: copie config.example.php para config.php e preencha.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once $base . '/src/bootstrap.php';

/** @var array $CFG */
$CFG = require $base . '/config.php';

$PDO_APP    = \Estoque\Db::conectar($CFG['db']);
$REPO       = new \Estoque\Repositorio($PDO_APP);
$REPO_ADMIN = new \Estoque\RepositorioAdmin($PDO_APP);
$RELOGIO    = new \Estoque\Relogio();
$ESTOQUE    = new \Estoque\ServicoEstoque($REPO, $RELOGIO);
$AUTH       = new \Estoque\ServicoAuth($REPO, $RELOGIO);
$ADMIN      = new \Estoque\ServicoAdmin($REPO_ADMIN, $REPO, $RELOGIO);

\Estoque\Http::exigirHttps($CFG);
\Estoque\Http::cabecalhosDeSeguranca();
\Estoque\Http::iniciarSessao($CFG);
