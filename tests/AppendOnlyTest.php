<?php
declare(strict_types=1);

/**
 * A tabela `movimentacao` é append-only.
 *
 * Enquanto o trigger no MySQL não estiver confirmado na HostGator, quem
 * garante isso é a aplicação. Estes testes falham se alguém escrever um
 * UPDATE ou DELETE nessa tabela em qualquer arquivo do projeto.
 */
final class AppendOnlyTest extends BaseDeTeste
{
    /** @return string[] */
    private function arquivosPhp(): array
    {
        $raiz = dirname(__DIR__);
        $lista = [];
        foreach (['src', 'public'] as $pasta) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/{$pasta}"));
            foreach ($it as $arquivo) {
                if ($arquivo->isFile() && $arquivo->getExtension() === 'php') {
                    $lista[] = $arquivo->getPathname();
                }
            }
        }
        sort($lista);
        return $lista;
    }

    /**
     * Pega só o SQL dentro de strings, ignorando comentários. Sem isso, um
     * comentário dizendo "nunca dê UPDATE em movimentacao" quebraria o teste.
     */
    private function sqlDoArquivo(string $caminho): string
    {
        $partes = [];
        foreach (token_get_all((string) file_get_contents($caminho)) as $token) {
            if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $partes[] = $token[1];
            }
        }
        return implode("\n", $partes);
    }

    public function testNenhumArquivoFazUpdateOuDeleteEmMovimentacao(): void
    {
        $arquivos = $this->arquivosPhp();
        $this->assertNotEmpty($arquivos, 'O teste precisa achar os arquivos PHP do projeto');

        $culpados = [];
        foreach ($arquivos as $arquivo) {
            $sql = $this->sqlDoArquivo($arquivo);
            if (preg_match('/\b(UPDATE|DELETE)\b[\s\S]{0,120}?\bmovimentacao\b/i', $sql, $m)) {
                $culpados[] = basename($arquivo) . ': ' . trim(preg_replace('/\s+/', ' ', $m[0]));
            }
        }

        $this->assertSame(
            [],
            $culpados,
            "A tabela movimentacao é append-only. Corrija com movimentação contrária:\n" . implode("\n", $culpados)
        );
    }

    public function testOErroSeCorrigeComMovimentacaoContrariaEOriginalFicaIntacta(): void
    {
        $p = $this->criarProduto('000201', 'Farinha', 'KG');
        $lote = $this->semear($p, '2027-03-01', '10');

        // O funcionário digitou 5 quando era 2.
        $this->estoque->registrarSaida($p, '5', $this->funcionarioId, null, $this->chave());
        $linhasAntes = $this->movimentacoes($p);
        $saidaErrada = end($linhasAntes);
        $this->assertSame('-5.000', $saidaErrada['quantidade']);
        $this->assertSame(5000, $this->saldoMil($p));

        // Correção: ajuste a favor, apontando a movimentação errada.
        $this->estoque->registrarAjuste(
            $p,
            $lote,
            '3',
            'Correção: saída registrada 5, o certo era 2',
            $this->adminId,
            estornaId: (int) $saidaErrada['id']
        );

        $linhasDepois = $this->movimentacoes($p);
        $this->assertCount(count($linhasAntes) + 1, $linhasDepois, 'Correção cria linha nova, não altera a antiga');
        $this->assertSame(8000, $this->saldoMil($p));

        // A linha errada continua exatamente como foi gravada.
        $aindaLa = null;
        foreach ($linhasDepois as $linha) {
            if ((int) $linha['id'] === (int) $saidaErrada['id']) {
                $aindaLa = $linha;
            }
        }
        $this->assertNotNull($aindaLa, 'A movimentação errada não pode sumir do histórico');
        $this->assertEquals($saidaErrada, $aindaLa);

        // E o estorno aponta para ela.
        $st = self::$pdo->prepare('SELECT estorna_id FROM movimentacao WHERE produto_id = :p ORDER BY id DESC LIMIT 1');
        $st->execute([':p' => $p]);
        $this->assertSame((int) $saidaErrada['id'], (int) $st->fetchColumn());
    }
}
