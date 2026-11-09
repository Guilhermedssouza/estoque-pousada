<?php
declare(strict_types=1);

/**
 * Prova o PEPS no nível do ESQUEMA, com SQL puro, sem passar pelo serviço.
 *
 * As duas consultas abaixo são as canônicas do projeto: a mesma lógica que
 * o Repositorio usa. Se alguém mexer no esquema e quebrar o PEPS, falha aqui
 * antes de falhar na tela.
 *
 * "Hoje" é sempre parâmetro (data em America/Sao_Paulo calculada no PHP),
 * nunca CURDATE() do MySQL, porque o fuso do servidor é desconhecido.
 */
final class EsquemaPepsTest extends BaseDeTeste
{
    private const SQL_SALDO_POR_LOTE = <<<'SQL'
        SELECT l.id AS lote_id, SUM(m.quantidade) AS saldo
        FROM lote l
        JOIN movimentacao m ON m.lote_id = l.id
        WHERE l.produto_id = :produto
        GROUP BY l.id
        ORDER BY l.validade, l.id
        SQL;

    private const SQL_PROXIMO_LOTE_PEPS = <<<'SQL'
        SELECT l.id AS lote_id, SUM(m.quantidade) AS saldo
        FROM lote l
        JOIN movimentacao m ON m.lote_id = l.id
        WHERE l.produto_id = :produto
          AND l.validade >= :hoje
        GROUP BY l.id, l.validade
        HAVING SUM(m.quantidade) > 0
        ORDER BY l.validade ASC, l.id ASC
        LIMIT 1
        SQL;

    public function testPepsESaldoPorLoteComCincoMovimentacoesEDoisLotes(): void
    {
        $produto = $this->criarProduto('000001', 'Queijo mussarela', 'KG');
        $l1 = $this->repo->obterOuCriarLote($produto, '2026-11-12', self::AGORA); // vence primeiro
        $l2 = $this->repo->obterOuCriarLote($produto, '2026-11-19', self::AGORA); // vence depois

        // 1) Estoque inicial entra no lote que vence DEPOIS
        $this->mov($produto, $l2, 'ESTOQUE_INICIAL', '10.000');
        $this->assertSaldos([$l2 => 10.0], $produto);
        $this->assertSame($l2, $this->proximoLote($produto, self::HOJE));

        // 2) Entrada no lote que vence ANTES
        $this->mov($produto, $l1, 'ENTRADA', '5.000');
        $this->assertSaldos([$l1 => 5.0, $l2 => 10.0], $produto);
        $this->assertSame($l1, $this->proximoLote($produto, self::HOJE), 'PEPS deve ignorar a ordem de inserção e olhar a validade');

        // Lote vencido não é candidato a saída normal, mesmo com saldo
        $this->assertSame($l2, $this->proximoLote($produto, '2026-11-13'), 'L1 vencido (hoje > validade) não pode ser consumido');

        // 3) Saída parcial de L1
        $this->mov($produto, $l1, 'SAIDA', '-2.000');
        $this->assertSaldos([$l1 => 3.0, $l2 => 10.0], $produto);
        $this->assertSame($l1, $this->proximoLote($produto, self::HOJE));

        // 4) Saída que zera L1
        $this->mov($produto, $l1, 'SAIDA', '-3.000');
        $this->assertSaldos([$l1 => 0.0, $l2 => 10.0], $produto);
        $this->assertSame($l2, $this->proximoLote($produto, self::HOJE), 'L1 zerado: o próximo é L2');

        // 5) Saída decimal de L2
        $this->mov($produto, $l2, 'SAIDA', '-2.500');
        $this->assertSaldos([$l1 => 0.0, $l2 => 7.5], $produto);
        $this->assertSame($l2, $this->proximoLote($produto, self::HOJE));

        $st = self::$pdo->prepare('SELECT SUM(quantidade) FROM movimentacao WHERE produto_id = :p');
        $st->execute([':p' => $produto]);
        $this->assertEqualsWithDelta(7.5, (float) $st->fetchColumn(), 0.0005);
    }

