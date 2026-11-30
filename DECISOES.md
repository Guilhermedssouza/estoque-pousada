# DECISOES.md

## Etapa 1 — Esquema do banco (2026-11-09)

### Entregue
- `migrations/001_esquema_inicial.sql` (idempotente, sem trigger/view/CHECK/SUPER)
- `docs/dicionario-de-dados.md`
- `tests/EsquemaPepsTest.php` (4 testes, 27 asserções, passando em MariaDB 10.11 local)
- `sql/teste_trigger_hostgator.sql` (teste de brinquedo para o phpMyAdmin)

### Decisões
- Saldo derivado: `quantidade` com sinal em `movimentacao`, sem coluna de saldo em lote.
- Um lote por (produto, validade). Produto sem validade usa lote sentinela `9999-12-31`.
- FK composta `(lote_id, produto_id)`: banco recusa lote de outro produto.
- `chave_idempotencia` UNIQUE: toque duplo/reenvio do celular não duplica saída.
- `unidade` e `tipo_movimentacao` são tabelas, não ENUM (sem ALTER para incluir unidade nova).
- Limite de tentativas de PIN calculado sobre `log_login` (sem contador mutável).
- "Hoje" sempre em America/Sao_Paulo, calculado no PHP e passado como parâmetro.
- PHP alvo: **8.3 ou mais novo** (dono confirmou que a HostGator fica na versão mais recente. Estável atual: 8.5, php.net em 2026-11-09). Testes locais rodam só em 8.3, então o código evita recursos exclusivos de 8.4/8.5. Não aceitar 8.2 ou menor (suporte de segurança acaba em 2026-12-31). Conferir no cPanel (Selecionar versão do PHP) se o domínio está mesmo em 8.3+.
- Versão do banco: ainda desconhecida. O esquema segue o piso MySQL 5.7 / MariaDB 10.3, que funciona em qualquer servidor atual.
- Unidades: só `UN`=inteiro e `KG`=decimal foram confirmadas. As demais ficam sem decimal até confirmação.

### Premissas a confirmar
- Lote vale até o fim do dia da validade (vencido a partir do dia seguinte).
- `L` e `G` aceitam decimal?
- Sentinela `9999-12-31` para produto sem validade (alternativa: NULL, que exige tratar duplicidade na aplicação).

### Pendências (bloqueiam ou condicionam a etapa 2)
- Versão do MySQL/MariaDB do cPanel (aparece na tela inicial do phpMyAdmin). Não bloqueia: o esquema usa o piso conservador.
- CLAUDE.md não foi encontrado (a pasta conectada só tinha a planilha e os 3 PDFs). As regras vêm do texto do Project.
- Resultado do teste do trigger na HostGator (não bloqueia a etapa 2, mas precisa vir antes da etapa 3) (`sql/teste_trigger_hostgator.sql`). Define se a migração 002 existe.
- Data de virada e quem faz a contagem física.

### Ambiente de desenvolvimento
- Sem Packagist (proxy da nuvem devolve 403): PHPUnit 9.6 via apt, não via Composer.
- MariaDB local 10.11 (não é o do cPanel). Testes não provam compatibilidade com a versão da HostGator.
- Subir MariaDB: `service` não funciona (sem init). Usar `mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld && (nohup mysqld_safe &)`.
- Chrome headless funciona (captura 360x640 testada).

### Próximo passo
Aprovação desta etapa + respostas às pendências. Depois: etapa 2 (limpeza e importação).

## Etapa 2 — Limpeza e importação (iniciada em 2026-11-09)

### Aprovado pelo dono em 2026-11-09 ("pode começar")
- Esquema da etapa 1 aprovado.
- Lote vale até o fim do dia da validade.
- Local = categoria (nenhum produto aparece em dois locais na planilha). Sem `local_id`.
- PHP 8.3 ou mais novo (ver etapa 1).

