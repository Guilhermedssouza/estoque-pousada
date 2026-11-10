<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Todo acesso ao banco passa por aqui, sempre com prepared statement.
 *
 * REGRA FIXA: esta classe não contém UPDATE nem DELETE em `movimentacao`.
 * A tabela é append-only. Erro se corrige com movimentação contrária.
 * Existe um teste (AppendOnlyTest) que lê este arquivo e falha se alguém
 * escrever um UPDATE ou DELETE nessa tabela aqui dentro.
 */
final class Repositorio
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function pdo(): \PDO
    {
        return $this->pdo;
    }

    // ------------------------------------------------------------- config

    public function config(string $chave, string $padrao): string
    {
        $st = $this->pdo->prepare('SELECT valor FROM config WHERE chave = :c');
        $st->execute([':c' => $chave]);
        $v = $st->fetchColumn();
        return $v === false ? $padrao : (string) $v;
    }

    public function configInt(string $chave, int $padrao): int
    {
        return (int) $this->config($chave, (string) $padrao);
    }

    // -------------------------------------------------------- funcionários

    /** @return array<int,array{id:int,nome:string}> */
    public function funcionariosAtivos(): array
    {
        $st = $this->pdo->query('SELECT id, nome FROM funcionario WHERE ativo = 1 ORDER BY nome');
        return array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'nome' => $r['nome']],
            $st->fetchAll()
        );
    }

    public function funcionario(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT id, nome, pin_hash, ativo FROM funcionario WHERE id = :i');
        $st->execute([':i' => $id]);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    // ------------------------------------------------------------ produtos

    public function produto(int $id): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT p.id, p.codigo, p.nome, p.categoria_id, p.unidade_sigla, p.controla_validade,
                    p.validade_max_dias, p.estoque_minimo, p.ativo, u.permite_decimal, c.nome AS categoria
               FROM produto p
               JOIN unidade u   ON u.sigla = p.unidade_sigla
               JOIN categoria c ON c.id = p.categoria_id
              WHERE p.id = :i'
        );
        $st->execute([':i' => $id]);
        $r = $st->fetch();
        if ($r === false) {
            return null;
        }
        $r['id'] = (int) $r['id'];
        $r['controla_validade'] = (bool) $r['controla_validade'];
        $r['permite_decimal'] = (bool) $r['permite_decimal'];
        $r['ativo'] = (bool) $r['ativo'];
        $r['validade_max_dias'] = $r['validade_max_dias'] === null ? null : (int) $r['validade_max_dias'];
        return $r;
    }

    /**
     * Busca por nome, com filtro opcional de categoria. LIKE com escape.
     *
     * Já traz o saldo disponível e o vencido de cada produto: a lista mostra
     * o número direto, sem o funcionário ter que abrir produto por produto.
     */
    public function buscarProdutos(?string $busca, ?int $categoriaId, string $hoje, int $limite = 50): array
    {
        $sql = 'SELECT p.id, p.codigo, p.nome, p.unidade_sigla, p.controla_validade, c.nome AS categoria,
                       COALESCE(d.total, 0) AS disponivel, COALESCE(v.total, 0) AS vencido
                  FROM produto p
                  JOIN categoria c ON c.id = p.categoria_id
                  LEFT JOIN (
                        SELECT m.produto_id, SUM(m.quantidade) AS total
                          FROM movimentacao m
                          JOIN lote l ON l.id = m.lote_id
                         WHERE l.validade >= :hoje
                         GROUP BY m.produto_id
                  ) d ON d.produto_id = p.id
                  LEFT JOIN (
                        SELECT m.produto_id, SUM(m.quantidade) AS total
                          FROM movimentacao m
                          JOIN lote l ON l.id = m.lote_id
                         WHERE l.validade < :hoje2
                         GROUP BY m.produto_id
                  ) v ON v.produto_id = p.id
                 WHERE p.ativo = 1';
        $par = [':hoje' => $hoje, ':hoje2' => $hoje];
        if ($busca !== null && trim($busca) !== '') {
            $sql .= ' AND p.nome LIKE :b ESCAPE \'!\'';
            $escapado = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($busca));
            $par[':b'] = '%' . $escapado . '%';
        }
        if ($categoriaId !== null) {
            $sql .= ' AND p.categoria_id = :c';
            $par[':c'] = $categoriaId;
        }
        // Pede um a mais que o limite: se vier, a lista foi cortada e a tela
        // avisa. Sem isso o funcionário acha que o produto sumiu do sistema.
        $maximo = max(1, min(200, $limite));
        $sql .= ' ORDER BY p.nome LIMIT ' . ($maximo + 1);

        $st = $this->pdo->prepare($sql);
        $st->execute($par);
        $linhas = $st->fetchAll();
        $cortou = count($linhas) > $maximo;
        if ($cortou) {
            array_pop($linhas);
        }

        $produtos = array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['controla_validade'] = (bool) $r['controla_validade'];
            $r['disponivel_mil'] = Quantidade::paraMilesimos((string) $r['disponivel']);
            $r['vencido_mil'] = Quantidade::paraMilesimos((string) $r['vencido']);
            $r['disponivel'] = Quantidade::paraHumano($r['disponivel_mil']);
            $r['vencido'] = Quantidade::paraHumano($r['vencido_mil']);
            return $r;
        }, $linhas);

        return ['produtos' => $produtos, 'cortou' => $cortou, 'limite' => $maximo];
    }

    public function categorias(): array
    {
        $st = $this->pdo->query('SELECT id, nome FROM categoria WHERE ativo = 1 ORDER BY nome');
        return array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'nome' => $r['nome']],
            $st->fetchAll()
        );
    }

    // --------------------------------------------------------------- lotes

    /**
     * Trava os lotes do produto até o fim da transação.
     *
     * Sem isto, dois celulares dando saída do mesmo produto no mesmo instante
     * leem o mesmo saldo e os dois passam, deixando o saldo negativo.
     * As linhas de `lote` nunca mudam: servem só de âncora do bloqueio.
     */
    public function bloquearLotes(int $produtoId): void
    {
        $st = $this->pdo->prepare('SELECT id FROM lote WHERE produto_id = :p ORDER BY validade, id FOR UPDATE');
        $st->execute([':p' => $produtoId]);
        $st->fetchAll();
    }

    /** Lotes NÃO vencidos com saldo, na ordem do PEPS: vence antes, sai antes. */
    public function lotesDisponiveisPeps(int $produtoId, string $hoje): array
    {
        return $this->lotes($produtoId, $hoje, '>=', 'ASC');
    }

    /** Lotes VENCIDOS com saldo. Só saem por Descarte por vencimento. */
    public function lotesVencidos(int $produtoId, string $hoje): array
    {
        return $this->lotes($produtoId, $hoje, '<', 'ASC');
    }

    private function lotes(int $produtoId, string $hoje, string $comparador, string $ordem): array
    {
        $st = $this->pdo->prepare(
            "SELECT l.id, l.validade, SUM(m.quantidade) AS saldo
               FROM lote l
               JOIN movimentacao m ON m.lote_id = l.id
              WHERE l.produto_id = :p
                AND l.validade {$comparador} :hoje
              GROUP BY l.id, l.validade
             HAVING SUM(m.quantidade) > 0
              ORDER BY l.validade {$ordem}, l.id {$ordem}"
        );
        $st->execute([':p' => $produtoId, ':hoje' => $hoje]);

        return array_map(static fn(array $r): array => [
            'id'         => (int) $r['id'],
            'validade'   => $r['validade'],
            'saldo_mil'  => Quantidade::paraMilesimos((string) $r['saldo']),
        ], $st->fetchAll());
    }

    /** Saldo total do produto em milésimos, incluindo lotes vencidos. */
    public function saldoProdutoMil(int $produtoId): int
    {
        $st = $this->pdo->prepare('SELECT COALESCE(SUM(quantidade), 0) FROM movimentacao WHERE produto_id = :p');
        $st->execute([':p' => $produtoId]);
        return Quantidade::paraMilesimos((string) $st->fetchColumn());
    }

    /**
     * Devolve o lote de (produto, validade), criando se não existir.
     * Em corrida, o UNIQUE dispara 1062 e a gente relê. Em InnoDB o erro de
     * chave duplicada aborta só o comando, não a transação inteira.
     */
    public function obterOuCriarLote(int $produtoId, string $validade, string $agoraUtc): int
    {
        $buscar = $this->pdo->prepare('SELECT id FROM lote WHERE produto_id = :p AND validade = :v');
        $buscar->execute([':p' => $produtoId, ':v' => $validade]);
        $id = $buscar->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        try {
            $st = $this->pdo->prepare('INSERT INTO lote (produto_id, validade, criado_em) VALUES (:p, :v, :t)');
            $st->execute([':p' => $produtoId, ':v' => $validade, ':t' => $agoraUtc]);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $buscar->execute([':p' => $produtoId, ':v' => $validade]);
            return (int) $buscar->fetchColumn();
        }
    }

    // -------------------------------------------------------- movimentação

    /** INSERT apenas. Nunca UPDATE, nunca DELETE. */
    public function inserirMovimentacao(
        int $produtoId,
        int $loteId,
        string $tipo,
        int $quantidadeMil,
        ?int $funcionarioId,
        ?int $administradorId,
        string $agoraUtc,
        ?string $observacao = null,
        ?int $estornaId = null,
        ?string $chaveIdempotencia = null
    ): int {
        $st = $this->pdo->prepare(
            'INSERT INTO movimentacao
                (produto_id, lote_id, tipo, quantidade, funcionario_id, administrador_id,
                 criado_em, observacao, estorna_id, chave_idempotencia)
             VALUES (:p, :l, :t, :q, :f, :a, :dt, :o, :e, :k)'
        );
        $st->execute([
            ':p'  => $produtoId,
            ':l'  => $loteId,
            ':t'  => $tipo,
            ':q'  => Quantidade::paraTexto($quantidadeMil),
            ':f'  => $funcionarioId,
            ':a'  => $administradorId,
            ':dt' => $agoraUtc,
            ':o'  => $observacao,
            ':e'  => $estornaId,
            ':k'  => $chaveIdempotencia,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function movimentacaoPorChave(string $chave): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT id, produto_id, lote_id, tipo, quantidade, criado_em
               FROM movimentacao WHERE chave_idempotencia = :k'
        );
        $st->execute([':k' => $chave]);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    // ----------------------------------------------------------- log login

    public function registrarLogin(string $papel, ?int $usuarioId, string $ip, bool $sucesso, string $agoraUtc): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO log_login (papel, usuario_id, ip, sucesso, criado_em)
             VALUES (:p, :u, :ip, :s, :t)'
        );
        $st->execute([
            ':p'  => $papel,
            ':u'  => $usuarioId,
            ':ip' => self::ipBinario($ip),
            ':s'  => $sucesso ? 1 : 0,
            ':t'  => $agoraUtc,
        ]);
    }

    /**
     * Falhas que ainda contam: dentro da janela E depois do último acerto.
     * Um login certo zera o contador, senão o funcionário ficaria preso por
     * erros de ontem.
     */
    public function falhasDoFuncionario(int $funcionarioId, string $desdeUtc): int
    {
        $st = $this->pdo->prepare(
            'SELECT COUNT(*) FROM log_login
              WHERE papel = \'funcionario\' AND usuario_id = :u AND sucesso = 0
                AND criado_em >= :desde
                AND criado_em > COALESCE((
                      SELECT MAX(criado_em) FROM log_login
                       WHERE papel = \'funcionario\' AND usuario_id = :u2 AND sucesso = 1
                    ), \'1000-01-01 00:00:00\')'
        );
        $st->execute([':u' => $funcionarioId, ':u2' => $funcionarioId, ':desde' => $desdeUtc]);
        return (int) $st->fetchColumn();
    }

    public function falhasDoIp(string $ip, string $desdeUtc): int
    {
        $st = $this->pdo->prepare(
            'SELECT COUNT(*) FROM log_login WHERE ip = :ip AND sucesso = 0 AND criado_em >= :desde'
        );
        $st->execute([':ip' => self::ipBinario($ip), ':desde' => $desdeUtc]);
        return (int) $st->fetchColumn();
    }

    public static function ipBinario(string $ip): string
    {
        $bin = @inet_pton($ip);
        return $bin === false ? inet_pton('0.0.0.0') : $bin;
    }
}
