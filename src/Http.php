<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Cola entre o navegador e os serviços: sessão segura, CSRF, JSON.
 */
final class Http
{
    /** Inicia a sessão com cookie travado. Chamar antes de qualquer saída. */
    public static function iniciarSessao(array $cfg): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = self::ehHttps();

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,   // JavaScript não lê o cookie
            'secure'   => $https, // só trafega em HTTPS
            'samesite' => 'Strict',
        ]);
        session_name('ESTOQUEPOUSADA');

        $minutos = (int) ($cfg['app']['sessao_minutos'] ?? 720);

        // Hospedagem compartilhada costuma apagar os arquivos de sessão da
        // pasta padrão depois de ~24 minutos parado, não importa o que o
        // app configure: o responsável via "Sessão expirada" sem ter passado
        // o tempo. Guardar as sessões numa pasta própria (bloqueada pelo
        // .htaccess da pasta do app) e alinhar o prazo resolve isso.
        ini_set('session.gc_maxlifetime', (string) ($minutos * 60));
        $pasta = (string) ($cfg['app']['pasta_sessoes'] ?? '');
        if ($pasta !== '') {
            if (!is_dir($pasta)) {
                @mkdir($pasta, 0700, true);
            }
            if (is_dir($pasta) && is_writable($pasta)) {
                session_save_path($pasta);
            }
        }

        session_start();

        if (isset($_SESSION['ultimo_acesso']) && (time() - (int) $_SESSION['ultimo_acesso']) > $minutos * 60) {
            self::encerrarSessao();
            session_start();
        }
        $_SESSION['ultimo_acesso'] = time();
    }

    public static function encerrarSessao(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function ehHttps(): bool
    {
        if (($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        // cPanel/CloudLinux costuma terminar o TLS num proxy à frente do PHP.
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /** Redireciona para HTTPS. Chamar no topo de toda página pública. */
    public static function exigirHttps(array $cfg): void
    {
        if (!($cfg['app']['forcar_https'] ?? true) || self::ehHttps()) {
            return;
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if ($host === '') {
            return;
        }
        header('Location: https://' . $host . $uri, true, 301);
        exit;
    }

    public static function cabecalhosDeSeguranca(): void
    {
        // O PHP anuncia a versão exata em X-Powered-By. Saber que o servidor
        // roda "PHP 8.3.6" entrega de graça quais falhas conhecidas tentar.
        // Não impede ataque nenhum sozinho, mas não há motivo para entregar.
        header_remove('X-Powered-By');

        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        if (self::ehHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf'];
    }

    public static function exigirCsrf(): void
    {
        $enviado = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $guardado = (string) ($_SESSION['csrf'] ?? '');
        if ($guardado === '' || $enviado === '' || !hash_equals($guardado, $enviado)) {
            self::json(['ok' => false, 'codigo' => 'csrf', 'erro' => 'Sessão expirada. Entre de novo.'], 419);
        }
    }

    public static function exigirMetodo(string $metodo): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $metodo) {
            self::json(['ok' => false, 'codigo' => 'metodo', 'erro' => 'Método não permitido.'], 405);
        }
    }

    /** @return array{id:int,nome:string} */
    public static function exigirFuncionario(): array
    {
        if (empty($_SESSION['funcionario_id'])) {
            self::json(['ok' => false, 'codigo' => 'sem_sessao', 'erro' => 'Entre com seu nome e PIN.'], 401);
        }
        return ['id' => (int) $_SESSION['funcionario_id'], 'nome' => (string) $_SESSION['funcionario_nome']];
    }

    /** @return array{id:int,usuario:string} */
    public static function exigirAdmin(): array
    {
        if (empty($_SESSION['admin_id'])) {
            self::json(['ok' => false, 'codigo' => 'sem_sessao', 'erro' => 'Entre com usuário e senha.'], 401);
        }
        return ['id' => (int) $_SESSION['admin_id'], 'usuario' => (string) $_SESSION['admin_usuario']];
    }

    /** Corpo JSON do POST. Não aceita form-urlencoded, para reduzir CSRF. */
    public static function corpoJson(): array
    {
        $bruto = file_get_contents('php://input');
        if ($bruto === false || $bruto === '') {
            return [];
        }
        $dados = json_decode($bruto, true);
        if (!is_array($dados)) {
            self::json(['ok' => false, 'codigo' => 'json', 'erro' => 'Requisição inválida.'], 400);
        }
        return $dados;
    }

    public static function texto(array $dados, string $campo, int $maximo = 500): string
    {
        $v = $dados[$campo] ?? '';
        if (!is_string($v) && !is_int($v) && !is_float($v)) {
            throw new ErroDeValidacao(sprintf('Campo "%s" inválido.', $campo), 'campo_invalido');
        }
        $v = trim((string) $v);
        if (mb_strlen($v) > $maximo) {
            throw new ErroDeValidacao(sprintf('Campo "%s" é longo demais.', $campo), 'campo_longo');
        }
        return $v;
    }

    public static function inteiro(array $dados, string $campo): int
    {
        $v = filter_var($dados[$campo] ?? null, FILTER_VALIDATE_INT);
        if ($v === false) {
            throw new ErroDeValidacao(sprintf('Campo "%s" precisa ser um número.', $campo), 'campo_invalido');
        }
        return $v;
    }

    public static function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public static function json(array $dados, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Envelopa o endpoint: erro previsto vira mensagem para o funcionário,
     * erro inesperado vira mensagem genérica (o detalhe vai para o log do
     * servidor, nunca para a tela).
     */
    public static function executar(callable $acao): never
    {
        try {
            self::json(['ok' => true] + $acao());
        } catch (PrecisaConfirmar $e) {
            self::json(['ok' => false, 'confirmar' => true, 'codigo' => $e->codigo(), 'erro' => $e->getMessage()] + $e->extra(), 409);
        } catch (JaRegistrado $e) {
            self::json(['ok' => true, 'repetido' => true, 'codigo' => $e->codigo(), 'aviso' => $e->getMessage()] + $e->extra());
        } catch (Bloqueado $e) {
            self::json(['ok' => false, 'codigo' => $e->codigo(), 'erro' => $e->getMessage()], 429);
        } catch (ErroDeNegocio $e) {
            self::json(['ok' => false, 'codigo' => $e->codigo(), 'erro' => $e->getMessage()] + $e->extra(), 422);
        } catch (\Throwable $e) {
            error_log('[estoque] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            self::json(['ok' => false, 'codigo' => 'interno', 'erro' => 'Erro no servidor. Tente de novo ou chame o responsável.'], 500);
        }
    }
}
