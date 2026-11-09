<?php
/**
 * Autoloader do projeto. Sem Composer: a HostGator compartilhada não tem
 * SSH, e subir vendor/ por FTP é mais frágil do que 15 linhas de autoload.
 * Namespace Estoque\Foo  ->  src/Foo.php
 */
declare(strict_types=1);

// Erros.php declara várias classes pequenas num arquivo só, então o
// autoload por nome não as acha. Carregado de uma vez.
require_once __DIR__ . '/Erros.php';

spl_autoload_register(static function (string $classe): void {
    $prefixo = 'Estoque\\';
    if (!str_starts_with($classe, $prefixo)) {
        return;
    }
    $relativo = str_replace('\\', '/', substr($classe, strlen($prefixo)));
    $arquivo = __DIR__ . '/' . $relativo . '.php';
    if (is_file($arquivo)) {
        require_once $arquivo;
    }
});
