<?php
declare(strict_types=1);

use Estoque\ErroDeValidacao;
use Estoque\PrecisaConfirmar;

/** Travas da data de vencimento na entrada. Hoje nos testes é 09/11/2026. */
final class ValidadeEntradaTest extends BaseDeTeste
{
    public function testNaoAceitaDataJaVencida(): void
    {
        $p = $this->criarProduto('000101', 'Iogurte', 'UN');

        try {
            $this->estoque->registrarEntrada($p, '6', '2026-11-08', $this->funcionarioId, null, $this->chave());
            $this->fail('Entrada com data de ontem deveria ser recusada.');
        } catch (ErroDeValidacao $e) {
            $this->assertSame('validade_passada', $e->codigo());
        }

        $this->assertSame(0, $this->saldoMil($p));
    }

    public function testAceitaDataDeHoje(): void
    {
        $p = $this->criarProduto('000102', 'Pão de forma', 'UN');
        $r = $this->estoque->registrarEntrada($p, '2', self::HOJE, $this->funcionarioId, null, $this->chave());
        $this->assertSame('2 UN', $r['saldo_depois']);
    }

    public function testProdutoComValidadeExigeData(): void
    {
        $p = $this->criarProduto('000103', 'Queijo minas', 'KG');

        try {
            $this->estoque->registrarEntrada($p, '1', null, $this->funcionarioId, null, $this->chave());
            $this->fail('Produto com validade precisa de data.');
        } catch (ErroDeValidacao $e) {
            $this->assertSame('validade_obrigatoria', $e->codigo());
        }
    }

    public function testDataMalFormadaEhRecusada(): void
    {
        $p = $this->criarProduto('000104', 'Creme de leite', 'UN');

        foreach (['31/12/2027', '2027-13-01', '2027-02-30', 'amanhã'] as $ruim) {
            try {
                $this->estoque->registrarEntrada($p, '1', $ruim, $this->funcionarioId, null, $this->chave());
                $this->fail("Data '{$ruim}' deveria ser recusada.");
            } catch (ErroDeValidacao $e) {
                $this->assertSame('validade_invalida', $e->codigo());
            }
        }
    }

    public function testDataLongeDemaisPedeConfirmacaoEDepoisGrava(): void
    {
        // Laticínio: no máximo 1 ano. 2029 é claramente erro de digitação.
        $p = $this->criarProduto('000105', 'Leite integral', 'UN', validadeMaxDias: 365);

        try {
            $this->estoque->registrarEntrada($p, '12', '2029-11-09', $this->funcionarioId, null, $this->chave());
            $this->fail('Data muito longe deveria pedir confirmação.');
        } catch (PrecisaConfirmar $e) {
            $this->assertSame('confirmar_validade', $e->codigo());
            $this->assertSame('09/11/2029', $e->extra()['validade_br'], 'A tela mostra a data em dd/mm/aaaa');
            $this->assertStringContainsString('Leite integral', $e->getMessage());
        }

        $this->assertSame(0, $this->saldoMil($p), 'Nada grava antes de confirmar');

        // O funcionário leu a data grande na tela e confirmou.
        $r = $this->estoque->registrarEntrada($p, '12', '2029-11-09', $this->funcionarioId, null, $this->chave(), confirmado: true);
        $this->assertSame('12 UN', $r['saldo_depois']);
    }

    public function testDentroDoPrazoMaximoNaoPedeConfirmacao(): void
    {
        $p = $this->criarProduto('000106', 'Iogurte natural', 'UN', validadeMaxDias: 365);
        $r = $this->estoque->registrarEntrada($p, '6', '2027-06-01', $this->funcionarioId, null, $this->chave());
        $this->assertSame('6 UN', $r['saldo_depois']);
    }

    public function testProdutoSemValidadeIgnoraDataEnviada(): void
    {
        $p = $this->criarProduto('000107', 'Detergente', 'UN', controlaValidade: false);
        $r = $this->estoque->registrarEntrada($p, '5', '2020-01-01', $this->funcionarioId, null, $this->chave());
        $this->assertSame('9999-12-31', $r['lotes'][0]['validade']);
        $this->assertSame('5 UN', $r['saldo_depois']);
    }
}