### Achados nos arquivos
- Planilha: 189 produtos, códigos únicos de 6 dígitos (texto). Só 2 categorias: GELADEIRA / FREEZER (98) e DISPENSA (91).
- Abas "Registro de Movimentações" e "Limpeza" estão vazias. Nenhum estoque mínimo preenchido (todos 0). Nenhum código de barras.
- LIMPEZA: 6 produtos só existem no PDF (000223, 000234, 000112, 000249, 000225, 000240), fora do catálogo.
- PDFs são imagens digitalizadas. A transcrição da planilha bate com a letra à mão na página conferida (Dispensa p.1). Só essa página foi conferida visualmente.
- 144 UN: onde o PDF tinha só o número, a planilha assumiu UN. Não é evidência de que seja UN.
- Possíveis duplicados: 000332 Lasanha / 000037 Massa lasanha. 000308 Geleia de morango / 000029 Geleia morango.
- Código 000000 (Torresmo, "anotado no rodapé") é suspeito.
- 20 produtos com anotação livre fracionada (meio, 1/2, +, aberto). UN só aceita inteiro: falta regra para frasco aberto.
- Hortifrúti (21 itens) não tem data de validade impressa. Forçar data na entrada vai gerar datas inventadas. Dono decide: data estimada ou sem controle.

### Entregue até agora
- `tools/gerar_revisao_catalogo.py` + planilha `Revisao_Catalogo_Pousada.xlsx` (não versionada, é a que o dono preenche).
- `dados/catalogo_bruto.csv`: catálogo cru extraído da planilha (somente leitura, referência).
- Estoques da planilha NÃO serão importados. A contagem física da virada refaz tudo.

### Próximo passo
Dono devolve a planilha de revisão preenchida. Depois: script único de importação (categorias + produtos) e folha de contagem da virada.

## Etapa 3 — API PHP + tela do funcionário (2026-11-09)

### Entregue
- `migrations/002_config_autenticacao.sql` (parâmetros de PIN e validade, idempotente)
- `src/`: Db, Repositorio, ServicoEstoque (PEPS), ServicoAuth, Http, Relogio, Quantidade, Erros, bootstrap
- `public/`: index.php, 6 endpoints em `api/`, app.js, style.css, sw.js, manifest, ícones, .htaccess
- `config.example.php` (o config.php real fica fora do público e fora do Git)
- `tools/capturar_telas.js`: percorre o fluxo no navegador a 360x640 e confere o resultado
- **45 testes PHPUnit passando**, incluindo concorrência com duas conexões

### Decisões
- Quantidade em milésimos inteiros, nunca float: `0,1 + 0,2` em float erra na 3ª casa e isso viraria divergência de saldo.
- `saldo_depois` mostrado ao funcionário é o DISPONÍVEL (sem lote vencido). O vencido vai em campo separado. Antes somava os dois e prometia estoque que não dá para usar.
- Chave de idempotência (UUID do celular) vai só na PRIMEIRA linha de uma saída multi-lote. Repetição derruba a transação inteira, sem deixar linha solta.
- `emTransacao` usa SAVEPOINT quando já há transação aberta, para não derrubar a de fora.
- Toda saída trava os lotes do produto com `SELECT ... FOR UPDATE` antes de ler o saldo.
- Sem Composer no servidor: autoloader próprio de 15 linhas. O proxy da nuvem bloqueia o Packagist de qualquer forma.
- Service worker guarda só a casca. Nunca `/api/`, nunca POST: estoque em cache é estoque errado.
- Login tenta sozinho ao chegar no 4º dígito do PIN, para economizar um toque.
- CSP restritiva: sem script nem estilo embutido na página.

### Testes de mutação (prova de que os testes pegam erro)
Estraguei o código de propósito, uma vez por mutação, em cópia limpa:
inverter o PEPS, tirar a checagem de saldo, liberar lote vencido, tirar o limite de PIN,
escrever UPDATE em movimentacao, aceitar validade passada. **Todas foram pegas.**
Tirar o `FOR UPDATE` NÃO foi pego pelos testes de uma conexão só, e foi por isso que
`ConcorrenciaTest` existe: dois celulares, duas conexões, saída simultânea.

### Defeitos achados e corrigidos
- A camada "Aguarde..." tinha `hidden` mas `display:flex` no CSS vencia o `display:none`. Ficava invisível e engolia TODO toque do funcionário. O app seria inutilizável no celular. Achado pelo teste de navegador, não por leitura do código.
- `saldo_depois` somava lote vencido (ver acima).

