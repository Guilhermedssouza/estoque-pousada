<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Regras do painel admin: indicadores, cadastro de produtos e funcionários.
 *
 * Nada aqui soma quantidades de unidades diferentes. Somar 10 KG de arroz
 * com 36 UN de ovos dá 46 de nada. Por isso o painel CONTA produtos e lotes,
 * e só mostra quantidade quando é de um produto só.
 */
final class ServicoAdmin
{
    public function __construct(
        private RepositorioAdmin $repo,
        private Repositorio $base,
        private Relogio $relogio
    ) {
    }

    // =================================================================
    // Painel
    // =================================================================

    public function painel(): array
    {
        $hoje = $this->relogio->hoje();
        $diasAlerta = $this->base->configInt('alerta_vencimento_dias', 7);

        $produtos = $this->repo->situacaoDosProdutos($hoje);
        $ativos = array_values(array_filter($produtos, static fn(array $p): bool => $p['ativo']));

        $limite = (new \DateTimeImmutable($hoje))->add(new \DateInterval('P' . $diasAlerta . 'D'))->format('Y-m-d');
        $vencendo = $this->repo->lotesComSaldo($hoje, $limite);
        $vencidos = $this->repo->lotesComSaldo('1000-01-01', $this->diaAnterior($hoje));

        $semEstoque = array_values(array_filter($ativos, static fn(array $p): bool => $p['disponivel_mil'] <= 0));
        $abaixo = array_values(array_filter($ativos, static fn(array $p): bool => $p['abaixo_do_minimo']));

        return [
            'hoje'            => ServicoEstoque::dataBr($hoje),
            'dias_alerta'     => $diasAlerta,
            'indicadores'     => [
                'produtos_ativos' => count($ativos),
                'vencendo'        => count($vencendo),
                'vencidos'        => count($vencidos),
                'sem_estoque'     => count($semEstoque),
                'abaixo_minimo'   => count($abaixo),
                'sem_minimo'      => count(array_filter($ativos, static fn(array $p): bool => $p['minimo_mil'] === null)),
            ],
            'por_categoria'   => $this->contarPorCategoria($ativos),
            'vencimentos'     => $this->agruparVencimentos($hoje, 28),
            'lotes_vencendo'  => array_slice($vencendo, 0, 25),
            'lotes_vencidos'  => array_slice($vencidos, 0, 25),
            'abaixo_minimo'   => array_map(static fn(array $p): array => [
                'produto_id' => $p['id'],
                'nome'       => $p['nome'],
                'categoria'  => $p['categoria'],
                'disponivel' => $p['disponivel'] . ' ' . $p['unidade_sigla'],
                'minimo'     => $p['estoque_minimo'] . ' ' . $p['unidade_sigla'],
            ], array_slice($abaixo, 0, 25)),
        ];
    }

    /** Conta produtos com e sem estoque por categoria. Contagem, não soma. */
    private function contarPorCategoria(array $ativos): array
    {
        $mapa = [];
        foreach ($ativos as $p) {
            $c = $p['categoria'];
            if (!isset($mapa[$c])) {
                $mapa[$c] = ['categoria' => $c, 'com_estoque' => 0, 'sem_estoque' => 0];
            }
            $mapa[$c][$p['disponivel_mil'] > 0 ? 'com_estoque' : 'sem_estoque']++;
        }
        $lista = array_values($mapa);
        usort($lista, static fn(array $a, array $b): int
            => ($b['com_estoque'] + $b['sem_estoque']) <=> ($a['com_estoque'] + $a['sem_estoque']));
        return $lista;
    }

    /** Quantos lotes vencem em cada uma das próximas 4 semanas. */
    private function agruparVencimentos(string $hoje, int $dias): array
    {
        $fim = (new \DateTimeImmutable($hoje))->add(new \DateInterval('P' . $dias . 'D'))->format('Y-m-d');
        $lotes = $this->repo->lotesComSaldo($hoje, $fim, 500);

        $semanas = [];
        for ($i = 0; $i < intdiv($dias, 7); $i++) {
            $de = (new \DateTimeImmutable($hoje))->add(new \DateInterval('P' . ($i * 7) . 'D'));
            $ate = $de->add(new \DateInterval('P6D'));
            $semanas[] = [
                'rotulo' => $de->format('d/m') . ' a ' . $ate->format('d/m'),
                'curto'  => $i === 0 ? 'Esta semana' : ('Em ' . $i . ' sem.'),
                'de'     => $de->format('Y-m-d'),
                'ate'    => $ate->format('Y-m-d'),
                'lotes'  => 0,
            ];
        }
        foreach ($lotes as $l) {
            foreach ($semanas as $i => $s) {
                if ($l['validade'] >= $s['de'] && $l['validade'] <= $s['ate']) {
                    $semanas[$i]['lotes']++;
                    break;
                }
            }
        }
        return $semanas;
    }

