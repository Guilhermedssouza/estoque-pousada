<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Consultas e cadastros do painel admin.
 *
 * Separado do Repositorio para a tela do funcionário não carregar nada disto.
 * Mesma regra de sempre: prepared statement em tudo, e NENHUM update ou
 * delete em `movimentacao` (o AppendOnlyTest varre este arquivo também).
 */
final class RepositorioAdmin
{
    public function __construct(private \PDO $pdo)
    {
    }

    // ----------------------------------------------------------- admin

    public function administradorPorUsuario(string $usuario): ?array
    {
        $st = $this->pdo->prepare('SELECT id, usuario, senha_hash, ativo FROM administrador WHERE usuario = :u');
        $st->execute([':u' => $usuario]);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    public function totalAdministradores(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM administrador')->fetchColumn();
    }

    public function criarAdministrador(string $usuario, string $senhaHash, string $agoraUtc): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO administrador (usuario, senha_hash, criado_em) VALUES (:u, :h, :t)'
        );
        $st->execute([':u' => $usuario, ':h' => $senhaHash, ':t' => $agoraUtc]);
        return (int) $this->pdo->lastInsertId();
    }

    public function registrarAcaoAdmin(
        int $adminId,
        string $acao,
        ?string $entidade,
        ?int $entidadeId,
        ?string $detalhes,
        string $ip,
        string $agoraUtc
    ): void {
        $st = $this->pdo->prepare(
            'INSERT INTO log_admin (administrador_id, acao, entidade, entidade_id, detalhes, ip, criado_em)
             VALUES (:a, :ac, :e, :ei, :d, :ip, :t)'
        );
        $st->execute([
            ':a'  => $adminId,
            ':ac' => $acao,
            ':e'  => $entidade,
            ':ei' => $entidadeId,
            ':d'  => $detalhes,
            ':ip' => Repositorio::ipBinario($ip),
            ':t'  => $agoraUtc,
        ]);
    }

    // ------------------------------------------------------- indicadores

    /**
     * Lotes com saldo dentro de uma faixa de validade.
     * O lote sentinela (produto sem validade) nunca entra: ele não vence.
     */
    public function lotesComSaldo(string $de, string $ate, int $limite = 200): array
    {
        $st = $this->pdo->prepare(
            'SELECT l.id AS lote_id, l.validade, p.id AS produto_id, p.nome, p.unidade_sigla,
                    c.nome AS categoria, SUM(m.quantidade) AS saldo
               FROM lote l
               JOIN movimentacao m ON m.lote_id = l.id
               JOIN produto p      ON p.id = l.produto_id
               JOIN categoria c    ON c.id = p.categoria_id
              WHERE l.validade >= :de AND l.validade <= :ate
                AND l.validade <> :sentinela
              GROUP BY l.id, l.validade, p.id, p.nome, p.unidade_sigla, c.nome
             HAVING SUM(m.quantidade) > 0
              ORDER BY l.validade ASC, p.nome ASC
              LIMIT ' . max(1, min(500, $limite))
        );
        $st->execute([':de' => $de, ':ate' => $ate, ':sentinela' => ServicoEstoque::VALIDADE_SENTINELA]);

        return array_map(static function (array $r): array {
            $r['lote_id'] = (int) $r['lote_id'];
            $r['produto_id'] = (int) $r['produto_id'];
            $r['saldo_mil'] = Quantidade::paraMilesimos((string) $r['saldo']);
            $r['saldo'] = Quantidade::paraHumano($r['saldo_mil']);
            return $r;
        }, $st->fetchAll());
    }

    /**
     * Situação de cada produto ativo: disponível, vencido e abaixo do mínimo.
     * Base das contagens do painel.
     */
    public function situacaoDosProdutos(string $hoje): array
    {
        $st = $this->pdo->prepare(
            'SELECT p.id, p.codigo, p.nome, p.unidade_sigla, p.controla_validade, p.estoque_minimo, p.ativo,
                    p.validade_max_dias, p.categoria_id, c.nome AS categoria,
                    COALESCE(d.total, 0) AS disponivel, COALESCE(v.total, 0) AS vencido
               FROM produto p
               JOIN categoria c ON c.id = p.categoria_id
               LEFT JOIN (
                     SELECT m.produto_id, SUM(m.quantidade) AS total
                       FROM movimentacao m JOIN lote l ON l.id = m.lote_id
                      WHERE l.validade >= :hoje GROUP BY m.produto_id
               ) d ON d.produto_id = p.id
               LEFT JOIN (
                     SELECT m.produto_id, SUM(m.quantidade) AS total
                       FROM movimentacao m JOIN lote l ON l.id = m.lote_id
                      WHERE l.validade < :hoje2 GROUP BY m.produto_id
               ) v ON v.produto_id = p.id
              ORDER BY c.nome, p.nome'
        );
        $st->execute([':hoje' => $hoje, ':hoje2' => $hoje]);

        return array_map(static function (array $r): array {
            $r['id'] = (int) $r['id'];
            $r['categoria_id'] = (int) $r['categoria_id'];
            $r['ativo'] = (bool) $r['ativo'];
            $r['controla_validade'] = (bool) $r['controla_validade'];
            $r['validade_max_dias'] = $r['validade_max_dias'] === null ? null : (int) $r['validade_max_dias'];
            $r['disponivel_mil'] = Quantidade::paraMilesimos((string) $r['disponivel']);
            $r['vencido_mil'] = Quantidade::paraMilesimos((string) $r['vencido']);
            $r['minimo_mil'] = $r['estoque_minimo'] === null ? null : Quantidade::paraMilesimos((string) $r['estoque_minimo']);
            $r['disponivel'] = Quantidade::paraHumano($r['disponivel_mil']);
            $r['vencido'] = Quantidade::paraHumano($r['vencido_mil']);
            $r['estoque_minimo'] = $r['minimo_mil'] === null ? null : Quantidade::paraHumano($r['minimo_mil']);
            $r['abaixo_do_minimo'] = $r['minimo_mil'] !== null && $r['disponivel_mil'] < $r['minimo_mil'];
            return $r;
        }, $st->fetchAll());
    }

    // --------------------------------------------------------- histórico

    /**
     * Histórico filtrável. Devolve [linhas, total] para paginar.
     * @param array{produto_id?:int,categoria_id?:int,funcionario_id?:int,de?:string,ate?:string,tipo?:string} $f
     */
    public function historico(array $f, int $limite, int $deslocamento): array
    {
        $onde = ['1 = 1'];
        $par = [];

        if (!empty($f['produto_id']))     { $onde[] = 'm.produto_id = :pid';      $par[':pid'] = $f['produto_id']; }
        if (!empty($f['categoria_id']))   { $onde[] = 'p.categoria_id = :cid';    $par[':cid'] = $f['categoria_id']; }
        if (!empty($f['funcionario_id'])) { $onde[] = 'm.funcionario_id = :fid';  $par[':fid'] = $f['funcionario_id']; }
        if (!empty($f['tipo']))           { $onde[] = 'm.tipo = :tipo';           $par[':tipo'] = $f['tipo']; }
        // As datas chegam em America/Sao_Paulo e viram faixa em UTC (3 horas).
        if (!empty($f['de']))             { $onde[] = 'm.criado_em >= :de';       $par[':de'] = $f['de'] . ' 03:00:00'; }
        if (!empty($f['ate']))            { $onde[] = 'm.criado_em < :ate';       $par[':ate'] = date('Y-m-d', strtotime($f['ate'] . ' +1 day')) . ' 03:00:00'; }

        $sqlOnde = implode(' AND ', $onde);

        $contagem = $this->pdo->prepare(
            "SELECT COUNT(*) FROM movimentacao m JOIN produto p ON p.id = m.produto_id WHERE {$sqlOnde}"
        );
        $contagem->execute($par);
        $total = (int) $contagem->fetchColumn();

        $st = $this->pdo->prepare(
            "SELECT m.id, m.criado_em, m.tipo, m.quantidade, m.observacao, m.estorna_id,
                    p.codigo, p.nome AS produto, p.unidade_sigla, c.nome AS categoria,
                    l.validade, f.nome AS funcionario, a.usuario AS administrador
               FROM movimentacao m
               JOIN produto p        ON p.id = m.produto_id
               JOIN categoria c      ON c.id = p.categoria_id
               JOIN lote l           ON l.id = m.lote_id
               LEFT JOIN funcionario f   ON f.id = m.funcionario_id
               LEFT JOIN administrador a ON a.id = m.administrador_id
              WHERE {$sqlOnde}
              ORDER BY m.id DESC
              LIMIT " . max(1, min(1000, $limite)) . ' OFFSET ' . max(0, $deslocamento)
        );
        $st->execute($par);

        $linhas = array_map(static function (array $r): array {
            $mil = Quantidade::paraMilesimos((string) $r['quantidade']);
            return [
                'id'           => (int) $r['id'],
                'quando'       => Relogio::paraExibicao($r['criado_em']),
                'tipo'         => $r['tipo'],
                'quantidade'   => Quantidade::paraHumano($mil, $r['unidade_sigla']),
                'quantidade_mil' => $mil,
                'unidade'      => $r['unidade_sigla'],
                'codigo'       => $r['codigo'],
                'produto'      => $r['produto'],
                'categoria'    => $r['categoria'],
                'validade'     => $r['validade'] === ServicoEstoque::VALIDADE_SENTINELA
                                    ? null
                                    : ServicoEstoque::dataBr($r['validade']),
                'responsavel'  => $r['funcionario'] ?? (($r['administrador'] ?? null) !== null ? $r['administrador'] . ' (admin)' : '-'),
                'observacao'   => $r['observacao'],
                'estorna_id'   => $r['estorna_id'] === null ? null : (int) $r['estorna_id'],
            ];
        }, $st->fetchAll());

        return [$linhas, $total];
    }

    // -------------------------------------------------------------- logs

    /** Ações do admin: cadastro, edição, baixa de vencido, exportação. */
    public function logsAdmin(int $limite, int $deslocamento): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM log_admin')->fetchColumn();

        $st = $this->pdo->prepare(
            'SELECT la.id, la.acao, la.entidade, la.entidade_id, la.detalhes, la.ip, la.criado_em,
                    a.usuario
               FROM log_admin la
               JOIN administrador a ON a.id = la.administrador_id
              ORDER BY la.id DESC
              LIMIT ' . max(1, min(500, $limite)) . ' OFFSET ' . max(0, $deslocamento)
        );
        $st->execute();

        return [array_map(static fn(array $r): array => [
            'id'        => (int) $r['id'],
            'quando'    => Relogio::paraExibicao($r['criado_em']),
            'usuario'   => $r['usuario'],
            'acao'      => $r['acao'],
            'entidade'  => $r['entidade'],
            'entidade_id' => $r['entidade_id'] === null ? null : (int) $r['entidade_id'],
            'detalhes'  => $r['detalhes'],
            'ip'        => self::ipTexto($r['ip']),
        ], $st->fetchAll()), $total];
    }

    /** Entradas no sistema, certas e erradas, de funcionário e de admin. */
    public function logsLogin(int $limite, int $deslocamento, bool $somenteFalhas = false): array
    {
        $onde = $somenteFalhas ? 'WHERE ll.sucesso = 0' : '';

        $total = (int) $this->pdo->query("SELECT COUNT(*) FROM log_login ll {$onde}")->fetchColumn();

        $st = $this->pdo->prepare(
            "SELECT ll.id, ll.papel, ll.usuario_id, ll.ip, ll.sucesso, ll.criado_em,
                    f.nome AS funcionario, a.usuario AS administrador
               FROM log_login ll
               LEFT JOIN funcionario f   ON f.id = ll.usuario_id AND ll.papel = 'funcionario'
               LEFT JOIN administrador a ON a.id = ll.usuario_id AND ll.papel = 'admin'
               {$onde}
              ORDER BY ll.id DESC
              LIMIT " . max(1, min(500, $limite)) . ' OFFSET ' . max(0, $deslocamento)
        );
        $st->execute();

        return [array_map(static fn(array $r): array => [
            'id'      => (int) $r['id'],
            'quando'  => Relogio::paraExibicao($r['criado_em']),
            'papel'   => $r['papel'],
            'quem'    => $r['funcionario'] ?? $r['administrador'] ?? 'desconhecido',
            'sucesso' => (bool) $r['sucesso'],
            'ip'      => self::ipTexto($r['ip']),
        ], $st->fetchAll()), $total];
    }

    private static function ipTexto(string $binario): string
    {
        $texto = @inet_ntop($binario);
        return $texto === false ? '?' : $texto;
    }

    // ---------------------------------------------------------- cadastro

    public function criarCategoria(string $nome): int
    {
        $st = $this->pdo->prepare('SELECT id FROM categoria WHERE nome = :n');
        $st->execute([':n' => $nome]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $this->pdo->prepare('INSERT INTO categoria (nome) VALUES (:n)')->execute([':n' => $nome]);
        return (int) $this->pdo->lastInsertId();
    }

    public function unidades(): array
    {
        $st = $this->pdo->query('SELECT sigla, nome, permite_decimal FROM unidade ORDER BY sigla');
        return array_map(static fn(array $r): array => [
            'sigla' => $r['sigla'],
            'nome' => $r['nome'],
            'permite_decimal' => (bool) $r['permite_decimal'],
        ], $st->fetchAll());
    }

    public function criarProduto(array $p, string $agoraUtc): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO produto (codigo, nome, categoria_id, unidade_sigla, controla_validade,
                                  validade_max_dias, estoque_minimo, ativo, criado_em)
             VALUES (:c, :n, :cat, :u, :cv, :vm, :em, 1, :t)'
        );
        $st->execute([
            ':c' => $p['codigo'], ':n' => $p['nome'], ':cat' => $p['categoria_id'], ':u' => $p['unidade_sigla'],
            ':cv' => $p['controla_validade'] ? 1 : 0, ':vm' => $p['validade_max_dias'],
            ':em' => $p['estoque_minimo'], ':t' => $agoraUtc,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function atualizarProduto(int $id, array $p): void
    {
        $st = $this->pdo->prepare(
            'UPDATE produto
                SET nome = :n, categoria_id = :cat, unidade_sigla = :u, controla_validade = :cv,
                    validade_max_dias = :vm, estoque_minimo = :em, ativo = :a
              WHERE id = :id'
        );
        $st->execute([
            ':n' => $p['nome'], ':cat' => $p['categoria_id'], ':u' => $p['unidade_sigla'],
            ':cv' => $p['controla_validade'] ? 1 : 0, ':vm' => $p['validade_max_dias'],
            ':em' => $p['estoque_minimo'], ':a' => $p['ativo'] ? 1 : 0, ':id' => $id,
        ]);
    }

    public function codigoEmUso(string $codigo, ?int $ignorarId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM produto WHERE codigo = :c';
        $par = [':c' => $codigo];
        if ($ignorarId !== null) {
            $sql .= ' AND id <> :i';
            $par[':i'] = $ignorarId;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($par);
        return ((int) $st->fetchColumn()) > 0;
    }

    /** Próximo código livre de 6 dígitos, para o admin não ter que inventar. */
    public function proximoCodigo(): string
    {
        $maximo = (int) $this->pdo->query(
            "SELECT COALESCE(MAX(CAST(codigo AS UNSIGNED)), 0) FROM produto WHERE codigo REGEXP '^[0-9]{6}$'"
        )->fetchColumn();
        return str_pad((string) ($maximo + 1), 6, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------ funcionários

    public function funcionarios(): array
    {
        $st = $this->pdo->query(
            'SELECT f.id, f.nome, f.ativo, f.criado_em,
                    (SELECT COUNT(*) FROM movimentacao m WHERE m.funcionario_id = f.id) AS movimentacoes
               FROM funcionario f ORDER BY f.ativo DESC, f.nome'
        );
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'nome' => $r['nome'],
            'ativo' => (bool) $r['ativo'],
            'movimentacoes' => (int) $r['movimentacoes'],
        ], $st->fetchAll());
    }

    public function criarFuncionario(string $nome, string $pinHash, string $agoraUtc): int
    {
        $st = $this->pdo->prepare('INSERT INTO funcionario (nome, pin_hash, criado_em) VALUES (:n, :h, :t)');
        $st->execute([':n' => $nome, ':h' => $pinHash, ':t' => $agoraUtc]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Funcionário NUNCA é apagado: só muda nome, PIN ou ativo, para o log continuar fazendo sentido. */
    public function atualizarFuncionario(int $id, string $nome, bool $ativo, ?string $pinHash): void
    {
        if ($pinHash === null) {
            $st = $this->pdo->prepare('UPDATE funcionario SET nome = :n, ativo = :a WHERE id = :i');
            $st->execute([':n' => $nome, ':a' => $ativo ? 1 : 0, ':i' => $id]);
            return;
        }
        $st = $this->pdo->prepare('UPDATE funcionario SET nome = :n, ativo = :a, pin_hash = :h WHERE id = :i');
        $st->execute([':n' => $nome, ':a' => $ativo ? 1 : 0, ':h' => $pinHash, ':i' => $id]);
    }

    public function nomeDeFuncionarioEmUso(string $nome, ?int $ignorarId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM funcionario WHERE nome = :n';
        $par = [':n' => $nome];
        if ($ignorarId !== null) {
            $sql .= ' AND id <> :i';
            $par[':i'] = $ignorarId;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($par);
        return ((int) $st->fetchColumn()) > 0;
    }
}
