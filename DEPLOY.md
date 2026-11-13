# Publicar na HostGator — passo a passo

Siga na ordem. Cada passo tem uma conferência: se ela falhar, pare ali e resolva antes de seguir.

Nada aqui apaga dado. O único passo que destrói algo é o `DROP TABLE` do teste de trigger, e ele mexe só numa tabela de brinquedo.

**Antes de começar, confirme a versão do PHP.** No cPanel, em "Selecionar versão do PHP" (ou "MultiPHP Manager"), o domínio precisa estar em **PHP 8.3 ou mais novo**. Em 8.2 ou menor o sistema não roda, e o suporte de segurança do 8.2 acaba em 31/12/2026.

---

## Passo 1 — Banco e usuário

No cPanel, em "Bancos de Dados MySQL":

1. Crie o banco. Ex.: `SEUUSER_estoque`.
2. Crie um usuário **só para esta aplicação**. Ex.: `SEUUSER_estoqueapp`. Senha longa, gerada pelo próprio cPanel.
3. Associe o usuário ao banco.

**Privilégios.** O ideal é dar só o mínimo: `SELECT`, `INSERT`, `UPDATE`, `DELETE`. O sistema nunca faz `UPDATE` nem `DELETE` em `movimentacao` (o trigger do passo 3 impede), mas precisa de `UPDATE` em `produto` e `funcionario`, e de `DELETE` em nada. Se o cPanel só oferecer "Todos os privilégios", pode marcar: o risco aqui é baixo porque a senha não sai do servidor. **Não use o usuário dono da conta.**

> Guarde o nome do banco, o usuário e a senha. Eles vão para o `config.php` no passo 5 e para o backup no passo 9.

**Confere:** o usuário aparece listado junto ao banco.

---

## Passo 2 — Criar as tabelas

**Atalho: um arquivo só.** `sql/INSTALAR_BANCO_COMPLETO.sql` contém tudo abaixo (001, 002, 005, 003 e, por último, 004). Importe pela aba **Importar** com o banco selecionado. Se o erro vier só na última parte (trigger), as tabelas e os 195 produtos já estão aplicados: siga para o passo 4 e me mande o número do erro. O arquivo é gerado por `tools/gerar_sql_unico.py` e foi testado rodando duas vezes seguidas.

Sem o atalho, rode **um arquivo de cada vez**, como abaixo.

No phpMyAdmin, selecione o banco na coluna da esquerda e abra a aba **SQL**. Ordem:

| Ordem | Arquivo | O que faz |
|---|---|---|
| 1 | `migrations/001_esquema_inicial.sql` | Cria todas as tabelas |
| 2 | `migrations/002_config_autenticacao.sql` | Parâmetros de PIN e validade |
| 3 | `migrations/003_dados_catalogo_inicial.sql` | Carrega os 195 produtos |
| 4 | `migrations/005_indice_lote_validade.sql` | Índice que mantém o painel rápido |

Todos são idempotentes: rodar de novo não duplica nada.

(O `004` fica para o passo 3, porque depende do teste do trigger.)

**Confere:** o fim do arquivo 3 mostra duas consultas. A primeira tem que devolver **195**. A segunda tem que mostrar DISPENSA 91, GELADEIRA / FREEZER 98, LIMPEZA 6.

Se vier menos de 195, algum código de produto já estava ocupado. Não rode nada por cima: me avise.

> **Rode o passo 3 antes de cadastrar produto à mão no painel.** O painel sugere código a partir do maior existente, e cadastrar antes pode ocupar um código da planilha.

---

## Passo 3 — Trigger de imutabilidade

Este passo decide se o "nunca apagar movimentação" vale no banco ou só na aplicação.

**3a.** No phpMyAdmin, rode `sql/teste_trigger_hostgator.sql`, um bloco de cada vez, como está escrito lá dentro.

- Se o **passo 1** daquele arquivo falhar (erro `#1142` ou `#1419`), a HostGator **não aceita trigger** no seu plano. **Pule o 3b.** A proteção fica na aplicação, que já existe e tem teste. Me avise qual foi o erro.
- Se os passos 2 e 3 falharem com `#1644`, está tudo certo: o trigger funciona. Siga.

**3b.** Rode `migrations/004_trigger_append_only.sql`.

**Confere:** o fim do arquivo lista dois triggers, `movimentacao_sem_update` e `movimentacao_sem_delete`.

> O trigger não impede `TRUNCATE`, não impede `DROP TABLE`, e quem tem a senha do phpMyAdmin pode removê-lo. Ele protege contra bug da aplicação e contra SQL injection, não contra você. Para o resto existe o backup do passo 9.

---

## Passo 4 — Subir os arquivos

A estrutura separa o que o navegador pode ver do que ele não pode. **As credenciais do banco ficam fora da pasta pública.**

```
/home/SEUUSER/
├── estoque_app/              <-- FORA do público. Ninguém acessa pela internet.
│   ├── config.php                (você cria no passo 5)
│   └── src/                      (copie a pasta src/ inteira do repositório)
│
└── public_html/
    └── estoque/              <-- a pasta pública
        ├── index.php
        ├── sw.js
        ├── manifest.webmanifest
        ├── .htaccess
        ├── assets/
        ├── api/
        └── admin/
```