    private function diaAnterior(string $data): string
    {
        return (new \DateTimeImmutable($data))->sub(new \DateInterval('P1D'))->format('Y-m-d');
    }

    // =================================================================
    // Produtos
    // =================================================================

    public function listarProdutos(): array
    {
        return [
            'produtos'   => $this->repo->situacaoDosProdutos($this->relogio->hoje()),
            'categorias' => $this->base->categorias(),
            'unidades'   => $this->repo->unidades(),
            'proximo_codigo' => $this->repo->proximoCodigo(),
        ];
    }

    public function salvarProduto(array $dados, int $adminId, string $ip): array
    {
        $id = isset($dados['id']) && $dados['id'] !== null && $dados['id'] !== '' ? (int) $dados['id'] : null;

        $nome = trim((string) ($dados['nome'] ?? ''));
        if ($nome === '') {
            throw new ErroDeValidacao('Informe o nome do produto.', 'nome_obrigatorio');
        }

        $unidade = trim((string) ($dados['unidade_sigla'] ?? ''));
        $unidades = array_column($this->repo->unidades(), 'permite_decimal', 'sigla');
        if (!isset($unidades[$unidade])) {
            throw new ErroDeValidacao('Unidade inválida.', 'unidade_invalida');
        }

        $categoriaId = $this->resolverCategoria($dados);
        $controlaValidade = ($dados['controla_validade'] ?? false) === true;

        $validadeMax = null;
        if ($controlaValidade && ($dados['validade_max_dias'] ?? '') !== '' && $dados['validade_max_dias'] !== null) {
            $validadeMax = filter_var($dados['validade_max_dias'], FILTER_VALIDATE_INT);
            if ($validadeMax === false || $validadeMax < 1 || $validadeMax > 7300) {
                throw new ErroDeValidacao('Prazo máximo deve ficar entre 1 e 7300 dias.', 'validade_max_invalida');
            }
        }

        $minimo = null;
        if (($dados['estoque_minimo'] ?? '') !== '' && $dados['estoque_minimo'] !== null) {
            $mil = Quantidade::paraMilesimos((string) $dados['estoque_minimo']);
            if ($mil < 0) {
                throw new ErroDeValidacao('Estoque mínimo não pode ser negativo.', 'minimo_invalido');
            }
            Quantidade::validarUnidade($mil, (bool) $unidades[$unidade], $unidade);
            $minimo = Quantidade::paraTexto($mil);
        }

        $campos = [
            'nome'              => $nome,
            'categoria_id'      => $categoriaId,
            'unidade_sigla'     => $unidade,
            'controla_validade' => $controlaValidade,
            'validade_max_dias' => $validadeMax,
            'estoque_minimo'    => $minimo,
            'ativo'             => ($dados['ativo'] ?? true) !== false,
        ];

        $agora = $this->relogio->agoraUtc();

        if ($id === null) {
            $codigo = trim((string) ($dados['codigo'] ?? ''));
            if ($codigo === '') {
                $codigo = $this->repo->proximoCodigo();
            }
            if (!preg_match('/^\d{6}$/', $codigo)) {
                throw new ErroDeValidacao('O código deve ter 6 dígitos.', 'codigo_invalido');
            }
            if ($this->repo->codigoEmUso($codigo)) {
                throw new ErroDeNegocio('Já existe produto com esse código.', 'codigo_em_uso');
            }
            $campos['codigo'] = $codigo;
            $id = $this->repo->criarProduto($campos, $agora);
            $this->repo->registrarAcaoAdmin($adminId, 'produto.criar', 'produto', $id, $nome, $ip, $agora);
        } else {
            $atual = $this->base->produto($id);
            if ($atual === null) {
                throw new ErroDeValidacao('Produto não encontrado.', 'produto_inexistente');
            }
            // A unidade não muda depois que já existe movimentação: trocar UN
            // por KG transformaria 36 ovos em 36 quilos no histórico inteiro.
            if ($atual['unidade_sigla'] !== $unidade && $this->base->saldoProdutoMil($id) !== 0) {
                throw new ErroDeNegocio(
                    'Não dá para trocar a unidade de um produto que já tem estoque. Zere o estoque antes.',
                    'unidade_travada'
                );
            }
            $this->repo->atualizarProduto($id, $campos);
            $this->repo->registrarAcaoAdmin($adminId, 'produto.editar', 'produto', $id, $nome, $ip, $agora);
        }

        return ['produto_id' => $id];
    }

