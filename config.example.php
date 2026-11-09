<?php
/**
 * MODELO de configuração. Copie para config.php, preencha e deixe o
 * config.php FORA da pasta pública (ver DEPLOY.md).
 *
 * Este arquivo de exemplo vai para o Git. O config.php NÃO vai (.gitignore).
 * Nunca escreva senha de verdade aqui.
 */
declare(strict_types=1);

return [
    'db' => [
        'host'    => 'localhost',
        'porta'   => 3306,
        'nome'    => 'SEUUSUARIO_estoque',
        // Usuário exclusivo da aplicação, só com SELECT e INSERT nas tabelas
        // de movimentação. Não use o usuário dono do banco.
        'usuario' => 'SEUUSUARIO_estoqueapp',
        'senha'   => 'TROQUE_POR_UMA_SENHA_LONGA',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'forcar_https'   => true,
        'sessao_minutos' => 720,
    ],
];
