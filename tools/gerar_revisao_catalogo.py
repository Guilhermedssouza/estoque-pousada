#!/usr/bin/env python3
"""
Gera a planilha de revisão do catálogo (etapa 2) a partir da planilha original.
Uso: python3 -I tools/gerar_revisao_catalogo.py ORIGINAL.xlsx SAIDA.xlsx SAIDA_BRUTO.csv

Não adivinha: cada sugestão traz a BASE (de onde veio). Onde não há evidência,
a sugestão fica vazia ("DECIDIR") e o dono precisa preencher.
A planilha original é só lida, nunca alterada.
"""
import csv
import re
import sys
import unicodedata

import openpyxl
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.worksheet.datavalidation import DataValidation

SRC, OUT_XLSX, OUT_CSV = sys.argv[1:4]
UNIDADES = ["UN", "KG", "G", "L", "PCT", "CX", "PC", "PORÇÃO", "PEÇA", "POTE", "BANDEJA"]


def norm(s):
    s = unicodedata.normalize("NFD", (s or "").lower())
    return "".join(c for c in s if unicodedata.category(c) != "Mn")


HORTI = {norm(x) for x in [
    "Abacaxi", "Alface", "Alho", "Banana", "Batata doce", "Cebola", "Cenoura", "Chuchu", "Couve",
    "Kiwi", "Laranja", "Limao", "Limao siciliano", "Maca", "Mamao", "Melao", "Morango",
    "Pimentao", "Salsinha", "Tomate", "Uva"]}
PROT = {norm(x) for x in [
    "Salmao", "Tilapia", "Presunto", "Queijo minas", "Ricota", "Queijo mussarela 1/2"]}
SEM_VALIDADE = ["embalagem", "sacos", "guardanapo", "copo para cafe", "filtro cafe", "fosforo",
                "papel aluminio", "papel manteiga", "papel plastico", "papel toalha"]
# palavra escrita à mão -> unidade que ela confirma
PALAVRAS = {
    "KG": r"\bk[gl]\b", "PC": r"\bpcs?\b", "CX": r"\b(cx|caixas?)\b", "PCT": r"\b(pcts?|pacotes?)\b",
    "PORÇÃO": r"\b(porcao|porcoes)\b", "PEÇA": r"\b(peca|pecas)\b", "POTE": r"\bpotes?\b",
    "BANDEJA": r"\bbandejas?\b",
}
CONTAINER_UN = r"\b(lata|latas|vidro|vidros|balde|baldes|pote|potes|saquinho|saquinhos|caixinha|caixinhas|uni|unid|un)\b"
FRACAO = r"meio|1/2|\+|aberto|verificar|rodape|\bcom \d"
DUPLICADOS = {"000332": "000037", "000037": "000332", "000308": "000029", "000029": "000308"}


def sugerir_unidade(nome, u, obs):
    n, o = norm(nome), norm(obs)
    if u == "G":
        return "KG", "CONFIRMAR", "Está em G com valor 600, mas a regra do projeto aceita decimal só em KG. Converter para 0,600 KG?"
    if u == "KG":
        if re.search(PALAVRAS["KG"], o):
            return "KG", "OK", "Escrito à mão no PDF ('kg'/'KL')."
        return "KG", "CONFIRMAR", "Planilha diz KG, mas não há anotação à mão que confirme."
    if u in PALAVRAS:
        if re.search(PALAVRAS[u], o):
            return u, "OK", f"Escrito à mão no PDF ('{obs}')."
        return u, "CONFIRMAR", f"Planilha diz {u}, mas não há anotação à mão que confirme."
    # daqui em diante u == UN
    if re.search(CONTAINER_UN, o):
        return "UN", "OK", f"Escrito à mão ('{obs}'): contagem por embalagem/unidade."
    if re.search(r"\d+\s?(g|kg)\b", n):
        return "UN", "OK", "O peso faz parte do nome (embalagem de tamanho fixo), logo conta-se por unidade."
    if n in HORTI:
        return "", "DECIDIR", "Sem unidade escrita. Compra/consumo é por peso (KG) ou por unidade (UN)?"
    if n in PROT:
        return "", "DECIDIR", "Sem unidade escrita. Item de peso variável: KG ou UN?"
    return "UN", "PADRAO", "UN por padrão: no PDF só havia o número, sem unidade escrita. Sem evidência."


