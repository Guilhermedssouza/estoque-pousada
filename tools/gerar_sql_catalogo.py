#!/usr/bin/env python3
"""
Gera a migração 003: o catálogo de produtos, a partir da planilha de origem.

Uso: python3 -I tools/gerar_sql_catalogo.py <planilha.xlsx> <saida.sql> <relatorio.md>

O que entra: APENAS o catálogo (categorias e produtos). Nenhum estoque.
O estoque nasce da contagem física do dia da virada, lote por lote, pela
tela do funcionário ou pelo painel. Isso é decisão do projeto, não atalho.

As unidades vêm da planilha como estão. Em 144 dos 189 produtos a planilha
diz "UN" só porque a contagem no papel trazia um número solto, sem unidade
escrita. Isso NÃO é evidência. Por isso o relatório lista o que precisa de
conferência, e a correção é feita no painel, produto por produto.

A planilha é lida uma vez e nunca mais. Depois disso, o banco é a verdade.
"""
import re
import sys
import unicodedata

import openpyxl

PLANILHA, SAIDA_SQL, SAIDA_RELATORIO = sys.argv[1:4]

# Itens de limpeza que só existem no PDF LIMPEZA-COZINHA-19-05.pdf,
# fora do catálogo da planilha. Códigos lidos do próprio PDF.
LIMPEZA = [
    ("000223", "Alcool 1l", "UN"),
    ("000234", "Bombril", "UN"),
    ("000112", "Detergente", "UN"),
    ("000249", "Esponja", "UN"),
    ("000225", "Perfex - pacote c/ 5 unidades", "PCT"),
    ("000240", "Sabao em pedra", "UN"),
]

# Não perecíveis: não pedem data de vencimento na entrada.
SEM_VALIDADE = [
    "embalagem", "sacos", "guardanapo", "copo para cafe", "filtro cafe",
    "fosforo", "papel aluminio", "papel manteiga", "papel plastico", "papel toalha",
]

# Pares com nome parecido, para o dono decidir se são o mesmo produto.
DUPLICADOS_SUSPEITOS = [("000332", "000037"), ("000308", "000029")]

# Sem unidade escrita à mão no PDF e com peso variável: UN é chute.
PRECISA_CONFERIR_UNIDADE = {
    "Abacaxi", "Alface", "Alho", "Banana", "Batata doce", "Cebola", "Cenoura",
    "Chuchu", "Couve", "Kiwi", "Laranja", "Limao", "Limao siciliano", "Maca",
    "Mamao", "Melao", "Morango", "Pimentao", "Salsinha", "Tomate", "Uva",
    "Presunto", "Queijo minas", "Queijo mussarela 1/2", "Ricota", "Salmao", "Tilapia",
}

FRACAO = re.compile(r"meio|1/2|\+|aberto|verificar|rodape|\bcom \d", re.I)


def sem_acento(s):
    return "".join(c for c in unicodedata.normalize("NFD", s or "") if unicodedata.category(c) != "Mn").lower()


def escapar(s):
    return s.replace("\\", "\\\\").replace("'", "''")


def controla_validade(nome, categoria=""):
    """
    0 = não pede data de vencimento na entrada.

    Toda a categoria LIMPEZA entra como sem validade: o CLAUDE.md cita sabão
    e detergente como exemplo disso. Produto de limpeza tem validade impressa,
    mas é de anos, e obrigar o funcionário a digitar a data de um sabão em
    pedra só gera data inventada.
    """
    if categoria.strip().upper() == "LIMPEZA":
        return 0
    n = sem_acento(nome)
    return 0 if any(k in n for k in SEM_VALIDADE) else 1


# ------------------------------------------------------------------ leitura

wb = openpyxl.load_workbook(PLANILHA, data_only=True)
linhas = [r for r in wb["Produtos"].iter_rows(min_row=3, values_only=True) if r[0] not in (None, "")]

produtos = []
for r in linhas:
    produtos.append({
        "codigo": str(r[0]),
        "nome": (r[2] or "").strip(),
        "unidade": (r[3] or "UN").strip(),
        "categoria": (r[7] or "").strip(),
        "obs": (r[11] or "").replace("\n", " ").strip(),
        "origem": "planilha",
    })

for codigo, nome, unidade in LIMPEZA:
    produtos.append({
        "codigo": codigo, "nome": nome, "unidade": unidade,
        "categoria": "LIMPEZA", "obs": "", "origem": "PDF de limpeza",
    })

codigos = [p["codigo"] for p in produtos]
repetidos = sorted({c for c in codigos if codigos.count(c) > 1})
if repetidos:
    sys.exit("Códigos repetidos entre planilha e PDF: " + ", ".join(repetidos))

