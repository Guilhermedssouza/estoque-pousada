<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * A migração de dados do catálogo (003_dados_catalogo_inicial.sql).
 *
 * Banco próprio, porque aqui entram os códigos reais da pousada (000000 em
 * diante) e eles esbarrariam nos produtos inventados dos outros testes.
 *
 * O que precisa ser verdade:
 *  - entram 195 produtos (189 da planilha + 6 do PDF de limpeza)
 *  - rodar duas vezes não duplica nada
 *  - NENHUM estoque é criado: estoque nasce da contagem física da virada
 *  - toda unidade existe na tabela de unidades, e toda categoria existe
 *  - acentuação chega inteira no banco
 */
final class CatalogoTest extends TestCase
{
    private const BANCO = 'estoque_test_catalogo';
    private const TOTAL = 195;

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        $dsn  = getenv('TEST_DB_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4';
        $user = getenv('TEST_DB_USER') ?: 'root';
        $pass = getenv('TEST_DB_PASS') ?: '';
        $opts = [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ];

        $admin = new PDO($dsn, $user, $pass, $opts);
        $admin->exec('DROP DATABASE IF EXISTS ' . self::BANCO);
        $admin->exec('CREATE DATABASE ' . self::BANCO . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        self::$pdo = new PDO($dsn . ';dbname=' . self::BANCO, $user, $pass, $opts);

        // TUDO, inclusive a migração de dados. E duas vezes, de propósito.
        self::aplicarTudo();
        self::aplicarTudo();
    }

    public static function tearDownAfterClass(): void
    {
        self::$pdo->exec('DROP DATABASE IF EXISTS ' . self::BANCO);
    }

    private static function aplicarTudo(): void
    {
        $arquivos = glob(__DIR__ . '/../migrations/*.sql') ?: [];
        sort($arquivos);
        foreach ($arquivos as $arquivo) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($arquivo));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql) as $comando) {
                $comando = trim($comando);
                if ($comando === '') {
                    continue;
                }
                $st = self::$pdo->query($comando);
                if ($st !== false) {
                    $st->closeCursor();
                }
            }
        }
    }

    public function testEntram195ProdutosESegundaRodadaNaoDuplica(): void
    {
        $this->assertSame(self::TOTAL, (int) self::$pdo->query('SELECT COUNT(*) FROM produto')->fetchColumn());
        $this->assertSame(3, (int) self::$pdo->query('SELECT COUNT(*) FROM categoria')->fetchColumn());
    }

    public function testNenhumEstoqueEhCriado(): void
    {
        $this->assertSame(0, (int) self::$pdo->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn());
        $this->assertSame(0, (int) self::$pdo->query('SELECT COUNT(*) FROM lote')->fetchColumn());
    }

    public function testProdutosPorCategoriaBatem(): void
    {
        $st = self::$pdo->query(
            'SELECT c.nome, COUNT(*) AS quantos FROM produto p
               JOIN categoria c ON c.id = p.categoria_id
              GROUP BY c.nome ORDER BY c.nome'
        );
        $real = [];
        foreach ($st->fetchAll() as $r) {
            $real[$r['nome']] = (int) $r['quantos'];
        }
        $this->assertSame(['DISPENSA' => 91, 'GELADEIRA / FREEZER' => 98, 'LIMPEZA' => 6], $real);
    }

    public function testTodoCodigoTemSeisDigitosEEhUnico(): void
    {
        $fora = self::$pdo->query("SELECT codigo FROM produto WHERE codigo NOT REGEXP '^[0-9]{6}$'")->fetchAll();
        $this->assertSame([], $fora, 'Código fora do padrão de 6 dígitos');

        $repetidos = self::$pdo->query(
            'SELECT codigo FROM produto GROUP BY codigo HAVING COUNT(*) > 1'
        )->fetchAll();
        $this->assertSame([], $repetidos);
    }

    public function testAcentuacaoChegaInteiraNoBanco(): void
    {
        // Comparação por BYTE (utf8mb4_bin). Na collation normal do banco,
        // 'Ç' é igual a 'C' e 'Ã' é igual a 'A', então um LIKE comum daria
        // o teste por bom mesmo com a acentuação destruída.
        $st = self::$pdo->prepare(
            'SELECT COUNT(*) FROM produto WHERE unidade_sigla COLLATE utf8mb4_bin = :u'
        );
        $st->execute([':u' => 'PORÇÃO']);
        $this->assertGreaterThan(0, (int) $st->fetchColumn(), 'PORÇÃO deveria chegar com os bytes certos');

        // EFBFBD é o caractere de substituição (o losango com interrogação),
        // que aparece quando a acentuação se perde na conversão.
        $quebrados = self::$pdo->query(
            "SELECT nome FROM produto WHERE HEX(nome) LIKE '%EFBFBD%' OR HEX(unidade_sigla) LIKE '%EFBFBD%'"
        )->fetchAll();
        $this->assertSame([], $quebrados, 'Texto com acentuação corrompida no banco');

        // E um nome conhecido volta exatamente como foi gravado.
        $st = self::$pdo->prepare('SELECT nome FROM produto WHERE codigo = :c');
        $st->execute([':c' => '000225']);
        $this->assertSame('Perfex - pacote c/ 5 unidades', (string) $st->fetchColumn());
    }

    public function testItensDeLimpezaDoPdfEntraramSemValidade(): void
    {
        $st = self::$pdo->query(
            "SELECT p.codigo, p.nome, p.controla_validade FROM produto p
               JOIN categoria c ON c.id = p.categoria_id
              WHERE c.nome = 'LIMPEZA' ORDER BY p.codigo"
        );
        $linhas = $st->fetchAll();
        $this->assertCount(6, $linhas);
        $this->assertSame(
            ['000112', '000223', '000225', '000234', '000240', '000249'],
            array_column($linhas, 'codigo')
        );

        // O CLAUDE.md cita sabão e detergente como exemplo de produto que não
        // pede data. Obrigar data num sabão em pedra só gera data inventada.
        foreach ($linhas as $l) {
            $this->assertSame(
                '0',
                (string) $l['controla_validade'],
                $l['nome'] . ' (limpeza) não deveria pedir data de vencimento'
            );
        }
    }

    public function testSaoDezoitoProdutosSemValidadeENenhumAlimentoPerecivel(): void
    {
        $st = self::$pdo->query(
            'SELECT p.nome FROM produto p WHERE p.controla_validade = 0 ORDER BY p.nome'
        );
        $nomes = array_column($st->fetchAll(), 'nome');
        $this->assertCount(18, $nomes, 'Mudou a lista de produtos sem validade: confira docs/conferencia-catalogo.md');

        // Nada de laticínio, carne ou peixe entrando como "não vence".
        foreach (['leite', 'queijo', 'iogurte', 'carne', 'frango', 'peixe', 'salmao', 'presunto'] as $perecivel) {
            foreach ($nomes as $nome) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $perecivel,
                    $nome,
                    'Perecível marcado como sem validade: ' . $nome
                );
            }
        }
    }

    public function testNenhumProdutoNasceComEstoqueMinimo(): void
    {
        $comMinimo = (int) self::$pdo->query('SELECT COUNT(*) FROM produto WHERE estoque_minimo IS NOT NULL')->fetchColumn();
        $this->assertSame(0, $comMinimo, 'Nenhum produto tem mínimo definido hoje: é o dono que preenche');
    }

    public function testTriggerDeAppendOnlyFoiCriadoEBloqueiaEdicao(): void
    {
        $gatilhos = self::$pdo->query("SHOW TRIGGERS LIKE 'movimentacao'")->fetchAll();
        $this->assertCount(2, $gatilhos, 'A migração 004 deveria criar os dois triggers');

        // Cria uma movimentação e tenta editar: tem que ser barrado pelo banco.
        $st = self::$pdo->prepare('SELECT id FROM produto ORDER BY id LIMIT 1');
        $st->execute();
        $produtoId = (int) $st->fetchColumn();

        self::$pdo->prepare('INSERT INTO lote (produto_id, validade, criado_em) VALUES (:p, :v, :t)')
            ->execute([':p' => $produtoId, ':v' => '2027-01-01', ':t' => '2026-11-09 17:00:00']);
        $loteId = (int) self::$pdo->lastInsertId();

        self::$pdo->prepare('INSERT INTO funcionario (nome, pin_hash, criado_em) VALUES (:n, :h, :t)')
            ->execute([':n' => 'Teste trigger', ':h' => 'x', ':t' => '2026-11-09 17:00:00']);
        $funcId = (int) self::$pdo->lastInsertId();

        self::$pdo->prepare(
            'INSERT INTO movimentacao (produto_id, lote_id, tipo, quantidade, funcionario_id, criado_em)
             VALUES (:p, :l, :t, :q, :f, :dt)'
        )->execute([':p' => $produtoId, ':l' => $loteId, ':t' => 'ENTRADA', ':q' => '1.000', ':f' => $funcId, ':dt' => '2026-11-09 17:00:00']);
        $movId = (int) self::$pdo->lastInsertId();

        foreach ([
            ['UPDATE movimentacao SET quantidade = 99 WHERE id = :i', 'UPDATE'],
            ['DELETE FROM movimentacao WHERE id = :i', 'DELETE'],
        ] as [$sql, $qual]) {
            try {
                self::$pdo->prepare($sql)->execute([':i' => $movId]);
                $this->fail($qual . ' em movimentacao deveria ser bloqueado pelo trigger.');
            } catch (PDOException $e) {
                $this->assertSame('45000', (string) $e->getCode(), $qual . ' deu outro erro: ' . $e->getMessage());
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        // A linha continua lá, intacta.
        $st = self::$pdo->prepare('SELECT quantidade FROM movimentacao WHERE id = :i');
        $st->execute([':i' => $movId]);
        $this->assertSame('1.000', (string) $st->fetchColumn());
    }
}
