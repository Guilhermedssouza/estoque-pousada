<?php
/**
 * Popula o banco de desenvolvimento para dar o que olhar nas telas.
 *
 * Usa os SERVIÇOS de verdade, não INSERT solto: se a regra de negócio
 * quebrar, isto quebra junto. Trabalha sobre o catálogo REAL (195 produtos
 * da migração 003), não sobre produtos inventados.
 *
 * NUNCA rode isto no servidor de produção: ele cria funcionários com PIN
 * conhecido. É ferramenta de desenvolvimento.
 *
 * Uso: php tools/semear_dev.php
 */
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Estoque\Db;
use Estoque\Quantidade;
use Estoque\Relogio;
use Estoque\Repositorio;
use Estoque\RepositorioAdmin;
use Estoque\ServicoAuth;
use Estoque\ServicoEstoque;

$cfg = require __DIR__ . '/../config.php';

if (($cfg['db']['nome'] ?? '') !== 'estoque_dev') {
    exit("Recusado: este script só roda no banco estoque_dev.\n");
}

$pdo = Db::conectar($cfg['db']);
$repo = new Repositorio($pdo);
$repoAdmin = new RepositorioAdmin($pdo);
$relogio = new Relogio();
$estoque = new ServicoEstoque($repo, $relogio);

$agora = $relogio->agoraUtc();
$hoje = $relogio->hoje();

$dia = static function (int $n) use ($hoje): string {
    return (new DateTimeImmutable($hoje))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
};

// ------------------------------------------------------------ pessoas

$funcionarios = [];
foreach ([['Maria', '1234'], ['Joao', '4321'], ['Ana', '1111'], ['Carlos', '2222'], ['Rita', '3333']] as [$nome, $pin]) {
    $st = $pdo->prepare('SELECT id FROM funcionario WHERE nome = :n');
    $st->execute([':n' => $nome]);
    $id = $st->fetchColumn();
    if ($id === false) {
        $id = $repoAdmin->criarFuncionario($nome, ServicoAuth::hashDePin($pin), $agora);
    }
    $funcionarios[$nome] = (int) $id;
}

if ($repoAdmin->totalAdministradores() === 0) {
    $repoAdmin->criarAdministrador('guilherme', ServicoAuth::hashDeSenha('pousada12345'), $agora);
}

// ------------------------------------------------------------- estoque

/** Acha o produto pelo código do catálogo real. */
$porCodigo = static function (string $codigo) use ($pdo): int {
    $st = $pdo->prepare('SELECT id FROM produto WHERE codigo = :c');
    $st->execute([':c' => $codigo]);
    $id = $st->fetchColumn();
    if ($id === false) {
        exit("Produto {$codigo} não existe. Rode a migração 003 primeiro.\n");
    }
    return (int) $id;
};

// código, dias até vencer (null = produto sem validade), quantidade
$entradas = [
    ['000310', -2,  '6'],     // Iogurte: lote VENCIDO, para o alerta aparecer
    ['000310', 12,  '21'],    // Iogurte: lote bom
    ['000004', 400, '10'],    // Arroz
    ['000010', 200, '2'],     // Cafe: pouco, para testar saldo insuficiente
    ['000107', 30,  '36'],    // Ovos
    ['000086', 60,  '5'],     // Bacalhau desfiado (KG)
    ['000162', 3,   '1'],     // Queijo mussarela 1/2: vence em 3 dias
    ['000033', 90,  '7'],     // Leite
    ['000073', 9,   '1'],     // Presunto: vence em 9 dias
    ['000022', 300, '4'],     // Farinha de trigo
    ['000240', null, '12'],   // Sabao em pedra: sem validade
    ['000112', null, '9'],    // Detergente: sem validade
    ['000001', 500, '2'],     // Acucar
    ['000020', 120, '34'],    // Creme de leite
];

$chave = static function (): string {
    return sprintf(
        '%08x-%04x-4%03x-%04x-%012x',
        random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff),
        random_int(0x8000, 0xbfff), random_int(0, 0xffffffffffff)
    );
};

$criados = 0;
foreach ($entradas as [$codigo, $dias, $quantidade]) {
    $produtoId = $porCodigo($codigo);
    $validade = $dias === null ? null : $dia($dias);

    // Lote já vencido não passa pela trava de data da entrada (e é certo que
    // não passe). Para semear o cenário, grava direto no repositório.
    if ($dias !== null && $dias < 0) {
        $loteId = $repo->obterOuCriarLote($produtoId, $validade, $agora);
        $repo->inserirMovimentacao(
            $produtoId, $loteId, 'ESTOQUE_INICIAL',
            Quantidade::paraMilesimos($quantidade),
            $funcionarios['Maria'], null, $agora, 'Semeado para desenvolvimento'
        );
    } else {
        $estoque->registrarEntrada(
            $produtoId, $quantidade, $validade, $funcionarios['Maria'],
            null, $chave(), true, 'ESTOQUE_INICIAL'
        );
    }
    $criados++;
}

// Um produto abaixo do mínimo, para o alerta do painel ter o que mostrar.
$pdo->prepare("UPDATE produto SET estoque_minimo = '5.000' WHERE codigo = '000010'")->execute();
$pdo->prepare("UPDATE produto SET estoque_minimo = '2.000' WHERE codigo = '000004'")->execute();

// Umas saídas, para o histórico não nascer vazio.
$estoque->registrarSaida($porCodigo('000107'), '6', $funcionarios['Joao'], null, $chave());
$estoque->registrarSaida($porCodigo('000004'), '1,5', $funcionarios['Ana'], null, $chave());
$estoque->registrarSaida($porCodigo('000020'), '4', $funcionarios['Rita'], null, $chave());

printf(
    "funcionarios: %d | admin: guilherme/pousada12345 | lotes semeados: %d | movimentacoes: %d\n",
    count($funcionarios),
    $criados,
    (int) $pdo->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()
);