for p in produtos:
    if not re.fullmatch(r"\d{6}", p["codigo"]):
        sys.exit("Código fora do padrão de 6 dígitos: " + p["codigo"])
    if not p["nome"]:
        sys.exit("Produto sem nome, código " + p["codigo"])

categorias = sorted({p["categoria"] for p in produtos})
produtos.sort(key=lambda p: (p["categoria"], sem_acento(p["nome"])))

# ---------------------------------------------------------------- SQL

sql = []
sql.append("-- =====================================================================")
sql.append("-- 003_dados_catalogo_inicial.sql")
sql.append("-- Catálogo de produtos da pousada. Gerado por tools/gerar_sql_catalogo.py")
sql.append("-- a partir de dados/Controle_Estoque_Pousada_CORRIGIDO.xlsx e do PDF de limpeza.")
sql.append("--")
sql.append("-- Como rodar: phpMyAdmin -> selecionar o banco -> aba SQL -> colar tudo.")
sql.append("-- Idempotente: rodar duas vezes não duplica nada (INSERT IGNORE).")
sql.append("--")
sql.append("-- NÃO cria estoque. Só o catálogo. O estoque nasce da contagem física")
sql.append("-- do dia da virada, um lote por validade encontrada.")
sql.append("--")
sql.append("-- IMPORTANTE: rode ANTES de cadastrar produto à mão no painel. O painel")
sql.append("-- sugere código pelo maior existente, e cadastrar antes pode colidir com")
sql.append("-- um código da planilha (as colisões são ignoradas em silêncio pelo")
sql.append("-- INSERT IGNORE). A última consulta deste arquivo confere a contagem.")
sql.append("--")
sql.append("-- Unidades vieram da planilha SEM conferência: veja docs/conferencia-catalogo.md.")
sql.append("-- =====================================================================")
sql.append("")
sql.append("SET NAMES utf8mb4;")
sql.append("")
sql.append("-- Categorias -----------------------------------------------------------")
sql.append("INSERT IGNORE INTO categoria (nome) VALUES")
sql.append(",\n".join("  ('%s')" % escapar(c) for c in categorias) + ";")
sql.append("")
sql.append("-- Produtos -------------------------------------------------------------")
sql.append("-- estoque_minimo fica NULL: nenhum produto tem mínimo definido hoje.")
sql.append("-- validade_max_dias fica NULL: usa o padrão da tabela config.")

TAMANHO_BLOCO = 40
for inicio in range(0, len(produtos), TAMANHO_BLOCO):
    bloco = produtos[inicio:inicio + TAMANHO_BLOCO]
    sql.append("")
    sql.append("INSERT IGNORE INTO produto")
    sql.append("  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)")
    sql.append("SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()")
    sql.append("  FROM (")
    partes = []
    for i, p in enumerate(bloco):
        rotulo = "SELECT" if i == 0 else "UNION ALL SELECT"
        apelido = " AS codigo, " if i == 0 else ", "
        if i == 0:
            partes.append(
                "    SELECT '%s' AS codigo, '%s' AS nome, '%s' AS unidade, %d AS valida, '%s' AS categoria"
                % (p["codigo"], escapar(p["nome"]), escapar(p["unidade"]), controla_validade(p["nome"], p["categoria"]), escapar(p["categoria"]))
            )
        else:
            partes.append(
                "    UNION ALL SELECT '%s', '%s', '%s', %d, '%s'"
                % (p["codigo"], escapar(p["nome"]), escapar(p["unidade"]), controla_validade(p["nome"], p["categoria"]), escapar(p["categoria"]))
            )
    sql.append("\n".join(partes))
    sql.append("  ) v")
    sql.append("  JOIN categoria c ON c.nome = v.categoria;")

sql.append("")
sql.append("-- Conferência ----------------------------------------------------------")
sql.append("-- Tem que devolver %d produtos. Menos que isso = houve colisão de código." % len(produtos))
sql.append("SELECT COUNT(*) AS produtos_no_catalogo FROM produto;")
sql.append("")
sql.append("-- Produtos por categoria, para bater com o relatório de conferência.")
sql.append("SELECT c.nome AS categoria, COUNT(*) AS quantos")
sql.append("  FROM produto p JOIN categoria c ON c.id = p.categoria_id")
sql.append(" GROUP BY c.nome ORDER BY c.nome;")

with open(SAIDA_SQL, "w", encoding="utf-8") as f:
    f.write("\n".join(sql) + "\n")

# --------------------------------------------------------- relatório

por_codigo = {p["codigo"]: p for p in produtos}
conferir_unidade = [p for p in produtos if p["nome"] in PRECISA_CONFERIR_UNIDADE]
duvidas = [p for p in produtos if p["obs"] and FRACAO.search(sem_acento(p["obs"]))]
sem_val = [p for p in produtos if not controla_validade(p["nome"], p["categoria"])]

