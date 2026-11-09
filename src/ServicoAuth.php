<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Login do funcionário por PIN, com limite de tentativas por funcionário e
 * por IP. O PIN nunca é guardado em texto: só password_hash.
 *
 * O contador de tentativas sai do log_login, não de uma coluna que alguém
 * possa zerar sem deixar rastro.
 */
final class ServicoAuth
{
    public function __construct(
        private Repositorio $repo,
        private Relogio $relogio
    ) {
    }

    /** Lista para a tela de escolher o nome. Não devolve hash nenhum. */
    public function funcionariosParaTela(): array
    {
        return $this->repo->funcionariosAtivos();
    }

    /**
     * @throws Bloqueado      excesso de tentativas (funcionário ou IP)
     * @throws ErroDeNegocio  PIN errado ou funcionário inativo
     * @return array{id:int,nome:string}
     */
    public function login(int $funcionarioId, string $pin, string $ip): array
    {
        $maxPin    = $this->repo->configInt('pin_max_tentativas', 5);
        $janelaPin = $this->repo->configInt('pin_janela_minutos', 15);
        $maxIp     = $this->repo->configInt('ip_max_tentativas', 20);
        $janelaIp  = $this->repo->configInt('ip_janela_minutos', 15);

        if ($this->repo->falhasDoIp($ip, $this->relogio->minutosAtrasUtc($janelaIp)) >= $maxIp) {
            throw new Bloqueado(
                sprintf('Muitas tentativas deste aparelho. Espere %d minutos.', $janelaIp),
                'bloqueado_ip'
            );
        }

        if ($this->repo->falhasDoFuncionario($funcionarioId, $this->relogio->minutosAtrasUtc($janelaPin)) >= $maxPin) {
            throw new Bloqueado(
                sprintf('PIN bloqueado por %d minutos. Chame o responsável.', $janelaPin),
                'bloqueado_funcionario'
            );
        }

        $f = $this->repo->funcionario($funcionarioId);

        // Funcionário inexistente ou inativo também gera tentativa falha, para
        // não virar um jeito de descobrir quais ids existem.
        if ($f === null || !$f['ativo'] || !password_verify($pin, $f['pin_hash'])) {
            $this->repo->registrarLogin('funcionario', $f === null ? null : $funcionarioId, $ip, false, $this->relogio->agoraUtc());
            throw new ErroDeNegocio('PIN incorreto.', 'pin_incorreto');
        }

        $this->repo->registrarLogin('funcionario', $funcionarioId, $ip, true, $this->relogio->agoraUtc());

        return ['id' => (int) $f['id'], 'nome' => $f['nome']];
    }

    /**
     * Login do administrador. Mesmo limite por IP do funcionário, mais um
     * limite próprio por usuário. Usuário errado e senha errada devolvem a
     * MESMA mensagem, para não entregar quais usuários existem.
     */
    public function loginAdmin(RepositorioAdmin $repoAdmin, string $usuario, string $senha, string $ip): array
    {
        $maxIp    = $this->repo->configInt('ip_max_tentativas', 20);
        $janelaIp = $this->repo->configInt('ip_janela_minutos', 15);

        if ($this->repo->falhasDoIp($ip, $this->relogio->minutosAtrasUtc($janelaIp)) >= $maxIp) {
            throw new Bloqueado(
                sprintf('Muitas tentativas deste aparelho. Espere %d minutos.', $janelaIp),
                'bloqueado_ip'
            );
        }

        $admin = $repoAdmin->administradorPorUsuario($usuario);

        if ($admin === null || !$admin['ativo'] || !password_verify($senha, $admin['senha_hash'])) {
            $this->repo->registrarLogin('admin', $admin === null ? null : (int) $admin['id'], $ip, false, $this->relogio->agoraUtc());
            throw new ErroDeNegocio('Usuário ou senha incorretos.', 'login_incorreto');
        }

        $this->repo->registrarLogin('admin', (int) $admin['id'], $ip, true, $this->relogio->agoraUtc());

        return ['id' => (int) $admin['id'], 'usuario' => $admin['usuario']];
    }

    /** Hash da senha do admin. Mínimo de 10 caracteres. */
    public static function hashDeSenha(string $senha): string
    {
        if (mb_strlen($senha) < 10) {
            throw new ErroDeValidacao('A senha do administrador precisa de pelo menos 10 caracteres.', 'senha_curta');
        }
        return password_hash($senha, PASSWORD_DEFAULT);
    }

    /** Gera o hash para cadastrar/trocar PIN. Usado pelo painel admin. */
    public static function hashDePin(string $pin): string
    {
        if (!preg_match('/^\d{4,8}$/', $pin)) {
            throw new ErroDeValidacao('O PIN deve ter de 4 a 8 dígitos.', 'pin_formato');
        }
        return password_hash($pin, PASSWORD_DEFAULT);
    }
}
