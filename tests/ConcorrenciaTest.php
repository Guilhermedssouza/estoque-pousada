<?php
declare(strict_types=1);

use Estoque\ErroDeNegocio;
use Estoque\Relogio;
use Estoque\Repositorio;
use Estoque\ServicoEstoque;
use PHPUnit\Framework\TestCase;

/**
 * Dois celulares dando saída do MESMO produto ao mesmo tempo.
 *
 * Sem o `SELECT ... FOR UPDATE` em bloquearLotes(), os dois leem o mesmo
 * saldo, os dois passam na checagem e o estoque fica negativo. Esse é o
 * tipo de erro que não aparece em teste de uma conexão só e só dá as caras
 * na pousada, com cinco pessoas usando o sistema na hora do almoço.
 *
 * Este teste usa um banco próprio porque precisa de dados COMMITADOS: as
 * outras classes rodam dentro de uma transação que é desfeita no fim.
 */
final class ConcorrenciaTest extends TestCase
{
    private const BANCO = 'estoque_test_conc';
    private const AGORA = '2026-11-09 17:00:00';

    private static string $dsnBase;
    private static string $usuario;
    private static string $senha;

    private PDO $conA;
    private PDO $conB;
    private int $produtoId;
    private int $funcionarioId;
    private static int $sequencia = 0;

    public static function setUpBeforeClass(): void
    {
        self::$dsnBase = getenv('TEST_DB_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4';
        self::$usuario = getenv('TEST_DB_USER') ?: 'root';
        self::$senha   = getenv('TEST_DB_PASS') ?: '';

        $admin = self::abrir(null);
        $admin->exec('DROP DATABASE IF EXISTS ' . self::BANCO);
        $admin->exec('CREATE DATABASE ' . self::BANCO . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = self::abrir(self::BANCO);
        foreach (glob(__DIR__ . '/../migrations/*.sql') ?: [] as $arquivo) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($arquivo));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql) as $comando) {
                if (trim($comando) !== '') {
                    $st = $pdo->query(trim($comando));
                    if ($st !== false) {
                        $st->closeCursor();
                    }
                }
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::abrir(null)->exec('DROP DATABASE IF EXISTS ' . self::BANCO);
    }

    private static function abrir(?string $banco): PDO
    {
        $dsn = self::$dsnBase . ($banco === null ? '' : ';dbname=' . $banco);
        $pdo = new PDO($dsn, self::$usuario, self::$senha, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);
        return $pdo;
    }

    protected function setUp(): void
    {
        $this->conA = self::abrir(self::BANCO);
        $this->conB = self::abrir(self::BANCO);
        // B desiste de esperar em 2 segundos, para o teste não ficar pendurado.
        $this->conB->exec('SET SESSION innodb_lock_wait_timeout = 2');

        // Dados COMMITADOS, visíveis às duas conexões.
        //
        // Não dá para limpar com DELETE: a migração 004 põe um trigger que
        // bloqueia DELETE em `movimentacao`, e é exatamente isso que queremos.
        // Então cada teste cria produto e funcionário próprios, com código
        // novo, e mede o saldo só desse produto.
        $semeador = self::abrir(self::BANCO);
        $seq = ++self::$sequencia;

        $semeador->exec("INSERT IGNORE INTO categoria (nome) VALUES ('Teste')");
        $categoriaId = (int) $semeador->query("SELECT id FROM categoria WHERE nome = 'Teste'")->fetchColumn();

        $st = $semeador->prepare('INSERT INTO funcionario (nome, pin_hash, criado_em) VALUES (:n, :h, :t)');
        $st->execute([':n' => 'Maria ' . $seq, ':h' => 'x', ':t' => self::AGORA]);
        $this->funcionarioId = (int) $semeador->lastInsertId();

        $st = $semeador->prepare(
            'INSERT INTO produto (codigo, nome, categoria_id, unidade_sigla, criado_em) VALUES (:c, :n, :cat, :u, :t)'
        );
        $st->execute([
            ':c' => sprintf('99%04d', $seq),
            ':n' => 'Queijo ' . $seq,
            ':cat' => $categoriaId,
            ':u' => 'UN',
            ':t' => self::AGORA,
        ]);
        $this->produtoId = (int) $semeador->lastInsertId();

        $repo = new Repositorio($semeador);
        $lote = $repo->obterOuCriarLote($this->produtoId, '2026-12-31', self::AGORA);
        $repo->inserirMovimentacao($this->produtoId, $lote, 'ESTOQUE_INICIAL', 10000, $this->funcionarioId, null, self::AGORA);
    }

