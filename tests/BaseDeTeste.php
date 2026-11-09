<?php
declare(strict_types=1);

use Estoque\Relogio;
use Estoque\Repositorio;
use Estoque\ServicoAuth;
use Estoque\ServicoEstoque;
use PHPUnit\Framework\TestCase;

/**
 * Banco de teste real (MariaDB local), criado uma vez por execução.
 * As migrações são aplicadas DUAS vezes, o que também prova a idempotência.
 * Cada teste roda dentro de uma transação desfeita no fim.
 */
abstract class BaseDeTeste extends TestCase
{
    protected const AGORA = '2026-11-09 17:00:00'; // UTC -> 09/11/2026 14:00 em São Paulo
    protected const HOJE  = '2026-11-09';

    protected static ?PDO $pdo = null;
    private static bool $preparado = false;

    protected Repositorio $repo;
    protected ServicoEstoque $estoque;
    protected ServicoAuth $auth;
    protected int $categoriaId;
    protected int $funcionarioId;
    protected int $adminId;

    public static function setUpBeforeClass(): void
    {
        if (self::$preparado) {
            return;
        }
        $dsn  = getenv('TEST_DB_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4';
        $user = getenv('TEST_DB_USER') ?: 'root';
        $pass = getenv('TEST_DB_PASS') ?: '';
        $opts = [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ];

        $admin = new PDO($dsn, $user, $pass, $opts);
        $admin->exec('DROP DATABASE IF EXISTS estoque_test');
        $admin->exec('CREATE DATABASE estoque_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        self::$pdo = new PDO($dsn . ';dbname=estoque_test', $user, $pass, $opts);
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

        self::aplicarMigracoes();
        self::aplicarMigracoes();

        self::$preparado = true;
    }

    /**
     * Aplica só as migrações de ESQUEMA.
     *
     * Arquivos com `_dados_` no nome carregam o catálogo real da pousada
     * (195 produtos, códigos 000000 em diante). Se entrassem aqui, os testes
     * esbarrariam nesses códigos e passariam a depender de dado de produção.
     * O catálogo tem teste próprio, em CatalogoTest, com banco só dele.
     */
    protected static function aplicarMigracoes(): void
    {
        $arquivos = array_values(array_filter(
            glob(__DIR__ . '/../migrations/*.sql') ?: [],
            static fn(string $a): bool => !str_contains(basename($a), '_dados_')
        ));
        sort($arquivos);
        foreach ($arquivos as $arquivo) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($arquivo));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql) as $comando) {
                $comando = trim($comando);
                if ($comando === '') {
                    continue;
                }
                // query() em vez de exec(): as migrações terminam com consultas
                // de conferência (SELECT, SHOW TRIGGERS) que devolvem linhas, e
                // um resultado não consumido trava o comando seguinte.
                $st = self::$pdo->query($comando);
                if ($st !== false) {
                    $st->closeCursor();
                }
            }
        }
    }

    protected function setUp(): void
    {
        self::$pdo->beginTransaction();

        $this->repo    = new Repositorio(self::$pdo);
        $this->estoque = new ServicoEstoque($this->repo, new Relogio(static::AGORA));
        $this->auth    = new ServicoAuth($this->repo, new Relogio(static::AGORA));

        self::$pdo->exec("INSERT INTO categoria (nome) VALUES ('Teste')");
        $this->categoriaId = (int) self::$pdo->lastInsertId();

        $this->funcionarioId = $this->criarFuncionario('Maria', '1234');

        self::$pdo->exec(
            "INSERT INTO administrador (usuario, senha_hash, criado_em) VALUES ('admin', 'x', '" . static::AGORA . "')"
        );
        $this->adminId = (int) self::$pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if (self::$pdo->inTransaction()) {
            self::$pdo->rollBack();
        }
    }

    // ------------------------------------------------------------- apoio

    protected function criarFuncionario(string $nome, string $pin, bool $ativo = true): int
    {
        $st = self::$pdo->prepare(
            'INSERT INTO funcionario (nome, pin_hash, ativo, criado_em) VALUES (:n, :h, :a, :t)'
        );
        $st->execute([
            ':n' => $nome,
            ':h' => password_hash($pin, PASSWORD_DEFAULT),
            ':a' => $ativo ? 1 : 0,
            ':t' => static::AGORA,
        ]);
        return (int) self::$pdo->lastInsertId();
    }

    protected function criarProduto(
        string $codigo,
        string $nome,
        string $unidade = 'UN',
        bool $controlaValidade = true,
        ?int $validadeMaxDias = null
    ): int {
        $st = self::$pdo->prepare(
            'INSERT INTO produto (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, criado_em)
             VALUES (:c, :n, :cat, :u, :cv, :vm, :t)'
        );
        $st->execute([
            ':c'   => $codigo,
            ':n'   => $nome,
            ':cat' => $this->categoriaId,
            ':u'   => $unidade,
            ':cv'  => $controlaValidade ? 1 : 0,
            ':vm'  => $validadeMaxDias,
            ':t'   => static::AGORA,
        ]);
        return (int) self::$pdo->lastInsertId();
    }

    /** Coloca estoque num lote de validade específica, sem passar pelas travas de data. */
    protected function semear(int $produtoId, string $validade, string $quantidade): int
    {
        $loteId = $this->repo->obterOuCriarLote($produtoId, $validade, static::AGORA);
        $this->repo->inserirMovimentacao(
            $produtoId,
            $loteId,
            'ESTOQUE_INICIAL',
            \Estoque\Quantidade::paraMilesimos($quantidade),
            $this->funcionarioId,
            null,
            static::AGORA
        );
        return $loteId;
    }

    protected function chave(): string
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

    protected function saldoMil(int $produtoId): int
    {
        return $this->repo->saldoProdutoMil($produtoId);
    }

    protected function movimentacoes(int $produtoId): array
    {
        $st = self::$pdo->prepare(
            'SELECT id, lote_id, tipo, quantidade FROM movimentacao WHERE produto_id = :p ORDER BY id'
        );
        $st->execute([':p' => $produtoId]);
        return $st->fetchAll();
    }
}
