#!/usr/bin/env bash
# Pacote de PASTA ÚNICA: sobe uma pasta só (estoque/) para o public_html.
# O código e o config.php ficam em estoque/app/, bloqueada por .htaccess.
# Menos seguro que manter o código fora do public_html (ver DEPLOY.md);
# existe para hospedagem onde só dá para subir uma pasta.
# Uso: bash tools/montar_pacote_unico.sh <pasta-de-saida>
set -euo pipefail
SAIDA="${1:?informe a pasta de saida}"
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
PKG="$SAIDA/estoque-pousada-completo"
rm -rf "$PKG" "$SAIDA/estoque-pousada-completo.zip"
mkdir -p "$PKG/estoque/app"
cp -a "$RAIZ/public/." "$PKG/estoque/"
cp -a "$RAIZ/src" "$PKG/estoque/app/"
cp "$RAIZ/config.example.php" "$PKG/estoque/app/config.php"
cp "$RAIZ/tools/diagnostico.php" "$PKG/estoque/diagnostico.php"
cat > "$PKG/estoque/app/.htaccess" <<'HT'
# Esta pasta guarda o código e a senha do banco. Ninguém acessa pelo navegador.
<IfModule mod_authz_core.c>
  Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
  Order allow,deny
  Deny from all
</IfModule>
HT
python3 -I "$RAIZ/tools/gerar_sql_unico.py" "$PKG/1-INSTALAR_BANCO_COMPLETO.sql" >/dev/null
cp "$RAIZ/tools/LEIA-ME-pasta-unica.txt" "$PKG/LEIA-ME.txt"
mkdir -p "$PKG/documentacao" "$PKG/extras"
cp "$RAIZ/DEPLOY.md" "$RAIZ/DECISOES.md" "$RAIZ/README.md" "$PKG/documentacao/"
cp "$RAIZ/docs/dicionario-de-dados.md" "$RAIZ/docs/conferencia-catalogo.md" "$RAIZ/docs/guia-do-funcionario.md" "$RAIZ/docs/guia-do-responsavel.md" "$PKG/documentacao/"
cp "$RAIZ/sql/teste_trigger_hostgator.sql" "$PKG/extras/teste_trigger_hostgator.sql"
( cd "$SAIDA" && zip -qr estoque-pousada-completo.zip estoque-pousada-completo )
echo "$SAIDA/estoque-pousada-completo.zip"
