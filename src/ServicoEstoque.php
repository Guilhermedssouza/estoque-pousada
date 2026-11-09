<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Regras de estoque. É aqui que mora o PEPS.
 *
 * Toda operação que mexe em saldo roda dentro de uma transação que começa
 * travando os lotes do produto. Nada fora desta classe grava movimentação.
 */
final class ServicoEstoque
{
    /** Produto sem validade usa um lote único com esta data. */
    public const VALIDADE_SENTINELA = '9999-12-31';

    public function __construct(
        private Repositorio $repo,
        private Relogio $relogio
    ) {
    }

    // =================================================================
    // ENTRADA
    // =================================================================

    /**
     * Entrada de produto. Cria (ou reaproveita) o lote da validade informada.
     *
     * @param string|null $validade 'AAAA-MM-DD', ou null para produto sem validade.
     * @param bool $confirmado true quando o funcionário já confirmou a data
     *                         na tela grande (usado quando a data é longe demais).
     */
    public function registrarEntrada(
        int $produtoId,
        string $quantidade,
        ?string $validade,
        ?int $funcionarioId,
        ?int $administradorId = null,
        string $chaveIdempotencia = '',
        bool $confirmado = false,
        string $tipo = 'ENTRADA',
        ?string $observacao = null
    ): array {
        if (!in_array($tipo, ['ENTRADA', 'ESTOQUE_INICIAL'], true)) {
            throw new ErroDeValidacao('Tipo inválido para entrada.', 'tipo_invalido');
        }
        $produto = $this->produtoAtivo($produtoId);
        $qtd = $this->quantidadePositiva($quantidade, $produto);
        $this->exigirAtor($funcionarioId, $administradorId);

        $validadeLote = $this->resolverValidadeEntrada($produto, $validade, $confirmado);

        return $this->emTransacao(function () use (
            $produto, $qtd, $validadeLote, $funcionarioId, $administradorId, $chaveIdempotencia, $tipo, $observacao
        ): array {
            $agora = $this->relogio->agoraUtc();
            $loteId = $this->repo->obterOuCriarLote($produto['id'], $validadeLote, $agora);

            $this->repo->inserirMovimentacao(
                $produto['id'],
                $loteId,
                $tipo,
                $qtd,
                $funcionarioId,
                $administradorId,
                $agora,
                $observacao,
                null,
                $chaveIdempotencia !== '' ? $chaveIdempotencia : null
            );

            return [
                'produto_id'  => $produto['id'],
                'tipo'        => $tipo,
                'quantidade'  => Quantidade::paraHumano($qtd, $produto['unidade_sigla']),
                'lotes'       => [['lote_id' => $loteId, 'validade' => $validadeLote, 'quantidade' => Quantidade::paraHumano($qtd)]],
            ] + $this->saldosDepois($produto);
        }, $chaveIdempotencia);
    }

    /**
     * Decide a validade do lote e aplica as travas de data.
     * Produto sem controle de validade nunca pede data.
     */
    private function resolverValidadeEntrada(array $produto, ?string $validade, bool $confirmado): string
    {
        if (!$produto['controla_validade']) {
            return self::VALIDADE_SENTINELA;
        }
        if ($validade === null || $validade === '') {
            throw new ErroDeValidacao('Informe a data de vencimento.', 'validade_obrigatoria');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $validade, new \DateTimeZone(Relogio::FUSO_LOCAL));
        if ($d === false || $d->format('Y-m-d') !== $validade) {
            throw new ErroDeValidacao('Data de vencimento inválida.', 'validade_invalida');
        }

        $hoje = $this->relogio->hoje();
        if ($validade < $hoje) {
            throw new ErroDeValidacao(
                'Essa data já passou. Não dá para dar entrada em produto vencido.',
                'validade_passada'
            );
        }

        $maximo = $produto['validade_max_dias'] ?? $this->repo->configInt('validade_max_dias_padrao', 1095);
        $limite = (new \DateTimeImmutable($hoje, new \DateTimeZone(Relogio::FUSO_LOCAL)))
            ->add(new \DateInterval('P' . $maximo . 'D'))
            ->format('Y-m-d');

        if ($validade > $limite && !$confirmado) {
            throw new PrecisaConfirmar(
                sprintf(
                    'A data %s está muito longe para %s. Confira se digitou certo.',
                    self::dataBr($validade),
                    $produto['nome']
                ),
                'confirmar_validade',
                ['validade' => $validade, 'validade_br' => self::dataBr($validade), 'limite_dias' => $maximo]
            );
        }

        return $validade;
    }

