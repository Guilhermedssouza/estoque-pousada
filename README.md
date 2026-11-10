# Controle de Estoque da Pousada

Controle de alimentos, leites e limpeza de uma pousada. Os funcionários registram entrada e saída pelo celular; tudo vai para um banco MySQL com registro de quem fez, quando e o quê.

Roda em hospedagem compartilhada: **PHP + MySQL, sem Node, sem Composer no servidor, sem SSH**.

## O que já existe

| | Onde |
|---|---|
| **Tela do funcionário** (celular, instalável) | `public/index.php` |
| **Painel do responsável** | `public/admin/` |
| **API** | `public/api/` |
| **Regras de negócio** | `src/` |
| **SQL para o phpMyAdmin** | `migrations/` |
| **Testes** | `tests/` — 53 testes |

## Como funciona

**Lote e validade.** Todo produto com validade tem lotes, um por data de vencimento. A saída consome sozinha o lote que **vence primeiro**. O funcionário não escolhe lote.

**Lote vencido não sai** em saída normal. Só o responsável dá baixa, pelo painel, e isso fica registrado como movimentação.

**O saldo não é guardado em lugar nenhum**: é sempre a soma das movimentações do lote. Movimentação é só inserção — nunca editada, nunca apagada. Erro se corrige com movimentação contrária. Quando a hospedagem permite, um trigger no banco garante isso (`migrations/004`); quando não permite, a aplicação garante, e existe teste que varre o código atrás de qualquer `UPDATE` ou `DELETE` nessa tabela.

**Quantidade é inteiro em milésimos**, nunca número de ponto flutuante. `0,1 + 0,2` em float erra na terceira casa, e esse erro viraria divergência de saldo.

**Hora é sempre UTC no banco**, exibida em America/Sao_Paulo. O fuso do servidor é desconhecido, então "hoje" é calculado no PHP e passado como parâmetro — nunca `CURDATE()`.

## Publicar

Siga o **[DEPLOY.md](DEPLOY.md)**. São 10 passos, cada um com uma conferência.

Resumo da ordem: criar banco → rodar `migrations/001`, `002`, `003` → testar o trigger e, se passar, rodar `004` → subir os arquivos (código fora da pasta pública) → `config.php` → criar o administrador e apagar o `instalar.php` → cadastrar funcionários → conferir o catálogo → **backup diário com teste de restauração** → contagem física da virada.

## Rodar os testes

Precisa de PHP 8.3+, `pdo_mysql` e um MySQL/MariaDB local.

```bash
phpunit
```

Para abrir as telas e rodar os roteiros de navegador:

```bash
bash tools/preparar_dev.sh          # sobe o banco, aplica tudo, semeia e serve em :8080
node tools/capturar_telas.js  http://127.0.0.1:8080/       /tmp/telas
node tools/capturar_painel.js http://127.0.0.1:8080/admin/ /tmp/painel guilherme pousada12345
```

**Rode `preparar_dev.sh` antes de cada roteiro.** Eles consomem o que verificam — a baixa do lote vencido, por exemplo, some com o lote vencido — e a segunda execução falharia por falta de dado, parecendo defeito.

Os testes criam e destroem os bancos `estoque_test`, `estoque_test_conc` e `estoque_test_catalogo`. Não tocam em nada seu.

Variáveis opcionais: `TEST_DB_DSN`, `TEST_DB_USER`, `TEST_DB_PASS`.

### O que os testes cobrem

PEPS por validade, saída acima do saldo, lote vencido, append-only, validação de vencimento, limite de tentativas de PIN, idempotência (inclusive em saída que atravessa vários lotes), concorrência com duas conexões simultâneas, e a importação do catálogo.

Os testes foram verificados por mutação: o código foi quebrado de propósito sete vezes e a suíte pegou todas.

## Os dados de origem

`dados/` tem a planilha e os PDFs usados **uma única vez** para carregar o catálogo. Depois disso o banco é a única verdade: nenhuma tela lê ou grava na planilha, e não existe sincronização.

O que entrou sem conferência está listado em **[docs/conferencia-catalogo.md](docs/conferencia-catalogo.md)**.

## Documentação

- **[DEPLOY.md](DEPLOY.md)** — publicar e manter
- **[DECISOES.md](DECISOES.md)** — o que foi decidido, por quê, e o que está pendente
- **[docs/dicionario-de-dados.md](docs/dicionario-de-dados.md)** — as tabelas
- **[docs/conferencia-catalogo.md](docs/conferencia-catalogo.md)** — o que conferir no catálogo
- **[docs/guia-do-funcionario.md](docs/guia-do-funcionario.md)** — uma folha para imprimir e deixar na cozinha
- **[docs/guia-do-responsavel.md](docs/guia-do-responsavel.md)** — a rotina do painel
- **[CLAUDE.md](CLAUDE.md)** — os requisitos do projeto

## Segurança

PDO com prepared statements em tudo. PIN e senha com `password_hash`. Limite de tentativas por funcionário e por IP. Sessão com cookie `httponly`, `secure` e `samesite`. Proteção CSRF. HTTPS forçado. CSP sem script embutido. Credenciais fora da pasta pública e fora do Git.

Log de todo acesso (certo e errado) e de toda ação do responsável. Nenhum dos dois pode ser apagado pelo sistema.
