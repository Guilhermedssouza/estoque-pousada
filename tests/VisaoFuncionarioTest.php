<?php
declare(strict_types=1);

use Estoque\ErroDeNegocio;
use Estoque\VisaoFuncionario;

/** Funcionário não vê quantidade em estoque. Só o administrador vê. */
final class VisaoFuncionarioTest extends BaseDeTeste
{
    private const PROIBIDAS = ['disponivel', 'disponivel_mil', 'vencido', 'vencido_mil', 'vencido_em_estoque',
        'saldo', 'saldo_depois', 'saldo_mil', 'lotes', 'lotes_vencidos', 'lote_id', 'validade'];

    private function chavesRecursivas(array $a): array
    {
        $r = [];
        foreach ($a as $k => $v) {
            $r[] = (string) $k;
            if (is_array($v)) {
                $r = array_merge($r, $this->chavesRecursivas($v));
            }
        }
        return $r;
    }

    private function assertSemQuantidade(array $payload): void
    {
        $this->assertSame([], array_intersect(self::PROIBIDAS, $this->chavesRecursivas($payload)));
    }

    public function testListaESituacaoNaoTrazemSaldo(): void
    {
        $p = $this->criarProduto('000901', 'Arroz', 'KG');
        $this->estoque->registrarEntrada($p, '12,5', '2027-05-01', $this->funcionarioId, null, $this->chave());
        $this->semear($p, '2026-11-01', '3');

        $lista = VisaoFuncionario::produtos($this->repo->buscarProdutos('Arroz', null, self::HOJE, 50));
        $this->assertCount(1, $lista);
        $this->assertSemQuantidade($lista[0]);
        $this->assertStringNotContainsString('12', json_encode($lista));

        $sit = VisaoFuncionario::situacao($this->estoque->situacao($p));
        $this->assertSemQuantidade($sit);
        $this->assertTrue($sit['tem_vencido']);
        $this->assertTrue($lista[0]['tem_vencido']);
        $this->assertStringNotContainsString('12,5', json_encode($sit));
    }

    public function testResultadoDaMovimentacaoSoTrazOQueOFuncionarioDigitou(): void
    {
        $p = $this->criarProduto('000902', 'Feijão', 'KG');
        $this->estoque->registrarEntrada($p, '10', '2027-05-01', $this->funcionarioId, null, $this->chave());
        $r = $this->estoque->registrarSaida($p, '2', $this->funcionarioId, null, $this->chave());

        $v = VisaoFuncionario::movimentacao($r);
        $this->assertSemQuantidade($v);
        $this->assertSame(['quantidade', 'tem_vencido'], array_keys($v));
        $this->assertStringNotContainsString('8', (string) $v['quantidade']);
    }

    public function testServicoContinuaDevolvendoSaldoParaOAdmin(): void
    {
        $p = $this->criarProduto('000903', 'Sal', 'UN');
        $r = $this->estoque->registrarEntrada($p, '4', '2027-05-01', $this->funcionarioId, null, $this->chave());
        $this->assertSame('4 UN', $r['saldo_depois']);
    }

    public function testRecusaPorSaldoTemMensagemGenericaNoEndpoint(): void
    {
        // O serviço revela o saldo (o admin precisa). O endpoint do funcionário troca a mensagem.
        $p = $this->criarProduto('000904', 'Açúcar', 'UN');
        $this->estoque->registrarEntrada($p, '2', '2027-05-01', $this->funcionarioId, null, $this->chave());
        try {
            $this->estoque->registrarSaida($p, '9', $this->funcionarioId, null, $this->chave());
            $this->fail('Deveria recusar.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('saldo_insuficiente', $e->codigo());
            $this->assertNotSame([], $e->extra());
        }
        $fonte = file_get_contents(__DIR__ . '/../public/api/movimentacao.php');
        $this->assertStringContainsString('VisaoFuncionario::MENSAGEM_RECUSA', $fonte);
        $this->assertStringNotContainsString('Disponível', VisaoFuncionario::MENSAGEM_RECUSA);
        $this->assertDoesNotMatchRegularExpression('/\d/', VisaoFuncionario::MENSAGEM_RECUSA);
    }

    public function testEndpointsDoFuncionarioUsamAVisao(): void
    {
        foreach (['produtos', 'produto', 'movimentacao'] as $arq) {
            $this->assertStringContainsString('VisaoFuncionario::', file_get_contents(__DIR__ . "/../public/api/{$arq}.php"));
        }
    }
}