    protected function tearDown(): void
    {
        // Se um assert falhar no meio, a transação de A fica aberta segurando
        // as travas, e o teste seguinte (e o DROP DATABASE) ficam pendurados.
        foreach ([$this->conA, $this->conB] as $con) {
            if ($con->inTransaction()) {
                $con->rollBack();
            }
        }
    }

    private function servico(PDO $pdo): ServicoEstoque
    {
        return new ServicoEstoque(new Repositorio($pdo), new Relogio(self::AGORA));
    }

    public function testDuasSaidasSimultaneasNaoDeixamOEstoqueNegativo(): void
    {
        $produtoId = $this->produtoId;
        $saldo = static function (PDO $p) use ($produtoId): float {
            $st = $p->prepare('SELECT COALESCE(SUM(quantidade),0) FROM movimentacao WHERE produto_id = :p');
            $st->execute([':p' => $produtoId]);
            return (float) $st->fetchColumn();
        };

        $this->assertSame(10.0, $saldo($this->conA), 'Começa com 10');

        // Celular A: tira 8 e ainda não confirmou (transação aberta).
        $this->conA->beginTransaction();
        $this->servico($this->conA)->registrarSaida($this->produtoId, '8', $this->funcionarioId, null, $this->chave());

        // Celular B tenta tirar 5 no mesmo instante. Tem que esbarrar na trava.
        $bPassou = false;
        try {
            $this->servico($this->conB)->registrarSaida($this->produtoId, '5', $this->funcionarioId, null, $this->chave());
            $bPassou = true;
        } catch (PDOException $e) {
            // 1205 = espera da trava estourou, 1213 = deadlock. Os dois provam
            // que B ficou esperando A, que é exatamente o que queremos.
            $this->assertContains((int) ($e->errorInfo[1] ?? 0), [1205, 1213], 'Erro inesperado: ' . $e->getMessage());
        } catch (ErroDeNegocio) {
            // Também aceitável: B esperou, viu o saldo novo e recusou.
        }

        $this->assertFalse($bPassou, 'B não pode gravar enquanto A segura a trava dos lotes do produto');

        $this->conA->commit();

        $this->assertSame(2.0, $saldo($this->conA), 'Depois de A, sobram 2');
        $this->assertGreaterThanOrEqual(0.0, $saldo($this->conA), 'O estoque nunca pode ficar negativo');
    }

    public function testDepoisDoCommitDeASegundaSaidaEnxergaOSaldoNovo(): void
    {
        $this->conA->beginTransaction();
        $this->servico($this->conA)->registrarSaida($this->produtoId, '8', $this->funcionarioId, null, $this->chave());
        $this->conA->commit();

        try {
            $this->servico($this->conB)->registrarSaida($this->produtoId, '5', $this->funcionarioId, null, $this->chave());
            $this->fail('Só restam 2: a saída de 5 tem que ser recusada.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('saldo_insuficiente', $e->codigo());
            $this->assertStringContainsString('2 UN', $e->getMessage());
        }

        $st = $this->conB->prepare('SELECT COALESCE(SUM(quantidade),0) FROM movimentacao WHERE produto_id = :p');
        $st->execute([':p' => $this->produtoId]);
        $this->assertSame(2.0, (float) $st->fetchColumn());
    }

    private function chave(): string
    {
        return sprintf(
            '%08x-%04x-4%03x-%04x-%012x',
            random_int(0, 0xffffffff),
            random_int(0, 0xffff),
            random_int(0, 0xfff),
            random_int(0x8000, 0xbfff),
            random_int(0, 0xffffffffffff)
        );
    }
}
