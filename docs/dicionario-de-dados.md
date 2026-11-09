# Dicionário de dados (migração 001)

Convenções: datas/horas gravadas em **UTC** (`DATETIME`), enviadas pela aplicação (`gmdate`). Exibição em America/Sao_Paulo. Todas as tabelas InnoDB, utf8mb4 / utf8mb4_unicode_ci.

## Tabelas

| Tabela | Papel | Muta? |
|---|---|---|
| `unidade` | Siglas aceitas (`UN`, `KG`, ...) e se aceitam decimal | Admin edita |
| `categoria` | Categorias dos produtos (vêm da planilha na etapa 2) | Admin edita |
| `produto` | Catálogo. `codigo` CHAR(6) texto (preserva zeros à esquerda) | Admin edita, nunca apaga |
| `funcionario` | Nome, `pin_hash`, `ativo` | Só `ativo`/PIN, nunca apaga |
| `administrador` | Login separado | Raro |
| `lote` | Um por (produto, validade). Não guarda saldo | Só INSERT |
| `tipo_movimentacao` | Entrada, Saída, Estoque inicial, Ajuste, Descarte, com o sinal esperado | Seed |
| `movimentacao` | **Append-only.** Fonte única do saldo | Só INSERT |
| `log_login` | Sucesso/falha de login. Base do limite de tentativas | Só INSERT |
| `log_admin` | Ações do admin | Só INSERT |
| `config` | `alerta_vencimento_dias` = 7 | Admin edita |

## movimentacao

| Coluna | Observação |
|---|---|
| `quantidade` | DECIMAL(12,3) **com sinal**: entrada +, saída −. Nunca zero (validado na aplicação) |
| `tipo` | FK para `tipo_movimentacao`. Sinal validado na aplicação (`sinal` 1, -1 ou 0 = qualquer) |
| `produto_id`, `lote_id` | FK composta `(lote_id, produto_id)` → `lote(id, produto_id)`: o banco recusa lote de outro produto |
| `funcionario_id` / `administrador_id` | Exatamente um preenchido (aplicação) |
| `observacao` | Obrigatória em `AJUSTE` (aplicação) |
| `estorna_id` | Aponta a movimentação que esta corrige |
| `chave_idempotencia` | UUID gerado no celular. UNIQUE. Evita saída duplicada por toque duplo ou reenvio |

Erro se corrige com movimentação contrária (Ajuste com motivo, `estorna_id` preenchido). Não existe UPDATE nem DELETE.

## Lote, validade e PEPS

- Termo correto é **PVPS/FEFO**: primeiro que **vence** sai primeiro. Desempate: menor `lote.id`.
- Um lote por `(produto, validade)`. Entrada com validade já existente reaproveita o lote.
- Produto com `controla_validade = 0`: lote único com validade sentinela `9999-12-31`. Alertas de vencimento devem ignorar esses produtos.
- Saldo do lote = `SUM(movimentacao.quantidade)` do lote. Saldo do produto = soma dos lotes.
- **Lote vencido**: `validade < hoje`. Vale até o fim do dia da validade (premissa a confirmar). `hoje` é a data em America/Sao_Paulo calculada no PHP e enviada como parâmetro. Nunca `CURDATE()` no MySQL.

Consulta canônica do próximo lote a consumir (testada em `tests/EsquemaPepsTest.php`):

```sql
SELECT l.id AS lote_id, SUM(m.quantidade) AS saldo
FROM lote l
JOIN movimentacao m ON m.lote_id = l.id
WHERE l.produto_id = :produto
  AND l.validade >= :hoje
GROUP BY l.id, l.validade
HAVING SUM(m.quantidade) > 0
ORDER BY l.validade ASC, l.id ASC
LIMIT 1;
```

## Regras para a etapa 3 (API), decididas agora porque dependem do esquema

1. Toda saída roda em **transação**: `SELECT id FROM lote WHERE produto_id = ? ORDER BY validade, id FOR UPDATE` antes de somar saldos. Sem isso, dois celulares podem consumir o mesmo saldo. As linhas de `lote` nunca são alteradas, mas servem de âncora de bloqueio.
2. Saída maior que o saldo dos lotes não vencidos é recusada, e a que passa de um lote é dividida em várias linhas de `movimentacao` (uma por lote), todas na mesma transação.
3. Criar lote na entrada: `INSERT` com UNIQUE `(produto_id, validade)`. Em caso de corrida, capturar o erro 1062 e reler o lote.
4. Limite de tentativas de PIN: contar linhas `sucesso = 0` de `log_login` na janela, por usuário e por IP.

## Índices que existem por um motivo

| Índice | Onde | Por quê |
|---|---|---|
| `ix_lote_validade` (migração 005) | `lote(validade)` | As consultas de "vencendo" e "vencido" filtram por faixa de validade. O UNIQUE `(produto_id, validade)` não serve para isso, porque o banco não usa a segunda coluna de uma chave composta sozinha. Sem este índice, o painel varria a tabela inteira de movimentações: **458 ms contra 18 ms**, medido com 5400 movimentações. |
| `ix_mov_lote_produto` | `movimentacao(lote_id, produto_id)` | Soma do saldo por lote, que é a consulta mais repetida do sistema. |
| `ix_mov_produto_data`, `ix_mov_func_data`, `ix_mov_data` | `movimentacao` | Filtros do histórico no painel. |

## Limites do esquema (o que o banco NÃO garante)

Sem `CHECK` (ignorado em MySQL < 8.0.16), sem trigger e sem view nesta migração. Ficam na aplicação, com teste: quantidade ≠ 0, sinal por tipo, ator único, observação do Ajuste, decimal só em unidade com `permite_decimal`, `controla_validade` coerente com o lote. O append-only no banco depende do trigger da migração 002, ainda não escrita.
