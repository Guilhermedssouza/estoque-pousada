<?php
declare(strict_types=1);

use Estoque\ErroDeNegocio;
use Estoque\ErroDeValidacao;
use Estoque\JaRegistrado;
use Estoque\Quantidade;
use Estoque\ServicoEstoque;

/**
 * PEPS, saldo e lote vencido pelo serviço (não só pelo SQL).
 * Hoje nos testes é 09/11/2026.
 */
final class EstoquePepsTest extends BaseDeTeste
{
    public function testSaidaConsomeOLoteQueVencePrimeiroMesmoCriadoDepois(): void
    {
        $p = $this->criarProduto('000001', 'Queijo mussarela', 'KG');
        $loteLonge = $this->semear($p, '2026-11-30', '10');  // criado primeiro, vence depois
        $lotePerto = $this->semear($p, '2026-11-12', '5');   // criado depois, vence antes

        $r = $this->estoque->registrarSaida($p, '2', $this->funcionarioId, null, $this->chave());

        $this->assertCount(1, $r['lotes']);
        $this->assertSame($lotePerto, $r['lotes'][0]['lote_id'], 'PEPS olha a validade, não a ordem de entrada');
        $this->assertSame('2026-11-12', $r['lotes'][0]['validade']);
        $this->assertSame('13 KG', $r['saldo_depois']);
        $this->assertNotSame($loteLonge, $r['lotes'][0]['lote_id']);
    }

    public function testSaidaMaiorQueUmLoteSeDivideEntreLotesNaOrdemDeVencimento(): void
    {
        $p  = $this->criarProduto('000002', 'Iogurte', 'UN');
        $l1 = $this->semear($p, '2026-11-12', '5');
        $l2 = $this->semear($p, '2026-11-19', '10');
        $l3 = $this->semear($p, '2026-12-01', '10');

        $r = $this->estoque->registrarSaida($p, '12', $this->funcionarioId, null, $this->chave());

        $this->assertCount(2, $r['lotes'], 'Deve esvaziar o primeiro lote e tirar o resto do segundo');
        $this->assertSame([$l1, $l2], array_column($r['lotes'], 'lote_id'));
        $this->assertSame(['5', '7'], array_column($r['lotes'], 'quantidade'));
        $this->assertSame('13 UN', $r['saldo_depois']);

        // Três movimentações de semeadura + duas de saída.
        $this->assertCount(5, $this->movimentacoes($p));

        // O terceiro lote ficou intacto.
        $situacao = $this->estoque->situacao($p);
        $porLote = array_column($situacao['lotes'], 'saldo', 'lote_id');
        $this->assertSame('3', $porLote[$l2]);
        $this->assertSame('10', $porLote[$l3]);
        $this->assertArrayNotHasKey($l1, $porLote, 'Lote zerado some da lista de disponíveis');
    }