    private function resolverCategoria(array $dados): int
    {
        $nova = trim((string) ($dados['categoria_nova'] ?? ''));
        if ($nova !== '') {
            return $this->repo->criarCategoria($nova);
        }
        $id = filter_var($dados['categoria_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null) {
            throw new ErroDeValidacao('Escolha uma categoria.', 'categoria_obrigatoria');
        }
        return $id;
    }

    // =================================================================
    // Funcionários
    // =================================================================

    public function listarFuncionarios(): array
    {
        return ['funcionarios' => $this->repo->funcionarios()];
    }

    public function salvarFuncionario(array $dados, int $adminId, string $ip): array
    {
        $id = isset($dados['id']) && $dados['id'] !== null && $dados['id'] !== '' ? (int) $dados['id'] : null;
        $nome = trim((string) ($dados['nome'] ?? ''));
        $pin = trim((string) ($dados['pin'] ?? ''));
        $ativo = ($dados['ativo'] ?? true) !== false;

        if ($nome === '') {
            throw new ErroDeValidacao('Informe o nome do funcionário.', 'nome_obrigatorio');
        }
        if ($this->repo->nomeDeFuncionarioEmUso($nome, $id)) {
            throw new ErroDeNegocio('Já existe funcionário com esse nome.', 'nome_em_uso');
        }

        $agora = $this->relogio->agoraUtc();

        if ($id === null) {
            if ($pin === '') {
                throw new ErroDeValidacao('Defina o PIN do funcionário.', 'pin_obrigatorio');
            }
            $id = $this->repo->criarFuncionario($nome, ServicoAuth::hashDePin($pin), $agora);
            $this->repo->registrarAcaoAdmin($adminId, 'funcionario.criar', 'funcionario', $id, $nome, $ip, $agora);
        } else {
            // PIN em branco = manter o atual. Nunca apagar funcionário: o log aponta para ele.
            $hash = $pin === '' ? null : ServicoAuth::hashDePin($pin);
            $this->repo->atualizarFuncionario($id, $nome, $ativo, $hash);
            $this->repo->registrarAcaoAdmin(
                $adminId,
                'funcionario.editar',
                'funcionario',
                $id,
                $nome . ($hash === null ? '' : ' (PIN trocado)') . ($ativo ? '' : ' (inativado)'),
                $ip,
                $agora
            );
        }

        return ['funcionario_id' => $id];
    }

    // =================================================================
    // Histórico
    // =================================================================

    public function historico(array $filtros, int $pagina, int $porPagina = 50): array
    {
        [$linhas, $total] = $this->repo->historico($filtros, $porPagina, ($pagina - 1) * $porPagina);

        return [
            'linhas'     => $linhas,
            'total'      => $total,
            'pagina'     => $pagina,
            'paginas'    => max(1, (int) ceil($total / $porPagina)),
            'categorias' => $this->base->categorias(),
            'funcionarios' => $this->repo->funcionarios(),
        ];
    }

    // =================================================================
    // Logs
    // =================================================================

    /**
     * Logs de acesso e de ações do admin.
     * Nenhum dos dois pode ser apagado pelo sistema: não existe DELETE neles.
     */
    public function logs(string $qual, int $pagina, int $porPagina = 50): array
    {
        $deslocamento = ($pagina - 1) * $porPagina;

        [$linhas, $total] = match ($qual) {
            'admin'   => $this->repo->logsAdmin($porPagina, $deslocamento),
            'falhas'  => $this->repo->logsLogin($porPagina, $deslocamento, true),
            default   => $this->repo->logsLogin($porPagina, $deslocamento, false),
        };

        return [
            'qual'    => $qual,
            'linhas'  => $linhas,
            'total'   => $total,
            'pagina'  => $pagina,
            'paginas' => max(1, (int) ceil($total / $porPagina)),
        ];
    }

    /** CSV do histórico filtrado, para abrir no Excel. */
    public function historicoCsv(array $filtros): string
    {
        [$linhas] = $this->repo->historico($filtros, 10000, 0);

        $saida = fopen('php://temp', 'r+');
        fputcsv($saida, ['ID', 'Quando', 'Tipo', 'Codigo', 'Produto', 'Categoria', 'Quantidade', 'Validade', 'Responsavel', 'Observacao', 'Estorna'], ';');
        foreach ($linhas as $l) {
            fputcsv($saida, [
                $l['id'], $l['quando'], $l['tipo'], $l['codigo'], $l['produto'], $l['categoria'],
                $l['quantidade'], $l['validade'] ?? '', $l['responsavel'], $l['observacao'] ?? '', $l['estorna_id'] ?? '',
            ], ';');
        }
        rewind($saida);
        $conteudo = (string) stream_get_contents($saida);
        fclose($saida);

        // BOM para o Excel abrir acentuação certa.
        return "\xEF\xBB\xBF" . $conteudo;
    }
}
