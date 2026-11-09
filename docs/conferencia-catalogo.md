# Conferência do catálogo importado

Gerado por `tools/gerar_sql_catalogo.py`. O SQL correspondente é `migrations/003_dados_catalogo_inicial.sql`.

## O que foi importado

| | Quantos |
|---|---|
| Produtos no total | 195 |
| DISPENSA | 91 |
| GELADEIRA / FREEZER | 98 |
| LIMPEZA | 6 |
| Sem controle de validade | 18 |

Nenhum estoque foi importado. Nenhum estoque mínimo foi definido.

## 1. Unidades que precisam de conferência (27)

Na contagem em papel só havia o número, sem unidade escrita. A planilha assumiu `UN`.
Para estes, `UN` é chute: são itens de peso variável. Corrija no painel, em Produtos.

> A unidade só pode ser trocada enquanto o produto estiver com estoque zero.
> Depois que entrar estoque, o painel trava a troca, porque mudar `UN` para `KG`
> reescreveria o significado de todo o histórico.
> **Conserte estes antes da virada.**

| Código | Produto | Unidade importada |
|---|---|---|
| 000089 | Abacaxi | UN |
| 000090 | Alface | UN |
| 000091 | Alho | UN |
| 000092 | Banana | UN |
| 000179 | Batata doce | UN |
| 000095 | Cebola | UN |
| 000096 | Cenoura | UN |
| 000177 | Chuchu | UN |
| 000097 | Couve | UN |
| 000100 | Kiwi | UN |
| 000101 | Laranja | UN |
| 000102 | Limao | UN |
| 000326 | Limao siciliano | UN |
| 000103 | Maca | UN |
| 000104 | Mamao | UN |
| 000105 | Melao | UN |
| 000106 | Morango | UN |
| 000108 | Pimentao | UN |
| 000073 | Presunto | UN |
| 000075 | Queijo minas | UN |
| 000162 | Queijo mussarela 1/2 | UN |
| 000163 | Ricota | UN |
| 000079 | Salmao | UN |
| 000109 | Salsinha | UN |
| 000071 | Tilapia | UN |
| 000110 | Tomate | UN |
| 000111 | Uva | UN |

## 2. Possíveis produtos repetidos

Nomes parecidos. Se forem a mesma coisa, desative um no painel.

| Código | Produto | Código | Produto |
|---|---|---|---|
| 000332 | Lasanha | 000037 | Massa lasanha |
| 000308 | Geleia de morango | 000029 | Geleia morango |

## 3. Anotações soltas no papel (20)

Coisas como "meio", "1/2", "3 kg + 1", "aberto". Não inventei número nenhum:
essas anotações eram de quantidade, e quantidade não foi importada. Ficam aqui
só para você saber que, no dia da contagem física, estes itens costumam aparecer
abertos pela metade, e você precisa decidir como contar um frasco aberto.

| Código | Produto | Unidade | Anotação no papel |
|---|---|---|---|
| 000002 | Acucar de confeiteiro ou glacucar | KG | 3 kg + 1 |
| 000288 | Bacon | PCT | 1/2 pct |
| 000252 | Batata congelado 150g | UN | 38 unid + 2 pcts kg |
| 000237 | Calda de chocolate | UN | aberto |
| 000014 | Chocolate barra ao leite nestle | UN | meio |
| 000015 | Chocolate barra branco | UN | meio |
| 000013 | Chocolate barra nestle amargo 1kg | UN | meio |
| 000016 | Chocolate em po | UN | 1 e meio |
| 000018 | Creme confeiteiro | UN | 2 e meio |
| 000156 | Funghi pronto | UN | 3+1 |
| 000226 | Gordura vegetal lata 14,5kg | UN | meio balde |
| 000154 | Macarrao funcionario | UN | 1 e meio |
| 000035 | Maisena | UN | 1 e meio |
| 000298 | Mel | UN | 1 pote e meio |
| 000042 | Mostarda escura (v validade) | UN | verificar validade |
| 000046 | Pao de forma comum | UN | 1/2 |
| 000114 | Papel toalha rolo | UN | 3 com 2 |
| 000073 | Presunto | UN | 1/2 |
| 000342 | Tempero alecrim | POTE | 1/2 pote |
| 000000 | Torresmo | PORÇÃO | 9 porções - anotado no rodapé |

## 4. Produtos marcados como SEM validade (18)

Não pedem data de vencimento na entrada. Se algum estiver errado, corrija no painel.

| Código | Produto |
|---|---|
| 000223 | Alcool 1l |
| 000234 | Bombril |
| 000247 | Copo para cafe de isopor |
| 000112 | Detergente |
| 000244 | Embalagem de aluminio |
| 000245 | Embalagem de pizza |
| 000249 | Esponja |
| 000026 | Filtro cafe 103 |
| 000238 | Fosforo grande |
| 000251 | Guardanapo grande |
| 000233 | Guardanapo pequeno |
| 000239 | Papel aluminio |
| 000113 | Papel manteiga |
| 000299 | Papel plastico filme |
| 000114 | Papel toalha rolo |
| 000225 | Perfex - pacote c/ 5 unidades |
| 000240 | Sabao em pedra |
| 000246 | Sacos embalagens |

## 5. Código 000000

O produto **Torresmo** veio com o código `000000` e a anotação
"anotado no rodapé". O sistema aceita, mas confira se esse código é mesmo o certo.

