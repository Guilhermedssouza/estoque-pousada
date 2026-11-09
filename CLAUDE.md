# PROJETO: Controle de Estoque da Pousada (web mobile + MySQL, HostGator)

## Contexto
Sou Guilherme (marca IntelligentFlow). Estou construindo o controle de estoque de alimentos, leites e limpeza de uma pousada. Os funcionários registram ENTRADA e SAÍDA pelo celular e tudo vai para um banco MySQL, com log de quem fez, quando e o quê. Hospedagem: HostGator compartilhada (PHP + MySQL, sem Node). O projeto dura várias sessões: mantenha continuidade e registre decisões no repositório (arquivo DECISOES.md).

## Decisões já tomadas
- 5 funcionários usam o sistema. Mais 1 conta de administrador (eu).
- Produtos TÊM validade: controle por lote e vencimento, com saída PEPS (primeiro que vence, primeiro que sai).
- Sem código de barras. Busca por nome e filtro por categoria.
- Unidades: o sistema aceita todas (UN, KG, PCT, CX, PC, PORÇÃO, PEÇA, G, POTE, BANDEJA, L etc.), mas o uso real é quase só UN e KG. Itens em KG aceitam decimais (ex.: 2,5); itens em UN só inteiros.
- Fora de escopo por enquanto: integração com WhatsApp/n8n, múltiplos locais de estoque avançados, relatórios financeiros.

## Origem dos dados (uso único)
- A planilha e os PDFs (pasta dados/) NÃO são o sistema. São material de partida, usado uma única vez para carregar o MySQL.
- Depois da importação, a única fonte de verdade é o banco MySQL da HostGator. Nenhuma tela, rotina ou relatório lê ou grava na planilha. Sem sincronização.
- dados/Controle_Estoque_Pousada_CORRIGIDO.xlsx: 189 produtos (Cód. de 6 dígitos, nome, unidade, categoria). Popula só a tabela de produtos. Fórmulas e abas não são reaproveitadas.
- dados/Dispensa.pdf, dados/GELADEIRA-FREEZER-19-05.pdf, dados/LIMPEZA-COZINHA-19-05.pdf: contagens manuais antigas, usadas só como conferência.
- Manter os códigos de 6 dígitos como identificador de referência.
- Entregar um script de importação único e um roteiro de conferência (banco x contagem física) antes de liberar para os funcionários.
- Na virada, a planilha é arquivada como somente leitura. Definir data de virada com contagem física única nesse dia.

## Requisitos funcionais
1. Tela do funcionário (celular, PWA instalável): escolher o nome, digitar PIN, escolher produto, tocar em ENTRADA ou SAÍDA, informar quantidade, confirmar. Menor número de toques possível, letras grandes, uso com uma mão.
2. ENTRADA de produto com validade: pedir a data de vencimento e criar um lote. Produto marcado como "sem validade" (ex.: sabão, detergente) não pede data.
3. SAÍDA: o sistema consome automaticamente o lote que vence primeiro (PEPS). O funcionário não escolhe lote.
4. Lote vencido não pode ser consumido em saída normal. Só sai por movimentação do tipo "Descarte por vencimento", registrada com o funcionário.
5. Alertas no painel: lotes vencendo em até 7 dias (prazo configurável), lotes vencidos ainda em estoque, produtos abaixo do estoque mínimo.
6. Cada movimentação grava: produto, lote, tipo, quantidade, funcionário, data/hora (UTC, exibido em America/Sao_Paulo), observação.
7. Tipos de movimentação: Entrada, Saída, Estoque inicial, Ajuste (motivo obrigatório), Descarte por vencimento.
8. Tabela de movimentações é APPEND-ONLY: nunca UPDATE nem DELETE. Erro se corrige com movimentação contrária. Saldo derivado da soma por lote.
9. Bloquear saída maior que o saldo disponível (lotes não vencidos).
10. Painel admin (login separado): saldo por produto/categoria/lote, histórico filtrável (funcionário, produto, categoria, data), cadastro de produtos e funcionários, definição de estoque mínimo, exportação CSV.
11. Funcionário: nome, PIN com hash, ativo/inativo. Nunca apagar funcionário, para preservar o log.
12. Validação da data de vencimento na entrada: não aceitar data já vencida e pedir confirmação se a data passar do prazo máximo plausível para aquele produto (ex.: laticínio com validade além de 1 ano). Mostrar a data digitada em formato grande (dd/mm/aaaa) com botão "Confirmar" antes de gravar.

## Regras de dados
- Unidades da planilha estão bagunçadas (144 de 189 como UN, provavelmente errado). Propor normalização e pedir minha confirmação item a item. Não adivinhar.
- A contagem inicial da virada será refeita fisicamente, anotando quantidade E validade de cada lote. Os PDFs antigos servem só de conferência. O estoque inicial entra como movimentação "Estoque inicial", um lote por validade encontrada.
- Anotações livres nos PDFs ("2 kl", "3 kl + 1", "1 fechado") e qualquer dado ilegível: marcar como DÚVIDA e não inventar.
- Nenhum produto tem estoque mínimo hoje. Gerar uma lista para eu preencher.

