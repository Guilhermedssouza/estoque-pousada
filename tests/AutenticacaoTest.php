<?php
declare(strict_types=1);

use Estoque\Bloqueado;
use Estoque\ErroDeNegocio;
use Estoque\ErroDeValidacao;
use Estoque\Relogio;
use Estoque\ServicoAuth;

/** Login por PIN e limite de tentativas por funcionário e por IP. */
final class AutenticacaoTest extends BaseDeTeste
{
    private const IP = '201.17.0.9';

    /** ServicoAuth com o relógio parado num instante, para simular o tempo passando. */
    private function authEm(string $instanteUtc): ServicoAuth
    {
        return new ServicoAuth($this->repo, new Relogio($instanteUtc));
    }

    private function falhar(ServicoAuth $auth, int $funcionarioId, string $ip = self::IP): void
    {
        try {
            $auth->login($funcionarioId, '0000', $ip);
            $this->fail('PIN errado deveria falhar.');
        } catch (ErroDeNegocio) {
        }
    }

    public function testLoginComPinCorreto(): void
    {
        $f = $this->auth->login($this->funcionarioId, '1234', self::IP);
        $this->assertSame($this->funcionarioId, $f['id']);
        $this->assertSame('Maria', $f['nome']);
    }

    public function testPinErradoNaoEntra(): void
    {
        try {
            $this->auth->login($this->funcionarioId, '9999', self::IP);
            $this->fail('PIN errado não pode entrar.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('pin_incorreto', $e->codigo());
        }
    }

    public function testFuncionarioInativoNaoEntraEMensagemNaoEntregaOMotivo(): void
    {
        $id = $this->criarFuncionario('Demitido', '4321', ativo: false);

        try {
            $this->auth->login($id, '4321', self::IP);
            $this->fail('Funcionário inativo não pode entrar.');
        } catch (ErroDeNegocio $e) {
            $this->assertSame('pin_incorreto', $e->codigo());
            $this->assertStringNotContainsString('inativo', mb_strtolower($e->getMessage()));
        }
    }

    public function testBloqueiaDepoisDeCincoPinsErrados(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), $this->funcionarioId);
        }

        try {
            // Mesmo com o PIN certo, está bloqueado.
            $this->authEm('2026-11-09 17:05:00')->login($this->funcionarioId, '1234', self::IP);
            $this->fail('Deveria estar bloqueado após 5 falhas.');
        } catch (Bloqueado $e) {
            $this->assertSame('bloqueado_funcionario', $e->codigo());
            $this->assertStringContainsString('15 minutos', $e->getMessage());
        }
    }

    public function testQuatroFalhasAindaDeixamEntrar(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), $this->funcionarioId);
        }

        $f = $this->authEm('2026-11-09 17:05:00')->login($this->funcionarioId, '1234', self::IP);
        $this->assertSame($this->funcionarioId, $f['id']);
    }

    public function testBloqueioAcabaQuandoAJanelaPassa(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), $this->funcionarioId);
        }

        // 16 minutos depois da última falha: fora da janela de 15 minutos.
        $f = $this->authEm('2026-11-09 17:21:00')->login($this->funcionarioId, '1234', self::IP);
        $this->assertSame($this->funcionarioId, $f['id']);
    }

    public function testLoginCertoZeraOContadorDeFalhas(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), $this->funcionarioId);
        }
        $this->authEm('2026-11-09 17:05:00')->login($this->funcionarioId, '1234', self::IP);

        // Depois do acerto, 4 novas falhas ainda não bloqueiam.
        for ($i = 6; $i < 10; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), $this->funcionarioId);
        }

        $f = $this->authEm('2026-11-09 17:10:00')->login($this->funcionarioId, '1234', self::IP);
        $this->assertSame($this->funcionarioId, $f['id']);
    }

    public function testBloqueioPorIpAtingeAteOutroFuncionario(): void
    {
        self::$pdo->exec("UPDATE config SET valor = '3' WHERE chave = 'ip_max_tentativas'");
        $outro = $this->criarFuncionario('João', '5678');

        // Três tentativas do mesmo aparelho, em ids diferentes.
        for ($i = 0; $i < 3; $i++) {
            $this->falhar($this->authEm(sprintf('2026-11-09 17:0%d:00', $i)), 999000 + $i);
        }

        try {
            $this->authEm('2026-11-09 17:04:00')->login($outro, '5678', self::IP);
            $this->fail('O IP deveria estar bloqueado.');
        } catch (Bloqueado $e) {
            $this->assertSame('bloqueado_ip', $e->codigo());
        }

        // Outro aparelho continua entrando normalmente.
        $f = $this->authEm('2026-11-09 17:04:00')->login($outro, '5678', '200.1.2.3');
        $this->assertSame($outro, $f['id']);
    }

    public function testTentativaEmFuncionarioInexistenteContaParaOIp(): void
    {
        $antes = $this->repo->falhasDoIp(self::IP, '2026-11-09 16:00:00');
        $this->falhar($this->auth, 987654);
        $this->assertSame($antes + 1, $this->repo->falhasDoIp(self::IP, '2026-11-09 16:00:00'));
    }

    public function testHashDePinRecusaFormatoRuimEGuardaSomenteHash(): void
    {
        foreach (['12', '12345678901', 'abcd', ''] as $ruim) {
            try {
                ServicoAuth::hashDePin($ruim);
                $this->fail("PIN '{$ruim}' deveria ser recusado.");
            } catch (ErroDeValidacao $e) {
                $this->assertSame('pin_formato', $e->codigo());
            }
        }

        $hash = ServicoAuth::hashDePin('4821');
        $this->assertStringNotContainsString('4821', $hash);
        $this->assertTrue(password_verify('4821', $hash));
    }

    public function testTodaTentativaFicaNoLog(): void
    {
        $this->falhar($this->auth, $this->funcionarioId);
        $this->auth->login($this->funcionarioId, '1234', self::IP);

        $st = self::$pdo->prepare('SELECT sucesso FROM log_login WHERE usuario_id = :u ORDER BY id');
        $st->execute([':u' => $this->funcionarioId]);
        $this->assertSame(['0', '1'], array_map('strval', array_column($st->fetchAll(), 'sucesso')));
    }
}