    // =================================================================
    // SAÍDA (PEPS) e DESCARTE
    // =================================================================

    /**
     * Saída com consumo PEPS: começa pelo lote que vence primeiro.
     * O funcionário não escolhe lote. Lote vencido não entra.
     * Se a quantidade passar de um lote, a saída vira várias movimentações,
     * uma por lote, todas na mesma transação.
     */
    public function registrarSaida(
        int $produtoId,
        string $quantidade,
        ?int $funcionarioId,
        ?int $administradorId = null,
        string $chaveIdempotencia = '',
        ?string $observacao = null
    ): array {
        return $this->consumir($produtoId, $quantidade, 'SAIDA', $funcionarioId, $administradorId, $chaveIdempotencia, $observacao);
    }

    /**
     * Descarte por vencimento: a ÚNICA forma de tirar lote vencido.
     * Consome só lotes vencidos, do mais antigo para o mais novo.
     */
    public function registrarDescarte(
        int $produtoId,
        string $quantidade,
        ?int $funcionarioId,
        ?int $administradorId = null,
        string $chaveIdempotencia = '',
        ?string $observacao = null,
        ?int $loteId = null
    ): array {
        return $this->consumir($produtoId, $quantidade, 'DESCARTE_VENCIMENTO', $funcionarioId, $administradorId, $chaveIdempotencia, $observacao, $loteId);
    }

    private function consumir(
        int $produtoId,
        string $quantidade,
        string $tipo,
        ?int $funcionarioId,
        ?int $administradorId,
        string $chaveIdempotencia,
        ?string $observacao,
        ?int $loteId = null
    ): array {
        $produto = $this->produtoAtivo($produtoId);
        $qtd = $this->quantidadePositiva($quantidade, $produto);
        $this->exigirAtor($funcionarioId, $administradorId);

        return $this->emTransacao(function () use (
            $produto, $qtd, $tipo, $funcionarioId, $administradorId, $chaveIdempotencia, $observacao, $loteId
        ): array {
            // Trava antes de ler o saldo: sem isso dois celulares passam juntos.
            $this->repo->bloquearLotes($produto['id']);

            $hoje = $this->relogio->hoje();
            $lotes = $tipo === 'DESCARTE_VENCIMENTO'
                ? $this->repo->lotesVencidos($produto['id'], $hoje)
                : $this->repo->lotesDisponiveisPeps($produto['id'], $hoje);

            // O admin pode dar baixa num lote vencido específico, e não no
            // mais antigo. Saída normal nunca passa lote: quem escolhe é o PEPS.
            if ($loteId !== null) {
                $lotes = array_values(array_filter($lotes, static fn(array $l): bool => $l['id'] === $loteId));
                if ($lotes === []) {
                    throw new ErroDeNegocio('Lote não encontrado entre os vencidos com saldo.', 'lote_invalido');
                }
            }

            $disponivel = array_sum(array_column($lotes, 'saldo_mil'));
            if ($disponivel < $qtd) {
                throw new ErroDeNegocio(
                    $this->mensagemSaldo($tipo, $produto, $disponivel),
                    'saldo_insuficiente',
                    ['disponivel' => Quantidade::paraHumano($disponivel, $produto['unidade_sigla'])]
                );
            }

            $agora = $this->relogio->agoraUtc();
            $restante = $qtd;
            $consumidos = [];
            $primeiro = true;

            foreach ($lotes as $lote) {
                if ($restante <= 0) {
                    break;
                }
                $retirar = min($restante, $lote['saldo_mil']);

                $this->repo->inserirMovimentacao(
                    $produto['id'],
                    $lote['id'],
                    $tipo,
                    -$retirar,
                    $funcionarioId,
                    $administradorId,
                    $agora,
                    $observacao,
                    null,
                    // A chave vai só na primeira linha: uma saída pode virar
                    // várias movimentações, e a coluna é UNIQUE. Numa repetição,
                    // a primeira inserção falha e a transação inteira volta atrás.
                    ($primeiro && $chaveIdempotencia !== '') ? $chaveIdempotencia : null
                );

                $consumidos[] = [
                    'lote_id'    => $lote['id'],
                    'validade'   => $lote['validade'],
                    'quantidade' => Quantidade::paraHumano($retirar),
                ];
                $restante -= $retirar;
                $primeiro = false;
            }

            return [
                'produto_id'   => $produto['id'],
                'tipo'         => $tipo,
                'quantidade'   => Quantidade::paraHumano($qtd, $produto['unidade_sigla']),
                'lotes'        => $consumidos,
            ] + $this->saldosDepois($produto);
        }, $chaveIdempotencia);
    }