rel = []
rel.append("# Conferência do catálogo importado")
rel.append("")
rel.append("Gerado por `tools/gerar_sql_catalogo.py`. O SQL correspondente é `migrations/003_dados_catalogo_inicial.sql`.")
rel.append("")
rel.append("## O que foi importado")
rel.append("")
rel.append("| | Quantos |")
rel.append("|---|---|")
rel.append("| Produtos no total | %d |" % len(produtos))
for c in categorias:
    rel.append("| %s | %d |" % (c, sum(1 for p in produtos if p["categoria"] == c)))
rel.append("| Sem controle de validade | %d |" % len(sem_val))
rel.append("")
rel.append("Nenhum estoque foi importado. Nenhum estoque mínimo foi definido.")
rel.append("")
rel.append("## 1. Unidades que precisam de conferência (%d)" % len(conferir_unidade))
rel.append("")
rel.append("Na contagem em papel só havia o número, sem unidade escrita. A planilha assumiu `UN`.")
rel.append("Para estes, `UN` é chute: são itens de peso variável. Corrija no painel, em Produtos.")
rel.append("")
rel.append("> A unidade só pode ser trocada enquanto o produto estiver com estoque zero.")
rel.append("> Depois que entrar estoque, o painel trava a troca, porque mudar `UN` para `KG`")
rel.append("> reescreveria o significado de todo o histórico.")
rel.append("> **Conserte estes antes da virada.**")
rel.append("")
rel.append("| Código | Produto | Unidade importada |")
rel.append("|---|---|---|")
for p in sorted(conferir_unidade, key=lambda p: sem_acento(p["nome"])):
    rel.append("| %s | %s | %s |" % (p["codigo"], p["nome"], p["unidade"]))
rel.append("")
rel.append("## 2. Possíveis produtos repetidos")
rel.append("")
rel.append("Nomes parecidos. Se forem a mesma coisa, desative um no painel.")
rel.append("")
rel.append("| Código | Produto | Código | Produto |")
rel.append("|---|---|---|---|")
for a, b in DUPLICADOS_SUSPEITOS:
    if a in por_codigo and b in por_codigo:
        rel.append("| %s | %s | %s | %s |" % (a, por_codigo[a]["nome"], b, por_codigo[b]["nome"]))
rel.append("")
rel.append("## 3. Anotações soltas no papel (%d)" % len(duvidas))
rel.append("")
rel.append('Coisas como "meio", "1/2", "3 kg + 1", "aberto". Não inventei número nenhum:')
rel.append("essas anotações eram de quantidade, e quantidade não foi importada. Ficam aqui")
rel.append("só para você saber que, no dia da contagem física, estes itens costumam aparecer")
rel.append("abertos pela metade, e você precisa decidir como contar um frasco aberto.")
rel.append("")
rel.append("| Código | Produto | Unidade | Anotação no papel |")
rel.append("|---|---|---|---|")
for p in sorted(duvidas, key=lambda p: sem_acento(p["nome"])):
    rel.append("| %s | %s | %s | %s |" % (p["codigo"], p["nome"], p["unidade"], p["obs"]))
rel.append("")
rel.append("## 4. Produtos marcados como SEM validade (%d)" % len(sem_val))
rel.append("")
rel.append("Não pedem data de vencimento na entrada. Se algum estiver errado, corrija no painel.")
rel.append("")
rel.append("| Código | Produto |")
rel.append("|---|---|")
for p in sorted(sem_val, key=lambda p: sem_acento(p["nome"])):
    rel.append("| %s | %s |" % (p["codigo"], p["nome"]))
rel.append("")
rel.append("## 5. Código 000000")
rel.append("")
if "000000" in por_codigo:
    rel.append("O produto **%s** veio com o código `000000` e a anotação" % por_codigo["000000"]["nome"])
    rel.append('"anotado no rodapé". O sistema aceita, mas confira se esse código é mesmo o certo.')
else:
    rel.append("Nenhum produto com código 000000.")
rel.append("")

with open(SAIDA_RELATORIO, "w", encoding="utf-8") as f:
    f.write("\n".join(rel) + "\n")

print("produtos: %d (%d da planilha + %d do PDF de limpeza)" % (len(produtos), len(linhas), len(LIMPEZA)))
print("categorias: %s" % ", ".join(categorias))
print("unidades a conferir: %d | duvidas de anotacao: %d | sem validade: %d" % (len(conferir_unidade), len(duvidas), len(sem_val)))
print("sql: %s" % SAIDA_SQL)
print("relatorio: %s" % SAIDA_RELATORIO)