    public function testSaidaAcimaDoSaldoEhBloqueadaENadaEhGravado(): void
    {
        $p = $this->criarProduto('000003', 'Manteiga', 'UN');
        $this->semear($p, '2026-11-20', '3');
        $antes = $this->movimentacoes($p);

        try {
            $this->estoque->registrarSaida($p, '4', $this->funcionarioId, null, $this->chave());
            $this->fail('Saída acima do saldo deveria ser recusada.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('saldo_insuficiente', $e->codigo());
            $this->assertStringContainsString('3 UN', $e->getMessage());
        }

        $this->assertEquals($antes, $this->movimentacoes($p), 'Nenhuma linha pode sobrar de uma saída recusada');
        $this->assertSame(3000, $this->saldoMil($p));
    }

    public function testLoteVencidoNaoSaiEmSaidaNormal(): void
    {
        $p = $this->criarProduto('000004', 'Presunto', 'UN');
        $this->semear($p, '2026-11-08', '10'); // venceu ontem
        $this->semear($p, '2026-11-25', '2');

        try {
            $this->estoque->registrarSaida($p, '5', $this->funcionarioId, null, $this->chave());
            $this->fail('Lote vencido não pode ser consumido em saída normal.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('saldo_insuficiente', $e->codigo());
            $this->assertStringContainsString('Descarte por vencimento', $e->getMessage());
        }

        $situacao = $this->estoque->situacao($p);
        $this->assertSame('2 UN', $situacao['disponivel']);
        $this->assertSame('10 UN', $situacao['vencido_em_estoque']);
    }

    public function testLoteValeAteOFimDoDiaDaValidade(): void
    {
        $p = $this->criarProduto('000005', 'Leite', 'UN');
        $this->semear($p, self::HOJE, '4'); // vence hoje

        $r = $this->estoque->registrarSaida($p, '4', $this->funcionarioId, null, $this->chave());

        $this->assertSame('4 UN', $r['quantidade']);
        $this->assertSame('0 UN', $r['saldo_depois']);
    }

    public function testDescartePorVencimentoConsomeSomenteLoteVencido(): void
    {
        $p = $this->criarProduto('000006', 'Ricota', 'UN');
        $vencido = $this->semear($p, '2026-11-01', '6');
        $valido  = $this->semear($p, '2026-12-10', '5');

        $r = $this->estoque->registrarDescarte($p, '6', $this->funcionarioId, null, $this->chave(), 'bolor');

        $this->assertSame([$vencido], array_column($r['lotes'], 'lote_id'));
        $this->assertSame('5 UN', $r['saldo_depois']);

        $situacao = $this->estoque->situacao($p);
        $this->assertSame('0 UN', $situacao['vencido_em_estoque']);
        $this->assertSame($valido, $situacao['lotes'][0]['lote_id']);
    }

    public function testDescarteNaoPodePassarDoQueEstaVencido(): void
    {
        $p = $this->criarProduto('000007', 'Salame', 'UN');
        $this->semear($p, '2026-11-01', '2');
        $this->semear($p, '2026-12-10', '9');

        $this->expectException(ErroDeNegocio::class);
        $this->expectExceptionMessage('vencido');
        $this->estoque->registrarDescarte($p, '5', $this->funcionarioId, null, $this->chave());
    }

    public function testUnidadeSemDecimalRecusaFracaoEKgAceita(): void
    {
        $un = $this->criarProduto('000008', 'Ovos', 'UN');
        $kg = $this->criarProduto('000009', 'Carne moída', 'KG');
        $this->semear($un, '2026-12-01', '30');
        $this->semear($kg, '2026-12-01', '3');

        try {
            $this->estoque->registrarSaida($un, '2,5', $this->funcionarioId, null, $this->chave());
            $this->fail('UN não pode aceitar 2,5.');
        } catch (ErroDeValidacao $e) {
            $this->assertSame('unidade_sem_decimal', $e->codigo());
        }

        $r = $this->estoque->registrarSaida($kg, '0,750', $this->funcionarioId, null, $this->chave());
        $this->assertSame('0,75 KG', $r['quantidade']);
        $this->assertSame(2250, $this->saldoMil($kg));
    }

    public function testQuantidadeZeroOuNegativaEhRecusada(): void
    {
        $p = $this->criarProduto('000010', 'Arroz', 'KG');
        $this->semear($p, '2026-12-01', '10');

        foreach (['0', '-1'] as $q) {
            try {
                $this->estoque->registrarSaida($p, $q, $this->funcionarioId, null, $this->chave());
                $this->fail("Quantidade {$q} deveria ser recusada.");
            } catch (ErroDeValidacao $e) {
                $this->assertSame('quantidade_invalida', $e->codigo());
            }
        }
    }

    public function testChaveRepetidaNaoRegistraDuasVezes(): void
    {
        $p = $this->criarProduto('000011', 'Pão de queijo', 'UN');
        $this->semear($p, '2026-12-01', '20');
        $chave = $this->chave();

        $this->estoque->registrarSaida($p, '5', $this->funcionarioId, null, $chave);
        $this->assertSame(15000, $this->saldoMil($p));

        try {
            // Toque duplo no celular, ou o service worker reenviando.
            $this->estoque->registrarSaida($p, '5', $this->funcionarioId, null, $chave);
            $this->fail('A segunda chamada com a mesma chave deveria ser barrada.');
        } catch (JaRegistrado $e) {
            $this->assertSame('ja_registrado', $e->codigo());
        }

        $this->assertSame(15000, $this->saldoMil($p), 'O saldo não pode cair duas vezes');
        $this->assertCount(2, $this->movimentacoes($p));
    }

    public function testChaveRepetidaNumaSaidaMultiLoteNaoDeixaLinhaSolta(): void
    {
        $p = $this->criarProduto('000012', 'Filezinho', 'UN');
        $this->semear($p, '2026-11-15', '4');
        $this->semear($p, '2026-11-28', '8');
        $chave = $this->chave();

        $this->estoque->registrarSaida($p, '6', $this->funcionarioId, null, $chave);
        $depoisDaPrimeira = $this->movimentacoes($p);
        $this->assertCount(4, $depoisDaPrimeira, '2 semeaduras + 2 linhas de saída');

        try {
            $this->estoque->registrarSaida($p, '6', $this->funcionarioId, null, $chave);
            $this->fail('Repetição deveria ser barrada.');
        } catch (JaRegistrado) {
        }

        $this->assertEquals($depoisDaPrimeira, $this->movimentacoes($p), 'A repetição não pode deixar linha pela metade');
        $this->assertSame(6000, $this->saldoMil($p));
    }

    public function testEntradaComMesmaValidadeReaproveitaOLote(): void
    {
        $p = $this->criarProduto('000013', 'Requeijão', 'UN');

        $a = $this->estoque->registrarEntrada($p, '4', '2026-12-20', $this->funcionarioId, null, $this->chave());
        $b = $this->estoque->registrarEntrada($p, '6', '2026-12-20', $this->funcionarioId, null, $this->chave());

        $this->assertSame($a['lotes'][0]['lote_id'], $b['lotes'][0]['lote_id']);
        $this->assertSame('10 UN', $b['saldo_depois']);
        $this->assertCount(1, $this->estoque->situacao($p)['lotes']);
    }

    public function testProdutoSemValidadeUsaLoteUnicoENaoPedeData(): void
    {
        $p = $this->criarProduto('000014', 'Sabão em pedra', 'UN', controlaValidade: false);

        $r = $this->estoque->registrarEntrada($p, '12', null, $this->funcionarioId, null, $this->chave());

        $this->assertSame(ServicoEstoque::VALIDADE_SENTINELA, $r['lotes'][0]['validade']);
        $situacao = $this->estoque->situacao($p);
        $this->assertNull($situacao['lotes'][0]['validade'], 'A tela não deve mostrar a data sentinela');
        $this->assertSame('0 UN', $situacao['vencido_em_estoque'], 'Produto sem validade nunca vence');

        $saida = $this->estoque->registrarSaida($p, '2', $this->funcionarioId, null, $this->chave());
        $this->assertSame('10 UN', $saida['saldo_depois']);
    }

    public function testAjusteExigeMotivoENaoDeixaLoteNegativo(): void
    {
        $p = $this->criarProduto('000015', 'Azeite', 'UN');
        $lote = $this->semear($p, '2027-01-10', '3');

        try {
            $this->estoque->registrarAjuste($p, $lote, '-1', '   ', $this->adminId);
            $this->fail('Ajuste sem motivo deveria ser recusado.');
        } catch (ErroDeValidacao $e) {
            $this->assertSame('observacao_obrigatoria', $e->codigo());
        }

        try {
            $this->estoque->registrarAjuste($p, $lote, '-4', 'contagem', $this->adminId);
            $this->fail('Ajuste não pode deixar o lote negativo.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('ajuste_negativo', $e->codigo());
        }

        $r = $this->estoque->registrarAjuste($p, $lote, '-1', 'quebrou um vidro', $this->adminId);
        $this->assertSame('2 UN', $r['saldo_depois']);
    }

    public function testMovimentacaoPrecisaDeExatamenteUmResponsavel(): void
    {
        $p = $this->criarProduto('000016', 'Café', 'KG');

        foreach ([[null, null], [$this->funcionarioId, $this->adminId]] as [$f, $a]) {
            try {
                $this->estoque->registrarEntrada($p, '1', '2027-01-01', $f, $a, $this->chave());
                $this->fail('Deveria exigir exatamente um responsável.');
            } catch (ErroDeValidacao $e) {
                $this->assertSame('ator_invalido', $e->codigo());
            }
        }
    }

    public function testSaldoMostradoAoFuncionarioNaoSomaOVencido(): void
    {
        $p = $this->criarProduto('000017', 'Iogurte', 'UN');
        $this->semear($p, '2026-11-07', '6');  // vencido
        $this->semear($p, '2026-11-21', '21'); // bom

        $r = $this->estoque->registrarSaida($p, '5', $this->funcionarioId, null, $this->chave());

        $this->assertSame('16 UN', $r['saldo_depois'], 'O funcionário só pode contar com o que não venceu');
        $this->assertSame('6 UN', $r['vencido_em_estoque']);
        $this->assertTrue($r['tem_vencido']);
        $this->assertSame(22000, $this->saldoMil($p), 'Fisicamente ainda há 22 no estoque');
    }

    public function testSemLoteVencidoOAvisoNaoAparece(): void
    {
        $p = $this->criarProduto('000018', 'Arroz', 'KG');
        $this->semear($p, '2027-06-01', '10');

        $r = $this->estoque->registrarSaida($p, '2,5', $this->funcionarioId, null, $this->chave());

        $this->assertSame('7,5 KG', $r['saldo_depois']);
        $this->assertFalse($r['tem_vencido']);
        $this->assertSame('0 KG', $r['vencido_em_estoque']);
    }

    public function testQuantidadeEmMilesimosNaoPerdeCasaDecimal(): void
    {
        // 0,1 + 0,2 em float dá 0,30000000000000004. Em milésimos, dá 300.
        $this->assertSame(300, Quantidade::paraMilesimos('0,1') + Quantidade::paraMilesimos('0.2'));
        $this->assertSame('0.300', Quantidade::paraTexto(300));
        $this->assertSame('2,5 KG', Quantidade::paraHumano(2500, 'KG'));
        $this->assertSame('-1,25', Quantidade::paraHumano(-1250));
        $this->assertSame('7', Quantidade::paraHumano(7000));
    }
}