    private function mensagemSaldo(string $tipo, array $produto, int $disponivel): string
    {
        $temVencido = $this->repo->lotesVencidos($produto['id'], $this->relogio->hoje()) !== [];

        if ($tipo === 'DESCARTE_VENCIMENTO') {
            return sprintf(
                'Não há %s vencido suficiente. Vencido em estoque: %s.',
                $produto['nome'],
                Quantidade::paraHumano($disponivel, $produto['unidade_sigla'])
            );
        }

        $msg = sprintf(
            'Saldo insuficiente. Disponível de %s: %s.',
            $produto['nome'],
            Quantidade::paraHumano($disponivel, $produto['unidade_sigla'])
        );
        if ($temVencido) {
            $msg .= ' Há lote vencido em estoque, que só sai por Descarte por vencimento.';
        }
        return $msg;
    }

    // =================================================================
    // AJUSTE (admin)
    // =================================================================

    /**
     * Ajuste de um lote específico. Motivo obrigatório.
     * Quantidade pode ser negativa, mas nunca deixa o lote abaixo de zero.
     */
    public function registrarAjuste(
        int $produtoId,
        int $loteId,
        string $quantidade,
        string $observacao,
        int $administradorId,
        ?int $estornaId = null,
        string $chaveIdempotencia = ''
    ): array {
        $produto = $this->produtoAtivo($produtoId);
        $qtd = Quantidade::paraMilesimos($quantidade);
        if ($qtd === 0) {
            throw new ErroDeValidacao('Quantidade do ajuste não pode ser zero.', 'quantidade_zero');
        }
        Quantidade::validarUnidade($qtd, $produto['permite_decimal'], $produto['unidade_sigla']);
        if (trim($observacao) === '') {
            throw new ErroDeValidacao('Ajuste exige motivo.', 'observacao_obrigatoria');
        }

        return $this->emTransacao(function () use ($produto, $loteId, $qtd, $observacao, $administradorId, $estornaId, $chaveIdempotencia): array {
            $this->repo->bloquearLotes($produto['id']);

            if ($qtd < 0) {
                $saldoLote = 0;
                foreach (array_merge(
                    $this->repo->lotesDisponiveisPeps($produto['id'], $this->relogio->hoje()),
                    $this->repo->lotesVencidos($produto['id'], $this->relogio->hoje())
                ) as $l) {
                    if ($l['id'] === $loteId) {
                        $saldoLote = $l['saldo_mil'];
                    }
                }
                if ($saldoLote + $qtd < 0) {
                    throw new ErroDeNegocio(
                        sprintf('O ajuste deixaria o lote negativo. Saldo do lote: %s.', Quantidade::paraHumano($saldoLote)),
                        'ajuste_negativo'
                    );
                }
            }

            $agora = $this->relogio->agoraUtc();
            $this->repo->inserirMovimentacao(
                $produto['id'],
                $loteId,
                'AJUSTE',
                $qtd,
                null,
                $administradorId,
                $agora,
                trim($observacao),
                $estornaId,
                $chaveIdempotencia !== '' ? $chaveIdempotencia : null
            );

            return [
                'produto_id'   => $produto['id'],
                'tipo'         => 'AJUSTE',
                'quantidade'   => Quantidade::paraHumano($qtd, $produto['unidade_sigla']),
                'lotes'        => [['lote_id' => $loteId, 'quantidade' => Quantidade::paraHumano($qtd)]],
            ] + $this->saldosDepois($produto);
        }, $chaveIdempotencia);
    }

    // =================================================================
    // Consulta
    // =================================================================

