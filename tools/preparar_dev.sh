#!/usr/bin/env bash
# Deixa o ambiente de desenvolvimento num estado conhecido e sobe o servidor.
#
# Rode ANTES dos roteiros de captura. Eles consomem o que verificam: a baixa
# do lote vencido, por exemplo, some com o lote vencido. Sem recomeçar do
# zero, a segunda execução falha por falta de dado e parece defeito.
#
# Uso: bash tools/preparar_dev.sh [porta]
set -euo pipefail

PORTA="${1:-8080}"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$RAIZ"

if ! mariadb -uroot -e 'SELECT 1' >/dev/null 2>&1; then
  echo "-> subindo o MariaDB"
  mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
  nohup mysqld_safe >/tmp/mariadb.log 2>&1 &
  for _ in $(seq 1 30); do
    mariadb -uroot -e 'SELECT 1' >/dev/null 2>&1 && break
    sleep 1
  done
fi

if [ ! -f config.php ]; then
  echo "-> criando config.php de desenvolvimento (fora do Git)"
  cat > config.php <<'PHP'
<?php
declare(strict_types=1);
return [
    'db'  => ['socket' => '/run/mysqld/mysqld.sock', 'host' => 'localhost', 'nome' => 'estoque_dev',
              'usuario' => 'root', 'senha' => '', 'charset' => 'utf8mb4'],
    'app' => ['forcar_https' => false, 'sessao_minutos' => 720],
];
PHP
fi

echo "-> recriando o banco estoque_dev"
mariadb -uroot -e "DROP DATABASE IF EXISTS estoque_dev;
                   CREATE DATABASE estoque_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

echo "-> aplicando as migrações"
for f in migrations/*.sql; do
  mariadb --default-character-set=utf8mb4 -uroot estoque_dev < "$f" >/dev/null
  echo "   $(basename "$f")"
done

echo "-> semeando"
php tools/semear_dev.php

echo "-> servidor em http://127.0.0.1:${PORTA}"
pkill -f "php -S 127.0.0.1:${PORTA}" 2>/dev/null || true
sleep 1
nohup php -S "127.0.0.1:${PORTA}" -t public >/tmp/php-server.log 2>&1 &
sleep 2
curl -sf -o /dev/null "http://127.0.0.1:${PORTA}/api/sessao.php" && echo "   no ar" || { echo "   FALHOU"; exit 1; }
