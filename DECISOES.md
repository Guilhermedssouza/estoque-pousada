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