### Limites conhecidos
- O campo nativo de data segue o idioma do CELULAR, não da página. Num aparelho em inglês aparece MM/DD/AAAA. Por isso existe a confirmação grande em dd/mm/aaaa logo abaixo, que sempre mostra o formato brasileiro.
- Testado em PHP 8.3 e MariaDB 10.11 locais. Não prova a HostGator.
- Painel admin (etapa 5) ainda não existe: cadastro de produto, funcionário e PIN é por SQL até lá.
- Trigger de append-only ainda não confirmado na HostGator. Hoje a garantia é a aplicação + o teste que varre o código.

### Próximo passo
Decidir o painel (ver conversa sobre planilha x painel) e fazer a etapa 2 terminar: a planilha de revisão preenchida.

## Etapas 2 e 5 — Catálogo, painel admin e publicação (2026-11-09, fim do dia)

### Decidido pelo dono nesta sessão
- **Descarte por vencimento sai da tela do funcionário.** Vira ação exclusiva do responsável, no painel. O controle de validade CONTINUA em todo produto; só o botão saiu. O endpoint do funcionário recusa o tipo `DESCARTE_VENCIMENTO` de propósito: deixar aberto permitiria sumir com estoque vencido sem o responsável saber.
- **Catálogo não passa por planilha de revisão.** O dono não quis preencher 189 linhas. Importação automática com as unidades como estão, e correção no painel.
- **Layout: só o celular.** A tela do funcionário mantém formato de celular em qualquer aparelho. A versão de computador do sistema é o painel admin, que já é layout largo. Decisão tomada pelo dono depois de ver as duas lado a lado.
- **Nada de planilha espelhando o banco.** O dono perguntou se a planilha podia acompanhar o MySQL para ter gráfico bonito. Recusado, com o motivo: duas fontes de verdade, e alguém vai editar a planilha. O gráfico virou o painel admin, que lê o banco ao vivo, mais exportação CSV sob demanda (mão única). Se ele ainda quiser depois de usar o painel, fica para a etapa 7 como cópia só-leitura.

### Decisões técnicas
- **Painel conta, não soma.** Somar 10 KG de arroz com 36 UN de ovos dá 46 de nada. Os gráficos contam produtos e lotes. Quantidade só aparece quando é de um produto só.
- **Gráficos em SVG escrito à mão**, sem biblioteca de CDN: a CSP só aceita script do próprio servidor, e assim o painel abre sem internet externa. Paleta `#0e8a67` / `#b45309`, validada para daltonismo (ΔE 9,9 em deuteranopia), com rótulo direto em cada barra.
- **Unidade trava quando o produto tem estoque.** Trocar `UN` por `KG` reescreveria o sentido de todo o histórico. Com saldo zero, libera.
- **Migração de dados separada das de esquema.** Arquivos com `_dados_` no nome não entram na suíte comum: os códigos reais (000000 em diante) esbarravam nos produtos inventados dos testes. O catálogo tem `CatalogoTest`, com banco próprio.
- **Os testes agora rodam COM o trigger de append-only ativo** (migração 004 entra na suíte). Isso provou que o `ConcorrenciaTest` limpava a base com `DELETE FROM movimentacao` — o que o trigger, com razão, bloqueia. Teste reescrito para usar produto novo a cada caso.
- **`instalar.php` cria o primeiro admin e se tranca** quando já existe um. Ainda assim o DEPLOY.md manda apagar: código que não existe não tem falha.

### Defeitos achados e corrigidos nesta sessão
- Camada "Aguarde..." com `hidden` mas `display:flex`: invisível e engolindo TODO toque. O app seria inutilizável no celular. Achado pelo teste de navegador, não por leitura de código.
- `saldo_depois` somava lote vencido: dizia "22 UN" quando só 16 davam para usar.
- Migrações terminam com consultas de conferência (`SELECT`, `SHOW TRIGGERS`); o aplicador usava `exec()` e o resultado não consumido travava o comando seguinte.
- Teste de acentuação dava falso positivo: a collation do banco trata `Ã` como `A`, então o `LIKE` casava com tudo. Refeito com comparação por byte.

