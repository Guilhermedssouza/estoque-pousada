<?php
declare(strict_types=1);

use Estoque\PlanilhaXlsx;
use Estoque\Quantidade;
use Estoque\Relogio;
use Estoque\RepositorioAdmin;
use Estoque\ServicoAdmin;

/**
 * Exportação do histórico em Excel.
 *
 * Cobre o que já deu problema ou daria: arquivo que não abre, quantidade
 * virando texto, exportação cortada em 1000 linhas sem aviso, filtro de
 * tipo ignorado e texto de observação virando fórmula.
 */
final class ExportacaoTest extends BaseDeTeste
{
    private ServicoAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new ServicoAdmin(new RepositorioAdmin(self::$pdo), $this->repo, new Relogio(static::AGORA));
    }

    /** @return array<string, string> partes XML do .xlsx */
    private function abrir(string $binario): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'tx');
        file_put_contents($tmp, $binario);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true, 'o arquivo gerado precisa ser um zip válido');
        $partes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $partes[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($tmp);
        return $partes;
    }

    /** Linhas da primeira aba como listas de valores (texto ou número). */
    private function linhas(string $xmlAba): array
    {
        $x = simplexml_load_string($xmlAba);
        $this->assertNotFalse($x, 'XML da aba precisa ser bem formado');
        $saida = [];
        foreach ($x->sheetData->row as $linha) {
            $r = [];
            foreach ($linha->c as $c) {
                $r[] = isset($c->is) ? (string) $c->is->t : (isset($c->v) ? (string) $c->v : '');
            }
            $saida[] = $r;
        }
        return $saida;
    }

    public function testArquivoAbreEGuardaQuantidadeEDataComoValorDeVerdade(): void
    {
        $arroz = $this->criarProduto('800001', 'Arroz', 'KG');
        $lote = $this->repo->obterOuCriarLote($arroz, '2027-06-01', static::AGORA);
        $this->repo->inserirMovimentacao($arroz, $lote, 'ENTRADA', Quantidade::paraMilesimos('2,5'), $this->funcionarioId, null, static::AGORA);
        $this->repo->inserirMovimentacao($arroz, $lote, 'SAIDA', -Quantidade::paraMilesimos('1'), $this->funcionarioId, null, static::AGORA);

        $partes = $this->abrir($this->admin->historicoXlsx([], 'admin'));

        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $partes);
        $this->assertArrayHasKey('xl/styles.xml', $partes);
        $linhas = $this->linhas($partes['xl/worksheets/sheet1.xml']);

        $this->assertSame('Data e hora', $linhas[0][1]);
        $this->assertCount(3, $linhas, 'cabeçalho + 2 movimentações');

        // Mais recente primeiro: a saída de 1 KG.
        $this->assertSame('Saída', $linhas[1][2]);
        $this->assertSame('-1', $linhas[1][6], 'quantidade é número, com sinal');
        $this->assertSame('KG', $linhas[1][7], 'unidade em coluna própria');
        $this->assertSame('2.5', $linhas[2][6], 'decimal guardado como número, não como "2,5"');

        // 09/11/2026 14:00 em São Paulo = serial 46335 + 14/24
        $this->assertEqualsWithDelta(46335 + 14 / 24, (float) $linhas[1][1], 0.0001);
        // Validade 01/06/2027 = 46539
        $this->assertSame('46539', $linhas[1][8]);

        $this->assertStringContainsString('definedName', $partes['xl/workbook.xml'], 'filtro automático declarado');
        $this->assertStringContainsString('Filtros usados', $partes['xl/workbook.xml']);
    }

    public function testExportaMaisDeMilLinhasSemCortar(): void
    {
        $p = $this->criarProduto('800002', 'Feijao', 'UN');
        $lote = $this->repo->obterOuCriarLote($p, '2027-01-01', static::AGORA);
        for ($i = 0; $i < 1005; $i++) {
            $this->repo->inserirMovimentacao($p, $lote, 'ENTRADA', 1000, $this->funcionarioId, null, static::AGORA);
        }

        [$linhas, $total, $cortou] = $this->admin->historicoLinhasParaExportar([]);
        $this->assertCount(1005, $linhas);
        $this->assertSame(1005, $total);
        $this->assertFalse($cortou);

        $partes = $this->abrir($this->admin->historicoXlsx([], 'admin'));
        $this->assertCount(1006, $this->linhas($partes['xl/worksheets/sheet1.xml']), 'cabeçalho + 1005 linhas');
    }

    public function testFiltroDeTipoValeNaExportacao(): void
    {
        $p = $this->criarProduto('800003', 'Sal', 'UN');
        $lote = $this->repo->obterOuCriarLote($p, '2027-01-01', static::AGORA);
        $this->repo->inserirMovimentacao($p, $lote, 'ENTRADA', 5000, $this->funcionarioId, null, static::AGORA);
        $this->repo->inserirMovimentacao($p, $lote, 'SAIDA', -2000, $this->funcionarioId, null, static::AGORA);

        $partes = $this->abrir($this->admin->historicoXlsx(['tipo' => 'SAIDA'], 'admin'));
        $linhas = $this->linhas($partes['xl/worksheets/sheet1.xml']);
        $this->assertCount(2, $linhas, 'só a saída, fora o cabeçalho');
        $this->assertSame('Saída', $linhas[1][2]);

        $filtros = $this->linhas($partes['xl/worksheets/sheet2.xml']);
        $this->assertContains('Saída', array_merge(...$filtros), 'a aba de filtros diz o que foi filtrado');
    }

    public function testObservacaoComIgualNaoViraFormula(): void
    {
        $p = $this->criarProduto('800004', 'Cafe', 'UN');
        $lote = $this->repo->obterOuCriarLote($p, '2027-01-01', static::AGORA);
        $this->repo->inserirMovimentacao($p, $lote, 'ENTRADA', 1000, $this->funcionarioId, null, static::AGORA, '=HYPERLINK("http://x","clique")');

        $partes = $this->abrir($this->admin->historicoXlsx([], 'admin'));
        $this->assertStringNotContainsString('<f>', $partes['xl/worksheets/sheet1.xml'], 'nenhuma fórmula na planilha');
        $this->assertStringContainsString('HYPERLINK', $partes['xl/worksheets/sheet1.xml'], 'o texto continua lá, como texto');

        $csv = $this->admin->historicoCsv([]);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'CSV de reserva também protege');
    }

    public function testNomeComCaractereProibidoNoXmlNaoQuebraOArquivo(): void
    {
        $p = $this->criarProduto('800005', "Prod <&> \"x\" \x01", 'UN');
        $lote = $this->repo->obterOuCriarLote($p, '2027-01-01', static::AGORA);
        $this->repo->inserirMovimentacao($p, $lote, 'ENTRADA', 1000, $this->funcionarioId, null, static::AGORA);

        $partes = $this->abrir($this->admin->historicoXlsx([], 'admin'));
        $linhas = $this->linhas($partes['xl/worksheets/sheet1.xml']);
        $this->assertSame('Prod <&> "x" ', $linhas[1][4]);
    }

    public function testExtensaoZipDisponivelNoAmbienteDeTeste(): void
    {
        $this->assertTrue(PlanilhaXlsx::disponivel());
    }
}
