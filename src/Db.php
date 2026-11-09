<?php
declare(strict_types=1);

namespace Estoque;

/**
 * Conexão PDO. Sem credencial no código: tudo vem do config.php, que fica
 * FORA da pasta pública e fora do Git (ver config.example.php e DEPLOY.md).
 */
final class Db
{
    public static function conectar(array $cfg): \PDO
    {
        $dsn = isset($cfg['socket']) && $cfg['socket'] !== ''
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $cfg['socket'], $cfg['nome'], $cfg['charset'] ?? 'utf8mb4')
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $cfg['host'], $cfg['porta'] ?? 3306, $cfg['nome'], $cfg['charset'] ?? 'utf8mb4');

        $pdo = new \PDO($dsn, $cfg['usuario'], $cfg['senha'], [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            // false = prepared statement de verdade no servidor, não emulado.
            \PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // STRICT: o MySQL recusa dado que não cabe em vez de truncar calado.
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

        return $pdo;
    }
}