### Pendências
- **Versão do MySQL/MariaDB do cPanel.** Não bloqueia: o esquema usa o piso MySQL 5.7 / MariaDB 10.3.
- **Teste do trigger na HostGator.** Agora importa mais: a API já está escrita e, sem o trigger, o append-only depende só da aplicação. `sql/teste_trigger_hostgator.sql`.
- **Cópia do backup fora da HostGator.** O DEPLOY.md lista três caminhos; o dono precisa escolher um. É o elo mais fraco.
- **27 unidades duvidosas** em `docs/conferencia-catalogo.md`, para corrigir no painel ANTES da virada.
- **Data da virada e quem faz a contagem física.**
- **Revisão de segurança** por agente separado: disparada nesta sessão.
- `tools/gerar_revisao_catalogo.py` ficou sem uso quando o dono dispensou a planilha de revisão. Mantido no repositório caso ele mude de ideia.

### Próximo passo
Resultado da revisão de segurança, depois publicação pelo DEPLOY.md.

## Fechamento da sessão (2026-11-09, noite)

### Auditoria de segurança — feita por mim, NÃO é a independente
O CLAUDE.md exige revisão "por um agente separado, que não viu o código sendo escrito". Um agente desses foi disparado e **o dono o interrompeu**. Como o crédito na nuvem é limitado, não abri outro sem pedido. Então **a etapa 6 continua em aberto**: a auditoria abaixo fui eu quem fiz, e eu escrevi o código que auditei. Vale como varredura, não como revisão independente.

Verificado com curl contra o servidor rodando, e sem achado:
- endpoint sem login devolve 401, inclusive os do painel
- sessão de funcionário não alcança nenhum endpoint de admin (testado em painel, funcionários, logs, cadastro e descarte)
- POST sem token CSRF, ou com token errado, é recusado
- injeção por URL (aspas, UNION, DROP, ponto-e-vírgula, inteiro gigante) cai no filtro de tipo e não chega ao SQL; a tabela `produto` continuou intacta depois das tentativas
- curinga de LIKE escapado: buscar por `%` devolve zero, não a lista inteira
- nenhuma resposta vaza caminho de arquivo, SQL ou stack trace
- `instalar.php` se recusa a criar um segundo admin
- trigger barra UPDATE e DELETE em `movimentacao`

Corrigido na auditoria:
- `X-Powered-By` entregava a versão exata do PHP
- `display_errors` não estava explicitamente desligado
- a lista do funcionário cortava em 50 sem avisar: com 195 produtos, quem procurava um do fim do alfabeto concluía que ele não existia

### Desempenho
Teste de carga com 195 produtos, 1080 lotes e 5400 movimentações (cerca de dois anos de uso): o painel levava **458 ms**. O otimizador varria a tabela inteira de movimentação porque o filtro por faixa de validade não tinha índice utilizável. Migração 005 resolveu: **18 ms**. Tudo o mais já estava abaixo de 10 ms.

### Defeitos de tela achados pelo navegador
- Filtro de categoria rolava na horizontal e a terceira categoria (LIMPEZA) ficava fora da tela, sem pista de que existia. Agora quebra linha.

### Estado final
- 54 testes PHPUnit passando (318 asserções)
- Os dois roteiros de navegador passam ponta a ponta contra o catálogo real de 195 produtos, com os triggers ativos

### O que falta, e só o dono pode fazer
1. Versão do PHP no cPanel (precisa ser 8.3+)
2. Teste do trigger na HostGator (`sql/teste_trigger_hostgator.sql`)
3. Escolher como guardar o backup fora da HostGator
4. Corrigir as 27 unidades duvidosas ANTES da virada
5. Data da virada e quem faz a contagem
6. A revisão de segurança independente (etapa 6)

