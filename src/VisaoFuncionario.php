<?php
/**
 * O que o FUNCIONÁRIO pode ver. Só o administrador vê quantidades de estoque.
 *
 * Lista branca: cada método copia campo por campo o que pode sair. Campo novo
 * que surgir no serviço NÃO chega ao celular sem alguém incluí-lo aqui.
 */
declare(strict_types=1);

namespace Estoque;

final class VisaoFuncionario
{
    public const MENSAGEM_RECUSA = 'Não foi possível registrar essa saída. Avise o responsável.';

    /** Resultado de Repositorio::buscarProdutos(). */
    public static function produtos(array $resultado): array
    {
        return array_map(static fn(array $p): array => [
            'id'            => $p['id'],
            'nome'          => $p['nome'],
            'unidade_sigla' => $p['unidade_sigla'],
            'categoria'     => $p['categoria'],
            'tem_vencido'   => $p['vencido_mil'] > 0,
        ], $resultado['produtos']);
    }

    /** Resultado de ServicoEstoque::situacao(). */
    public static function situacao(array $s): array
    {
        $p = $s['produto'];
        return [
            'produto' => [
                'id'                => $p['id'],
                'nome'              => $p['nome'],
                'unidade'           => $p['unidade'],
                'permite_decimal'   => $p['permite_decimal'],
                'controla_validade' => $p['controla_validade'],
                'categoria'         => $p['categoria'],
            ],
            'tem_vencido' => $s['lotes_vencidos'] !== [],
        ];
    }

    /** Resultado de registrarEntrada/registrarSaida: só o que o próprio funcionário digitou. */
    public static function movimentacao(array $m): array
    {
        return [
            'quantidade'  => $m['quantidade'] ?? null,
            'tem_vencido' => (bool) ($m['tem_vencido'] ?? false),
        ];
    }
}
