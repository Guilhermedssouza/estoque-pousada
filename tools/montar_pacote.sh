#!/usr/bin/env bash
# Monta o zip para subir na hospedagem, já separado nas pastas certas.
# Uso: bash tools/montar_pacote.sh <pasta-de-saida>
# Não inclui config.php (credenciais), dados/, testes nem ferramentas de dev.
set -euo pipefail
SAIDA="${1:?informe a pasta de saida}"
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
PKG="$SAIDA/estoque-pousada-hostgator"
rm -rf "$PKG" "$SAIDA/estoque-pousada-hostgator.zip"
mkdir -p "$PKG/estoque_app" "$PKG/public_html/estoque"
cp -a "$RAIZ/src" "$PKG/estoque_app/"
cp "$RAIZ/config.example.php" "$PKG/estoque_app/"
cp -a "$RAIZ/public/." "$PKG/public_html/estoque/"
cp "$RAIZ/tools/diagnostico.php" "$PKG/public_html/estoque/diagnostico.php"
python3 -I "$RAIZ/tools/gerar_sql_unico.py" "$PKG/1-INSTALAR_BANCO_COMPLETO.sql" >/dev/null
cp "$RAIZ/DEPLOY.md" "$RAIZ/docs/guia-do-funcionario.md" "$RAIZ/docs/guia-do-responsavel.md" "$PKG/"
cp "$RAIZ/tools/LEIA-ME-pacote.txt" "$PKG/LEIA-ME.txt"
( cd "$SAIDA" && zip -qr estoque-pousada-hostgator.zip estoque-pousada-hostgator )
echo "$SAIDA/estoque-pousada-hostgator.zip"