## 13/11/2026 - Funcionário não vê quantidade de estoque
- Decisão do dono: só o administrador vê saldo. O funcionário vê nome, categoria, unidade e, quando existe, o aviso "tem vencido".
- Feito: `src/VisaoFuncionario.php` (lista branca) usada por `api/produtos.php`, `produto.php` e `movimentacao.php`. A recusa por saldo vira mensagem genérica, sem número. Tela do celular sem "Disponível", sem tabela de lotes e sem "Saldo agora". O serviço continua devolvendo tudo (o painel admin e os testes usam). Cache do celular subiu para v2.
- Teste: `VisaoFuncionarioTest` varre as respostas atrás de chaves de saldo/lote.
- Limite que continua: tentar uma saída e ser recusado ainda diz que não há o suficiente. Não dá para evitar sem deixar o funcionário retirar mais do que existe. Tentativas recusadas não são registradas no log (pendência opcional, caso o dono queira ver quem tenta tirar sem saldo).

## 19/11/2026 - Filtro de categoria no painel admin
- Pedido do dono: filtro NO CABEÇALHO da coluna Categoria (tela Produtos do painel), não abas. Clicar em "Categoria ▾" abre Todas / DISPENSA / GELADEIRA / FREEZER / LIMPEZA; o botão fica verde com filtro ativo; com filtro sem resultado o cabeçalho continua para poder limpar.
- As abas feitas antes (celular e painel) foram desfeitas a pedido: nada mais mudou. Cache do painel subiu para ?v=2.

## 30/11/2026 - Ajustar estoque pelo painel + conferência para imprimir/PDF

### Pedido do dono
"Editar a quantidade direto" no painel, e imprimir/baixar em PDF o estoque com uma parte para o funcionário anotar a contagem física.

### Recusado como pedido, feito do jeito que não quebra o log
Não existe campo que sobrescreve saldo. Isso violaria o append-only que o
próprio projeto exige (saldo é soma de movimentação, nunca coluna gravável).
Em vez disso:
- **Novo endpoint `api/admin/ajustar.php`**, só plumbing fino sobre
  `ServicoEstoque::registrarAjuste()` (já existia, já testado em
  `EstoquePepsTest`, nunca tinha endpoint nem tela). Exige motivo obrigatório,
  bloqueia saldo negativo, grava em `log_admin`.
- **Novo endpoint `api/admin/lotes.php`**: só admin, devolve os lotes do
  produto (saldo e validade) sem o filtro que a tela do funcionário usa —
  é o que alimenta a gaveta de ajuste.
- **Botão "Ajustar" na tela Produtos** (ao lado de "Editar"): escolhe o
  lote, digita a quantidade do ajuste (positivo ou negativo) e o motivo.
  Vira uma movimentação AJUSTE, nunca um UPDATE.
- **Produto sem nenhum lote ainda**: o botão avisa e não deixa ajustar.
  Criar o primeiro lote é "Entrada" pelo celular ou "Estoque inicial" da
  virada — não reconstruí essa lógica (confirmação de validade distante,
  etc.) dentro do ajuste só para preencher esse caso, que é raro e já
  tem caminho certo.

### PDF sem biblioteca no servidor
PDF gerado em PHP (dompdf etc.) pede extensão que hospedagem compartilhada
nem sempre libera, e não dá para testar na VM de desenvolvimento se vai
funcionar na HostGator. Em vez disso: **`admin/relatorio_estoque.php`**,
página HTML só leitura (exige sessão de admin, sem exceção), com
`assets/relatorio.css` e `assets/relatorio.js` próprios (nada de estilo/script
embutido — a CSP do projeto não aceita). O funcionário/responsável aperta
"Imprimir / salvar em PDF" e usa o "Salvar como PDF" do próprio navegador.

- Agrupado por categoria, na mesma ordem do painel.
- Colunas: Código, Produto (com aviso se tem vencido), Unidade, **Saldo no
  sistema**, e duas colunas em branco — **Contagem física** e
  **Observação** — para o funcionário preencher à mão.
- Campo "Responsável pela contagem" e "Data" no topo, e uma seção de
  "Observações gerais" no fim (linhas em branco).
- Filtro por categoria e por busca, herdado do que já estava filtrado na
  tela Produtos (o botão "Imprimir estoque" monta a URL com o que está na
  tela).