    public function testFkCompostaImpedeLoteDeOutroProduto(): void
    {
        $a = $this->criarProduto('000002', 'Arroz', 'KG');
        $b = $this->criarProduto('000003', 'Feijão', 'KG');
        $loteDeA = $this->repo->obterOuCriarLote($a, '2026-12-01', self::AGORA);

        try {
            $this->mov($b, $loteDeA, 'ENTRADA', '1.000');
            $this->fail('Deveria recusar: o lote pertence ao produto A, não ao B.');
        } catch (PDOException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
    }

    public function testChaveDeIdempotenciaImpedeMovimentacaoDuplicada(): void
    {
        $p = $this->criarProduto('000004', 'Leite integral', 'UN');
        $l = $this->repo->obterOuCriarLote($p, '2026-12-01', self::AGORA);
        $chave = '3f2b8c1e-9a4d-4c6e-8f10-1a2b3c4d5e6f';

        $this->mov($p, $l, 'ENTRADA', '12.000', $chave);
        try {
            $this->mov($p, $l, 'ENTRADA', '12.000', $chave);
            $this->fail('Segunda gravação com a mesma chave deveria falhar.');
        } catch (PDOException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
        $this->assertCount(1, $this->movimentacoes($p));
    }

    public function testMigracaoReaplicadaNaoDuplicaSeeds(): void
    {
        $this->assertSame(5, (int) self::$pdo->query('SELECT COUNT(*) FROM tipo_movimentacao')->fetchColumn());
        $this->assertSame(11, (int) self::$pdo->query('SELECT COUNT(*) FROM unidade')->fetchColumn());
        $this->assertSame('7', (string) self::$pdo->query("SELECT valor FROM config WHERE chave = 'alerta_vencimento_dias'")->fetchColumn());
        $this->assertSame('5', (string) self::$pdo->query("SELECT valor FROM config WHERE chave = 'pin_max_tentativas'")->fetchColumn());
    }

    public function testSomenteKgAceitaDecimalNoCatalogoDeUnidades(): void
    {
        $st = self::$pdo->query('SELECT sigla FROM unidade WHERE permite_decimal = 1 ORDER BY sigla');
        $this->assertSame(['KG'], array_column($st->fetchAll(), 'sigla'));
    }

    // ---------------------------------------------------------------

    private function mov(int $produto, int $lote, string $tipo, string $quantidade, ?string $chave = null): void
    {
        $st = self::$pdo->prepare(
            'INSERT INTO movimentacao (produto_id, lote_id, tipo, quantidade, funcionario_id, criado_em, chave_idempotencia)
             VALUES (:p, :l, :t, :q, :f, :agora, :k)'
        );
        $st->execute([
            ':p' => $produto, ':l' => $lote, ':t' => $tipo, ':q' => $quantidade,
            ':f' => $this->funcionarioId, ':agora' => self::AGORA, ':k' => $chave,
        ]);
    }

    /** @param array<int,float> $esperado lote_id => saldo */
    private function assertSaldos(array $esperado, int $produto): void
    {
        $st = self::$pdo->prepare(self::SQL_SALDO_POR_LOTE);
        $st->execute([':produto' => $produto]);
        $real = [];
        foreach ($st->fetchAll() as $linha) {
            $real[(int) $linha['lote_id']] = (float) $linha['saldo'];
        }
        $this->assertSame(array_keys($esperado), array_keys($real), 'Conjunto de lotes diferente do esperado');
        foreach ($esperado as $lote => $saldo) {
            $this->assertEqualsWithDelta($saldo, $real[$lote], 0.0005, "Saldo do lote {$lote}");
        }
    }

    private function proximoLote(int $produto, string $hoje): ?int
    {
        $st = self::$pdo->prepare(self::SQL_PROXIMO_LOTE_PEPS);
        $st->execute([':produto' => $produto, ':hoje' => $hoje]);
        $linha = $st->fetch();
        return $linha === false ? null : (int) $linha['lote_id'];
    }
}