    /** Saldo e lotes do produto, para a tela de confirmação e para o painel. */
    public function situacao(int $produtoId): array
    {
        $produto = $this->produtoAtivo($produtoId);
        $hoje = $this->relogio->hoje();
        $validos = $this->repo->lotesDisponiveisPeps($produto['id'], $hoje);
        $vencidos = $this->repo->lotesVencidos($produto['id'], $hoje);
        $u = $produto['unidade_sigla'];

        $formatar = static fn(array $l): array => [
            'lote_id'  => $l['id'],
            'validade' => $l['validade'] === self::VALIDADE_SENTINELA ? null : $l['validade'],
            'saldo'    => Quantidade::paraHumano($l['saldo_mil']),
        ];

        return [
            'produto'           => [
                'id'                => $produto['id'],
                'codigo'            => $produto['codigo'],
                'nome'              => $produto['nome'],
                'unidade'           => $u,
                'permite_decimal'   => $produto['permite_decimal'],
                'controla_validade' => $produto['controla_validade'],
                'categoria'         => $produto['categoria'],
            ],
            'disponivel'        => Quantidade::paraHumano(array_sum(array_column($validos, 'saldo_mil')), $u),
            'vencido_em_estoque' => Quantidade::paraHumano(array_sum(array_column($vencidos, 'saldo_mil')), $u),
            'lotes'             => array_map($formatar, $validos),
            'lotes_vencidos'    => array_map($formatar, $vencidos),
        ];
    }

    // =================================================================
    // Apoio
    // =================================================================

    /**
     * Saldo para mostrar ao funcionário depois de gravar.
     *
     * `saldo_depois` é o DISPONÍVEL (lotes não vencidos). Somar o vencido
     * aqui faria a tela prometer um estoque que o funcionário não pode usar.
     * O vencido aparece à parte, e só quando existe.
     */
    private function saldosDepois(array $produto): array
    {
        $hoje = $this->relogio->hoje();
        $u = $produto['unidade_sigla'];
        $disponivel = array_sum(array_column($this->repo->lotesDisponiveisPeps($produto['id'], $hoje), 'saldo_mil'));
        $vencido = array_sum(array_column($this->repo->lotesVencidos($produto['id'], $hoje), 'saldo_mil'));

        return [
            'saldo_depois'       => Quantidade::paraHumano($disponivel, $u),
            'vencido_em_estoque' => Quantidade::paraHumano($vencido, $u),
            'tem_vencido'        => $vencido > 0,
        ];
    }

    private function produtoAtivo(int $produtoId): array
    {
        $p = $this->repo->produto($produtoId);
        if ($p === null) {
            throw new ErroDeValidacao('Produto não encontrado.', 'produto_inexistente');
        }
        if (!$p['ativo']) {
            throw new ErroDeNegocio('Produto desativado.', 'produto_inativo');
        }
        return $p;
    }

    private function quantidadePositiva(string $quantidade, array $produto): int
    {
        $qtd = Quantidade::paraMilesimos($quantidade);
        if ($qtd <= 0) {
            throw new ErroDeValidacao('A quantidade precisa ser maior que zero.', 'quantidade_invalida');
        }
        Quantidade::validarUnidade($qtd, $produto['permite_decimal'], $produto['unidade_sigla']);
        return $qtd;
    }

    private function exigirAtor(?int $funcionarioId, ?int $administradorId): void
    {
        if (($funcionarioId === null) === ($administradorId === null)) {
            throw new ErroDeValidacao('Movimentação precisa de exatamente um responsável.', 'ator_invalido');
        }
    }

    /**
     * Roda em transação. Se a chave de idempotência repetir, o UNIQUE barra,
     * tudo volta atrás e devolvemos o que já tinha sido gravado antes.
     */
    private function emTransacao(callable $operacao, string $chave): array
    {
        $pdo = $this->repo->pdo();

        // Se já existe transação aberta (painel admin fazendo várias operações,
        // ou a transação do teste), usa SAVEPOINT: desfaz só esta operação sem
        // derrubar a transação de fora.
        $aninhada = $pdo->inTransaction();
        $savepoint = $aninhada ? 'sp_' . bin2hex(random_bytes(6)) : null;

        if ($aninhada) {
            $pdo->exec('SAVEPOINT ' . $savepoint);
        } else {
            $pdo->beginTransaction();
        }

        try {
            $r = $operacao();
            if ($aninhada) {
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            } else {
                $pdo->commit();
            }
            return $r;
        } catch (\Throwable $e) {
            if ($aninhada) {
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof \PDOException && ($e->errorInfo[1] ?? 0) === 1062 && $chave !== '') {
                $anterior = $this->repo->movimentacaoPorChave($chave);
                if ($anterior !== null) {
                    throw new JaRegistrado(
                        'Essa movimentação já foi registrada.',
                        'ja_registrado',
                        ['movimentacao_id' => (int) $anterior['id']]
                    );
                }
            }
            throw $e;
        }
    }

    public static function dataBr(string $iso): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        return $d === false ? $iso : $d->format('d/m/Y');
    }
}
