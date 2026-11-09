# Guia do responsável — o painel

Endereço: `https://seudominio.com.br/estoque/admin/`

---

## A rotina

### Todo dia, 2 minutos

Abra o **Painel** e olhe os seis números de cima:

| Número | O que fazer quando acende |
|---|---|
| **Vencendo em 7 dias** | Avise a cozinha para usar primeiro. A lista "Vencendo em breve" diz quais. |
| **Lotes vencidos em estoque** | Separe fisicamente e clique em **Dar baixa**. |
| **Abaixo do mínimo** | Entre na lista de compras. |
| **Produtos zerados** | Normal ter muitos; só olhe se tem algo que não podia ter acabado. |
| **Sem mínimo definido** | Vá preenchendo aos poucos, nos produtos que não podem faltar. |

### Toda semana

Confira se o backup gerou arquivo (passo 9 do DEPLOY.md) e se a cópia fora da HostGator está acontecendo.

### Todo mês

Faça uma contagem física de uns 10 produtos e compare com o painel. Se divergir, veja no Histórico o que aconteceu com aquele produto.

---

## Dar baixa em vencido

É a **única** forma de tirar produto vencido do sistema, e só você faz.

Painel → "Vencidos ainda em estoque" → **Dar baixa** → confira a quantidade → escreva o motivo → confirmar.

Dá para descartar só uma parte do lote, se parte ainda servir.

Isso vira uma movimentação com o seu usuário. Não some do histórico.

---

## Corrigir um erro de funcionário

**Nada é apagado.** A correção é um lançamento contrário.

Hoje isso é feito pelo painel, em Produtos, ou diretamente no banco com ajuda. Se um funcionário registrou saída de 5 quando era 2:

1. Veja no **Histórico** o número da movimentação errada (a coluna `#`).
2. Lance um ajuste de +3 naquele produto, com o motivo escrito: *"Corrige a movimentação 142: saída registrada 5, o certo era 2"*.
3. Os dois ficam no histórico. Isso é certo: é assim que dá para entender o que aconteceu meses depois.

---

## Cadastrar produto

Aba **Produtos** → "Novo produto".

- O **código** vem sugerido. Pode aceitar.
- A **unidade** é a decisão mais importante. **Só dá para trocar enquanto o produto estiver zerado.** Depois que entrar estoque, trava, porque mudar `UN` para `KG` mudaria o sentido de todo o histórico.
- **Pede data de vencimento**: desmarque para sabão, detergente, papel e afins.
- **Prazo máximo plausível**: se o funcionário digitar além disso, a tela pede confirmação. Para laticínio, `365` é um bom número. Vazio usa o padrão.
- **Estoque mínimo**: vazio = sem alerta.

Produto não se apaga: desmarque **Ativo**. Ele some da tela do funcionário e continua no histórico.

---

## Cadastrar funcionário

Aba **Funcionários** → "Novo funcionário".

- **Cada um com o próprio PIN.** PIN compartilhado destrói o log, que é o motivo do sistema existir.
- O PIN é guardado como hash: **ninguém consegue ler depois**, nem você, nem eu. Esqueceu? Você define um novo.
- Funcionário nunca é apagado. Saiu da pousada? Desmarque **Ativo**. O histórico dele continua.
- Para trocar só o nome, deixe o campo do PIN vazio: o PIN atual é mantido.

---

## Histórico e exportação

Aba **Histórico**. Filtra por data, funcionário, categoria e tipo.

**Exportar CSV** baixa o que está filtrado, e abre no Excel com acentuação certa.

É aqui que você responde "o que aconteceu com o queijo esse mês" ou "o que a Maria registrou na terça".

---

## Logs

Aba **Logs**, três visões:

- **Entradas no sistema** — toda tentativa de PIN e senha, certa e errada, com o aparelho.
- **Só as falhas** — olhe aqui quando alguém reclamar que o PIN não funciona, ou se desconfiar de acesso indevido.
- **Ações do responsável** — todo cadastro, edição, baixa e exportação que você fez.

**Nenhum log pode ser apagado pelo sistema.** Não existe tela nem endereço para isso.

---

## O que o sistema NÃO protege

Vale você saber, para não confiar demais:

- Quem tem a senha do phpMyAdmin pode apagar qualquer coisa, inclusive o trigger de proteção. **Contra isso só existe o backup.**
- O sistema não sabe se a prateleira bate com o número. Ele sabe o que foi registrado. Contagem física de vez em quando é o que mantém os dois juntos.
- Produto registrado na unidade errada vai contar errado para sempre, até alguém zerar e corrigir.

---

## Quando chamar ajuda

- O painel acusa saldo negativo em algum lugar (não deveria acontecer nunca).
- O backup parou de gerar arquivo, ou o arquivo está com poucos bytes.
- Um produto some da tela do funcionário sem você ter desativado.
- O histórico mostra movimentação que ninguém reconhece.
