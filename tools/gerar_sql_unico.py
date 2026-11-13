#!/usr/bin/env python3
"""
Junta as migrações num arquivo só, para subir de uma vez no phpMyAdmin.

Uso: python3 -I tools/gerar_sql_unico.py <saida.sql>

Não reescreve SQL nenhum: concatena os arquivos de migrations/ que já são
testados, na ordem certa. Assim o arquivo único nunca sai de sincronia com
o que a suíte de testes verifica.

Os triggers ficam por ÚLTIMO de propósito: se a hospedagem não permitir,
o erro acontece depois de todo o resto já ter sido aplicado.
"""
import re
import sys

SAIDA = sys.argv[1]

ORDEM = [
    ("001_esquema_inicial.sql",        "PARTE 1 de 5 — Tabelas"),
    ("002_config_autenticacao.sql",    "PARTE 2 de 5 — Parâmetros de PIN e validade"),
    ("005_indice_lote_validade.sql",   "PARTE 3 de 5 — Índice que mantém o painel rápido"),
    ("003_dados_catalogo_inicial.sql", "PARTE 4 de 5 — Os 195 produtos"),
    ("004_trigger_append_only.sql",    "PARTE 5 de 5 — Trava de imutabilidade (pode não ser aceita)"),
]

CABECALHO = """-- =====================================================================
--  CONTROLE DE ESTOQUE DA POUSADA — INSTALAÇÃO COMPLETA DO BANCO
-- =====================================================================
--
--  COMO RODAR
--  1. No cPanel, crie o banco e o usuário da aplicação.
--  2. Abra o phpMyAdmin e clique no NOME DO BANCO, na coluna da esquerda.
--  3. Aba "Importar" -> escolha este arquivo -> Executar.
--     (ou aba "SQL" -> cole tudo -> Executar)
--
--  Pode rodar mais de uma vez sem medo: nada é duplicado e nada é apagado.
--
--  AO TERMINAR, me mande o que apareceu. O final do arquivo mostra:
--    - a contagem de produtos, que tem que dar 195
--    - os produtos por categoria
--    - os dois triggers de proteção
--
--  SE DER ERRO NA PARTE 5 (a última), está tudo bem:
--  significa que esta hospedagem não deixa criar trigger. As partes 1 a 4
--  já terão sido aplicadas e o sistema funciona do mesmo jeito — a trava
--  passa a valer só na aplicação. Me mande o número do erro.
--  Erros esperados nesse caso: #1142 ou #1419.
--
--  NÃO cadastre produto à mão no painel antes de rodar isto: o painel
--  sugere código pelo maior existente e pode ocupar um código da planilha.
--
--  Gerado por tools/gerar_sql_unico.py a partir de migrations/.
-- =====================================================================

"""

partes = [CABECALHO]

for arquivo, titulo in ORDEM:
    with open("migrations/" + arquivo, encoding="utf-8") as f:
        conteudo = f.read()

    # Tira só o bloco de comentário do topo de cada migração, que repetiria
    # instruções de "como rodar". Os comentários do meio explicam o SQL e ficam.
    linhas = conteudo.splitlines()
    inicio = 0
    for i, linha in enumerate(linhas):
        if linha.strip() and not linha.lstrip().startswith("--"):
            inicio = i
            break
    corpo = "\n".join(linhas[inicio:]).strip()

    # SET NAMES uma vez só, no topo do arquivo final.
    corpo = re.sub(r"^SET NAMES utf8mb4;\s*", "", corpo).strip()

    partes.append(
        "\n-- =====================================================================\n"
        "-- {}\n"
        "-- (de migrations/{})\n"
        "-- =====================================================================\n\n{}\n".format(titulo, arquivo, corpo)
    )

partes.insert(1, "SET NAMES utf8mb4;\n")

rodape = """
-- =====================================================================
-- CONFERÊNCIA FINAL — me mande o resultado destas três consultas
-- =====================================================================

SELECT 'produtos (tem que dar 195)' AS conferencia, COUNT(*) AS resultado FROM produto
UNION ALL
SELECT 'categorias (tem que dar 3)', COUNT(*) FROM categoria
UNION ALL
SELECT 'movimentacoes (tem que dar 0)', COUNT(*) FROM movimentacao
UNION ALL
SELECT 'triggers de protecao (tem que dar 2)', COUNT(*)
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'movimentacao';

SELECT c.nome AS categoria, COUNT(*) AS produtos
  FROM produto p JOIN categoria c ON c.id = p.categoria_id
 GROUP BY c.nome ORDER BY c.nome;

SELECT VERSION() AS versao_do_banco;
"""
partes.append(rodape)

with open(SAIDA, "w", encoding="utf-8") as f:
    f.write("\n".join(partes))

import os
print("gerado: %s (%.0f KB, %d linhas)" % (SAIDA, os.path.getsize(SAIDA) / 1024, sum(1 for _ in open(SAIDA, encoding="utf-8"))))