- `@media print` evita quebrar linha de tabela entre páginas e some com o
  botão. Testado renderizando com `php -S` local — HTTP 200, filtro bate,
  e sem sessão devolve 401 em JSON (não vaza produto nenhum na tela).

### Testado nesta sessão
- MariaDB instalado do zero no container (não veio pronto; `apt-get install
  mariadb-server` + `mysqld_safe` manual, porque não tem systemd aqui).
  Composer não tem acesso à Packagist no proxy da nuvem (403); o PHPUnit
  9.6.17 que já vinha pelo `apt` serviu — mesma faixa `^9.6` do `composer.json`.
- As 65 suítes PHPUnit existentes continuam passando (nenhuma mudança na
  camada de serviço, só endpoint novo + tela).
- Testado via `curl` contra `php -S` local com banco semeado por
  `tools/semear_dev.php`: ajuste sem motivo falha, ajuste válido grava e
  muda o saldo, ajuste que zeraria abaixo de zero falha, e o log_admin
  grava a linha certa (acentuação/travessão conferidos em hexadecimal,
  não só visualmente).

### Pendências (sem mudança nesta sessão)
- Revisão de segurança independente (etapa 6) continua em aberto.
- Teste do trigger append-only na HostGator de verdade continua em aberto.
- Próximo passo de sempre: versão do PHP/MySQL do cPanel, data da virada.

### Ajuste pedido na mesma sessão: tirar a trave de "sem lote não ajusta"
Pedido do dono depois de ver a trave: "não precisa colocar essa trave do
limite". Não virou um bypass sem checagem — isso teria violado o
Requisito 12 (recusar data vencida, confirmar data longe demais) só porque
é o admin digitando. Em vez disso:
- **Novo endpoint `api/admin/estoque_inicial.php`**: plumbing fino sobre
  `ServicoEstoque::registrarEntrada(tipo: ESTOQUE_INICIAL)`, que já existia
  e já era usada pelo `tools/semear_dev.php`, mas nunca tinha endpoint.
  Mesmo fluxo de confirmação de data que o celular usa: `PrecisaConfirmar`
  vira HTTP 409 com `confirmar:true`, o front reenvia com a MESMA chave de
  idempotência e `confirmado:true`.
- **No painel**, quando "Ajustar" acha um produto sem nenhum lote, agora
  abre "Lançar estoque inicial" em vez de travar: pede validade (se o
  produto controla validade) e quantidade. Se a data for longe demais,
  usa `window.confirm()` nativo do navegador para a segunda confirmação —
  não criei uma segunda gaveta custom só para esse caso raro.
- Testado via curl: data vencida recusa, data longe demais pede
  confirmação (409), confirmando com a mesma chave grava, produto sem
  controle de validade aceita sem data. As 65 suítes PHPUnit continuam
  passando (nenhuma mudança na camada de serviço).

### Ajuste pedido de novo: entrada nova mesmo quando o produto já tem lote
Dono confirmou que quer lançar lote novo com validade pelo painel mesmo
quando o produto já tem estoque (ex.: chegou mais um lote de validade
diferente), não só no caso de produto zerado.
- `api/admin/estoque_inicial.php` virou **`api/admin/entrada.php`**: o
  servidor decide o tipo da movimentação olhando o banco NA HORA de
  gravar (ESTOQUE_INICIAL se o produto não tem nenhum lote, ENTRADA se já
  tem) — não confia no que o navegador viu quando abriu a gaveta, que
  pode estar desatualizado.
- Botão "Nova entrada" na tela Produtos, sempre disponível, ao lado de
  "Editar" e "Ajustar". Mesma validação de data de sempre.
- "Ajustar" continua só para corrigir quantidade de lote que já existe;
  se o produto não tiver nenhum lote, cai automaticamente em "Nova
  entrada" (mesma tela, não precisa decidir qual botão apertar).
- Testado via curl: produto sem lote grava ESTOQUE_INICIAL; produto que
  já tinha lote, com validade diferente, grava ENTRADA e cria um
  segundo lote ao lado do primeiro. As 65 suítes continuam passando.