def sugerir_validade(nome):
    n = norm(nome)
    if any(k in n for k in SEM_VALIDADE):
        return "NÃO", "Item não perecível sem data de validade relevante (sugestão)."
    if n in HORTI:
        return "DECIDIR", "Hortifrúti costuma não ter data impressa: o funcionário teria que estimar a data."
    return "SIM", "Alimento com validade impressa (padrão)."


def alertas(cod, nome, obs):
    a = []
    if obs and re.search(FRACAO, norm(obs)):
        a.append(f"DÚVIDA: anotação livre '{obs}'")
    if cod in DUPLICADOS:
        a.append(f"POSSÍVEL DUPLICADO do {DUPLICADOS[cod]}")
    if cod == "000000":
        a.append("CÓDIGO SUSPEITO: 000000, e a anotação diz 'anotado no rodapé'")
    if "(v validade)" in norm(nome):
        a.append("NOME contém anotação '(v validade)'")
    return " | ".join(a)


# ----------------------------------------------------------------- leitura
wb_src = openpyxl.load_workbook(SRC, data_only=True)
prods = [r for r in wb_src["Produtos"].iter_rows(min_row=3, values_only=True) if r[0] not in (None, "")]
prods.sort(key=lambda r: (r[7], norm(r[2])))

with open(OUT_CSV, "w", newline="", encoding="utf-8") as f:
    w = csv.writer(f)
    w.writerow(["codigo", "nome", "unidade", "categoria", "observacao"])
    for r in prods:
        w.writerow([r[0], r[2], r[3], r[7], r[11] or ""])

# ----------------------------------------------------------------- estilo
FONT = Font(name="Arial", size=10)
BOLD = Font(name="Arial", size=10, bold=True)
HDR = PatternFill("solid", fgColor="1F3864")
HDR_FONT = Font(name="Arial", size=10, bold=True, color="FFFFFF")
AMARELO = PatternFill("solid", fgColor="FFFF99")
VERM = PatternFill("solid", fgColor="F8CBAD")
LARANJA = PatternFill("solid", fgColor="FFE699")
FINO = Side(style="thin", color="BFBFBF")
BORDA = Border(left=FINO, right=FINO, top=FINO, bottom=FINO)
WRAP = Alignment(wrap_text=True, vertical="top")


def cabecalho(ws, titulos, larguras):
    for j, (t, wd) in enumerate(zip(titulos, larguras), start=1):
        c = ws.cell(row=1, column=j, value=t)
        c.font, c.fill, c.alignment, c.border = HDR_FONT, HDR, Alignment(wrap_text=True, vertical="center"), BORDA
        ws.column_dimensions[c.column_letter].width = wd
    ws.row_dimensions[1].height = 42
    ws.freeze_panes = "C2"


wb = openpyxl.Workbook()