Pelo Gerenciador de Arquivos do cPanel ou por FTP:

1. Crie `estoque_app` na raiz da conta (no mesmo nível de `public_html`, **não dentro dela**).
2. Copie a pasta `src/` do repositório para dentro de `estoque_app/`.
3. Crie `public_html/estoque/` e copie para lá **todo o conteúdo** da pasta `public/` do repositório.

**Permissões:** pastas `755`, arquivos `644`. É o padrão do cPanel; só confira se algum arquivo ficou `777`.

**Confere:** abra `https://seudominio.com.br/estoque/` no navegador. Tem que aparecer um erro dizendo que falta o `config.php`. Esse erro é o esperado agora. Se aparecer código PHP escrito na tela, a versão do PHP está errada: volte ao início.

---

## Passo 5 — config.php

1. Copie `config.example.php` para `estoque_app/config.php`.
2. Abra e preencha com o banco, usuário e senha do passo 1.
3. Deixe `'forcar_https' => true`.

**Confere:** recarregue `https://seudominio.com.br/estoque/`. Agora tem que aparecer a tela "Quem é você?", ainda sem nome nenhum.

**Confere também:** tente abrir `https://seudominio.com.br/estoque_app/config.php`. Tem que dar erro 404. Se abrir, a pasta está no lugar errado e sua senha está exposta: pare tudo e corrija.

---

## Passo 6 — Criar o administrador

1. Abra `https://seudominio.com.br/estoque/admin/instalar.php`.
2. Crie usuário e senha. **Mínimo 10 caracteres.** Não use a mesma senha do cPanel.
3. **Apague o arquivo `admin/instalar.php` do servidor.**

A página se tranca sozinha depois do primeiro administrador, mas apague mesmo assim: código que não existe não tem falha.

**Confere:** abra `admin/instalar.php` de novo. Tem que dar 404. Depois entre em `admin/` com o usuário criado.

---

## Passo 7 — Cadastrar os funcionários

No painel, aba **Funcionários** → "Novo funcionário". Cadastre os 5, cada um com seu PIN de 4 a 8 dígitos.

- O PIN é guardado só como hash: ninguém, nem você, consegue ler depois. Se alguém esquecer, você define um novo.
- Cada funcionário precisa do PIN **dele**. PIN compartilhado destrói o log, que é o motivo do sistema existir.
- Funcionário nunca é apagado, só fica inativo.

**Confere:** abra `https://seudominio.com.br/estoque/` no celular. Os 5 nomes aparecem. Entre com um PIN e volte.

---

## Passo 8 — Conferir o catálogo

Leia `docs/conferencia-catalogo.md`. Ele lista o que entrou sem conferência:

1. **27 produtos com unidade duvidosa.** Na contagem em papel só havia o número, e a planilha assumiu `UN`. Para frutas, verduras, queijos e peixes isso provavelmente está errado. Corrija no painel, em Produtos.
2. **2 pares possivelmente repetidos.** Se forem o mesmo produto, desative um.
3. **12 produtos marcados como sem validade.** Confira se faz sentido.

> **Corrija as unidades ANTES da virada.** Depois que o produto tiver estoque, o painel trava a troca de unidade, porque mudar `UN` para `KG` reescreveria o sentido de todo o histórico. Com estoque zero, dá para trocar à vontade.

**Opcional, mas recomendado:** preencha o estoque mínimo dos produtos que não podem faltar. Sem mínimo, o painel não avisa quando acabar.

---

## Passo 9 — Backup diário

**Este é o passo que não pode ser pulado.** O trigger do passo 3 não protege contra `DROP TABLE` nem contra você mesmo. O backup, sim.

### 9a. Pasta e credencial

Pelo Gerenciador de Arquivos, crie `/home/SEUUSER/backups_estoque/`.

Crie `/home/SEUUSER/estoque_app/.my.cnf` com:

```ini
[client]
user=SEUUSER_estoqueapp
password=A_SENHA_DO_PASSO_1
```

**Mude a permissão deste arquivo para `600`.** No Gerenciador de Arquivos: clique com o botão direito → Permissões → marque só "Leitura" e "Gravação" do Usuário.

### 9b. Cron

No cPanel, em "Tarefas Cron", adicione uma tarefa diária. Em "Configurações comuns" escolha "Uma vez por dia" e ajuste a hora para a madrugada (ex.: 3h).

No comando, troque `SEUUSER` e o nome do banco:

```
/usr/bin/mysqldump --defaults-extra-file=/home/SEUUSER/estoque_app/.my.cnf --single-transaction --routines --triggers SEUUSER_estoque | gzip > /home/SEUUSER/backups_estoque/estoque-$(date +\%Y\%m\%d).sql.gz && find /home/SEUUSER/backups_estoque -name 'estoque-*.sql.gz' -mtime +30 -delete
```

Detalhes que importam:

- `--triggers` leva os triggers do passo 3 junto. Sem isso, a restauração vem sem a proteção.
- `--single-transaction` tira a cópia sem travar o sistema enquanto os funcionários usam.
- O `\%` escapado é exigência do cron do cPanel. `%` sem a barra quebra o comando.
- `-mtime +30 -delete` apaga o que tem mais de 30 dias. Retenção de 30 dias, como combinado.

**Confere:** rode o comando uma vez à mão (no "Terminal" do cPanel, se o plano tiver, ou espere a primeira execução). Tem que aparecer um arquivo `.sql.gz` na pasta, com mais de alguns KB. **Um arquivo de 0 byte ou de 20 bytes significa que o backup falhou** e o `.my.cnf` está errado.

### 9c. Cópia fora da HostGator

Backup que mora só no servidor não é backup: se a conta cair, ele cai junto.

Este é o elo mais fraco e **exige uma decisão sua**. Em hospedagem compartilhada as opções realistas são:

| Como | Observação |
|---|---|
| **Baixar de fora (recomendado)** | Uma tarefa agendada no seu PC que baixa a pasta `backups_estoque` por FTP uma vez por semana. É o mais confiável, porque não depende da HostGator estar de pé. |
| **Backup do próprio cPanel** | "Assistente de Backup" → backup completo → enviar para um FTP remoto. Configure se você tiver outro FTP. |
| **Download manual** | Toda semana, baixar o `.sql.gz` mais recente. Funciona, mas depende de você lembrar. |

Escolha uma e **faça funcionar antes de liberar o sistema**. Me diga qual você escolheu que eu te ajudo a montar.

### 9d. Teste de restauração — obrigatório antes de ir ao ar

Backup não testado não é backup. Faça isto **uma vez**, agora:

1. No cPanel, crie um banco vazio novo: `SEUUSER_restauro`.
2. Baixe o `.sql.gz` mais recente e descompacte.
3. No phpMyAdmin, selecione `SEUUSER_restauro` → aba **Importar** → envie o `.sql`.
4. Rode nesse banco:
   ```sql
   SELECT COUNT(*) FROM produto;
   SELECT COUNT(*) FROM movimentacao;
   SHOW TRIGGERS LIKE 'movimentacao';
   ```
5. Os números têm que bater com o banco de verdade, e os dois triggers têm que aparecer.
6. **Apague o banco `SEUUSER_restauro`.**

Anote a data em que fez este teste. Refaça a cada 6 meses.

---

## Passo 10 — Dia da virada

1. Escolha a data e **avise os funcionários**: naquele dia ninguém anota mais no papel nem na planilha.
2. Faça a contagem física **anotando quantidade E validade de cada lote**. Um produto com três validades diferentes são três lotes.
3. Lance tudo pelo celular, com ENTRADA, ou pelo painel.
4. Terminada a contagem, arquive a planilha antiga como somente leitura. **Ela não é mais usada para nada.**
5. A partir dali, o banco é a única verdade.

---

## Checklist antes de liberar para os funcionários

- [ ] PHP 8.3 ou mais novo confirmado no cPanel
- [ ] As migrações 001, 002, 003 e 005 rodaram, e a conferência deu 195 produtos
- [ ] Teste do trigger feito, e o 004 rodado se foi aceito
- [ ] `config.php` fora da pasta pública, e a URL dele dá 404
- [ ] Site abre em HTTPS, e HTTP redireciona sozinho
- [ ] `admin/instalar.php` apagado do servidor
- [ ] Os 5 funcionários cadastrados, cada um com PIN próprio
- [ ] As 27 unidades duvidosas conferidas (ANTES de ter estoque)
- [ ] Cron de backup rodando e gerando arquivo com tamanho de verdade
- [ ] Cópia fora da HostGator funcionando
- [ ] Teste de restauração feito e anotado
- [ ] Contagem física da virada lançada
- [ ] Um funcionário fez uma entrada e uma saída de teste, e você viu no painel

---

## Como atualizar depois

1. Baixe a versão nova do repositório.
2. Substitua `estoque_app/src/` e `public_html/estoque/` (menos o `config.php`, que não fica lá).
3. Se vier migração nova, rode no phpMyAdmin, na ordem do número.
4. **Nunca** suba o `config.php` do repositório por cima do seu: ele é o modelo, sem senha.
5. Os arquivos `.css` e `.js` são chamados com `?v=1`. Se você mudar algum deles e o navegador insistir no antigo, suba o número no `index.php` e no `sw.js`.

---

## Se der errado

| Sintoma | Causa provável |
|---|---|
| Tela branca | Erro de PHP. Veja "Erros" no cPanel ou o `error_log` da pasta. |
| "Instalação incompleta: pasta do aplicativo não encontrada" | `estoque_app/src/` não está no lugar do passo 4. |
| "Instalação incompleta: copie config.example.php" | Falta o `config.php` do passo 5. |
| "Erro no servidor" ao gravar | Credencial errada no `config.php`, ou as migrações não rodaram. |
| Funcionário diz que o PIN não funciona | 5 erros bloqueiam por 15 minutos. Veja em Logs → Só as falhas. |
| O app abre mas some o estilo | Os arquivos de `assets/` não subiram. |