## Segurança (obrigatória, não opcional)
- PDO com prepared statements em todas as consultas. Validação de entrada no servidor.
- PIN e senha admin com password_hash. Limite de tentativas de PIN por funcionário e por IP, com bloqueio temporário.
- Sessão com cookie httponly, secure e samesite. Proteção CSRF. HTTPS forçado.
- Credenciais do banco fora da pasta pública. Nada de senha no código nem no Git (usar config.example.php).
- Usuário MySQL exclusivo da aplicação, com o mínimo de permissões.
- Imutabilidade do log: trigger no MySQL que bloqueia UPDATE e DELETE em movimentações, se a HostGator permitir; se não permitir, bloquear na aplicação e me avisar da limitação.
- Log de login (sucesso e falha) e de ações do admin.
- BACKUP: exportação diária automática do MySQL por cron no cPanel, com cópia armazenada fora da HostGator, retenção de pelo menos 30 dias, e teste de restauração documentado antes de ir ao ar.
- Revisão de segurança por um agente separado, que não viu o código sendo escrito.

## Ambiente de desenvolvimento (Claude Code na nuvem)
- Você roda numa VM Ubuntu com PHP 8.3 e sem acesso à HostGator. Nunca peça nem grave credenciais da HostGator no repositório.
- Escreva código compatível com a versão de PHP e MySQL/MariaDB do meu cPanel (informada abaixo). Não use recursos mais novos que ela, mesmo que a VM suporte.
- Teste sempre contra MariaDB local: a cada sessão rode `service mariadb start`, confirme `php -m | grep pdo_mysql` e instale a extensão se faltar.
- Todo SQL deve rodar no phpMyAdmin da HostGator. Entregue migrações numeradas (001_...sql, 002_...sql), idempotentes, sem depender de privilégios de SUPER.
- Testes automatizados (PHPUnit) obrigatórios para: PEPS por lote, bloqueio de saída acima do saldo, bloqueio de lote vencido, append-only, validação de vencimento, limite de tentativas de PIN. Nada é "pronto" sem teste passando.
- Se conseguir rodar um navegador headless, teste a tela do funcionário em viewport de celular (360x640) e me mostre capturas. Se não conseguir, me diga.
- Commit ao fim de cada etapa e antes de qualquer mudança grande. Trabalhe em etapas pequenas, porque meu crédito na nuvem é limitado.
- Deploy é manual. Ao fim, gerar DEPLOY.md com o passo a passo exato (ordem dos SQLs, arquivos a copiar, permissões, cron de backup).
- Versão PHP/MySQL do meu cPanel:
  - **PHP: 8.3 ou mais novo.** O dono informou que mantém a versão mais recente. A estável atual é a 8.5 (php.net, nov/2026). O código evita recursos exclusivos de 8.4 e 8.5, porque a VM de desenvolvimento só tem 8.3 e não dá para testar neles. **Conferir no cPanel, em "Selecionar versão do PHP", que o domínio está mesmo em 8.3+**: 8.2 perde o suporte de segurança em 31/12/2026 e o código não roda nela.
  - **MySQL/MariaDB: ainda desconhecido.** Não bloqueia nada: todo o SQL é escrito para o piso MySQL 5.7 / MariaDB 10.3, sem CHECK, sem função de janela e sem privilégio SUPER. A versão aparece na tela inicial do phpMyAdmin e no passo 0 de `sql/teste_trigger_hostgator.sql`.

## Restrições técnicas
- PHP + MySQL/MariaDB, sem Node nem dependência que exija SSH no servidor.
- Front responsivo em HTML/CSS/JS simples + manifest/service worker, sem build complexo.
- Entregar código completo, sem trechos omitidos.

## Como trabalhar (uma etapa por vez, esperando minha aprovação)
1. Esquema do banco (migração 001) + dicionário de dados, incluindo lotes e PEPS, com teste.
2. Limpeza e importação: catálogo normalizado + estoque inicial.
3. API PHP (endpoints, validação, autenticação, lógica PEPS).
4. Tela mobile do funcionário.
5. Painel admin.
6. Revisão de segurança e testes por agente separado.
7. DEPLOY.md + backup diário automático + teste de restauração + teste com funcionários reais.
Sem agentes em paralelo antes de esquema e contrato da API aprovados.

## Estilo
Seja direto. Antes de concordar com uma decisão minha, teste-a e aponte o ponto fraco. Se algo não vai funcionar, diga na primeira frase. Não invente dados: o que não souber, pergunte. Ao fim de cada etapa, registre decisões, pendências e próximo passo em DECISOES.md.

## Perguntas em aberto
- Geladeira, freezer, dispensa e limpeza são locais físicos separados (o mesmo produto pode estar em dois) ou só categorias?
- A HostGator aceita criar triggers no meu plano? (testar cedo com um trigger de brinquedo no phpMyAdmin)
- Qual a data de virada e quem faz a contagem física?