# ----------------------------------------------------------------- Leia-me
ws0 = wb.active
ws0.title = "Leia-me"
linhas = [
    ("Revisão do catálogo — Controle de estoque da pousada", BOLD),
    ("", FONT),
    ("O que é: a lista dos produtos da planilha antiga, com a unidade que EU sugiro e DE ONDE veio a sugestão.", FONT),
    ("Nada aqui entra no banco antes da sua confirmação.", FONT),
    ("", FONT),
    ("O que você preenche (só as células amarelas das abas 'Revisão' e 'Limpeza (novos)'):", BOLD),
    ("  • Coluna J, SUA UNIDADE: deixe VAZIO se concorda com a sugestão (coluna F). Escreva a unidade certa se discorda.", FONT),
    ("  • Onde a coluna F está vazia (status DECIDIR), a coluna J é OBRIGATÓRIA.", FONT),
    ("  • Coluna K, CONTROLA VALIDADE?: deixe vazio se concorda com a sugestão (coluna H). Onde H diz DECIDIR, escolha SIM ou NÃO.", FONT),
    ("  • Coluna L: qualquer comentário (ex.: 'é duplicado, apagar', 'nome certo é X').", FONT),
    ("", FONT),
    ("Status da coluna G: OK = a anotação à mão confirma. PADRAO = UN só porque o PDF tinha apenas número. ", FONT),
    ("CONFIRMAR = a planilha e a anotação não fecham. DECIDIR = não dá para sugerir sem você.", FONT),
    ("", FONT),
    ("Exemplo de linha preenchida (as colunas J, K e L são as suas):", BOLD),
    ("  Cód. 000004 | Arroz | KG | sugestão KG | status OK | J vazio (concordo) | K vazio (concordo) | L vazio", FONT),
    ("  Cód. 000092 | Banana | UN | sugestão (vazia) | status DECIDIR | J = KG | K = NÃO | L = 'compro por quilo, sem data'", FONT),
    ("", FONT),
    ("Unidades aceitas: " + ", ".join(UNIDADES) + ". Só KG aceita quantidade decimal por enquanto.", FONT),
    ("Os estoques da planilha antiga NÃO serão importados: a contagem física do dia da virada refaz tudo, lote por lote.", FONT),
]
for i, (t, f) in enumerate(linhas, start=1):
    c = ws0.cell(row=i, column=1, value=t)
    c.font = f
ws0.column_dimensions["A"].width = 125

# ----------------------------------------------------------------- Revisão
ws = wb.create_sheet("Revisão")
cabecalho(ws,
          ["Cód.", "Produto", "Local (categoria na planilha)", "Unidade na planilha", "Anotação à mão (planilha)",
           "Unidade SUGERIDA", "Status", "Controla validade? SUGERIDO", "Alertas", "SUA UNIDADE\n(vazio = concordo)",
           "CONTROLA VALIDADE?\n(vazio = concordo)", "Comentário", "Base da sugestão de unidade", "Base da sugestão de validade"],
          [9, 34, 18, 11, 24, 12, 11, 14, 42, 14, 16, 28, 60, 50])
contagem = {}
for i, r in enumerate(prods, start=2):
    cod, nome, uni, cat, obs = str(r[0]), r[2], r[3], r[7], (r[11] or "").replace("\n", " ").strip()
    sug, status, base = sugerir_unidade(nome, uni, obs)
    val, base_val = sugerir_validade(nome)
    contagem[status] = contagem.get(status, 0) + 1
    vals = [cod, nome, cat, uni, obs, sug, status, val, alertas(cod, nome, obs), None, None, None, base, base_val]
    for j, v in enumerate(vals, start=1):
        c = ws.cell(row=i, column=j, value=v)
        c.font, c.border, c.alignment = FONT, BORDA, WRAP
        if j in (10, 11, 12):
            c.fill = AMARELO
    ws.cell(row=i, column=1).number_format = "@"
    if status == "DECIDIR":
        ws.cell(row=i, column=7).fill = VERM
    elif status == "CONFIRMAR":
        ws.cell(row=i, column=7).fill = LARANJA
    if vals[8]:
        ws.cell(row=i, column=9).fill = LARANJA
    if val == "DECIDIR":
        ws.cell(row=i, column=8).fill = VERM
ult = len(prods) + 1
ws.auto_filter.ref = f"A1:N{ult}"
dv_u = DataValidation(type="list", formula1='"' + ",".join(UNIDADES) + '"', allow_blank=True)
dv_v = DataValidation(type="list", formula1='"SIM,NÃO"', allow_blank=True)
ws.add_data_validation(dv_u)
ws.add_data_validation(dv_v)
dv_u.add(f"J2:J{ult}")
dv_v.add(f"K2:K{ult}")

# ----------------------------------------------------------------- Limpeza (novos)
wl = wb.create_sheet("Limpeza (novos)")
cabecalho(wl,
          ["Cód.", "Produto (como impresso no PDF)", "Local", "Anotação à mão no PDF (leitura minha)", "Unidade SUGERIDA",
           "Status", "Controla validade? SUGERIDO", "Alertas", "SUA UNIDADE\n(vazio = concordo)",
           "CONTROLA VALIDADE?\n(vazio = concordo)", "Comentário", "Base"],
          [9, 34, 12, 30, 12, 11, 14, 46, 14, 16, 28, 60])
novos = [
    ("000223", "Alcool 1l", "1 LT", "UN", "CONFIRMAR", "NÃO", "", "Nome diz 1 l e a mão escreveu '1 LT'. Contar frascos de 1 L (UN) ou litros (L, que hoje não aceita decimal)?"),
    ("000234", "Bombril", "(número à mão, legibilidade duvidosa)", "", "DECIDIR", "NÃO", "", "Sem unidade no PDF. Conta-se por pacote ou por unidade?"),
    ("000112", "Detergente", "0", "UN", "PADRAO", "NÃO", "", "UN por padrão: só havia o número."),
    ("000249", "Esponja", "3", "UN", "PADRAO", "NÃO", "", "UN por padrão: só havia o número."),
    ("000225", "Perfex - pacote c/ 5unidades", "1 fechado", "PCT", "CONFIRMAR", "NÃO", "DÚVIDA: '1 fechado' (pacote fechado?)", "O nome diz 'pacote c/ 5 unidades'. Contar pacotes ou unidades soltas?"),
    ("000240", "Sabao em pedra", "(em branco)", "UN", "PADRAO", "NÃO", "", "UN por padrão. Sem número no PDF."),
]
for i, (cod, nome, mao, sug, status, val, alerta, base) in enumerate(novos, start=2):
    vals = [cod, nome, "LIMPEZA", mao, sug, status, val, alerta, None, None, None, base]
    for j, v in enumerate(vals, start=1):
        c = wl.cell(row=i, column=j, value=v)
        c.font, c.border, c.alignment = FONT, BORDA, WRAP
        if j in (9, 10, 11):
            c.fill = AMARELO
    wl.cell(row=i, column=1).number_format = "@"
    if status == "DECIDIR":
        wl.cell(row=i, column=6).fill = VERM
    elif status == "CONFIRMAR":
        wl.cell(row=i, column=6).fill = LARANJA
r0 = len(novos) + 3
notas = [
    "Estes 6 produtos aparecem no PDF de limpeza, mas NÃO existem no catálogo da planilha.",
    "Anotação à mão solta no rodapé do PDF: 'papel toalha 2 rolos' e '5 pacote'. Não sei se é o 000114 (Papel toalha rolo) nem a que se refere o '5 pacote'. Não importei: DÚVIDA.",
    "O código 'Perfex' 000225 e demais códigos vêm impressos no PDF. Confira se são esses mesmos.",
]
for k, t in enumerate(notas):
    c = wl.cell(row=r0 + k, column=1, value=t)
    c.font = FONT
dv_u2 = DataValidation(type="list", formula1='"' + ",".join(UNIDADES) + '"', allow_blank=True)
dv_v2 = DataValidation(type="list", formula1='"SIM,NÃO"', allow_blank=True)
wl.add_data_validation(dv_u2)
wl.add_data_validation(dv_v2)
dv_u2.add("I2:I7")
dv_v2.add("J2:J7")

wb.save(OUT_XLSX)

print("produtos:", len(prods))
print("status de unidade:", contagem)
vc = {}
for r in prods:
    v, _ = sugerir_validade(r[2])
    vc[v] = vc.get(v, 0) + 1
print("validade sugerida:", vc)
print("alertas DÚVIDA:", sum(1 for r in prods if "DÚVIDA" in alertas(str(r[0]), r[2], (r[11] or ''))))
