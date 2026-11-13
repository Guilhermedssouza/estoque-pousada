-- =====================================================================
--  CONTROLE DE ESTOQUE DA POUSADA — INSTALAÇÃO COMPLETA DO BANCO
-- =====================================================================
--
--  COMO RODAR
--  1. No cPanel, crie o banco e o usuário da aplicação.
--  2. Abra o phpMyAdmin e clique no NOME DO BANCO, na coluna da esquerda.
--  3. Aba "Importar" -> escolha este arquivo -> Executar.
--     (ou aba "SQL" -> cole tudo -> Executar)
--
--  Pode rodar mais de uma vez sem medo: nada é duplicado e nada é apagado.
--
--  AO TERMINAR, me mande o que apareceu. O final do arquivo mostra:
--    - a contagem de produtos, que tem que dar 195
--    - os produtos por categoria
--    - os dois triggers de proteção
--
--  SE DER ERRO NA PARTE 5 (a última), está tudo bem:
--  significa que esta hospedagem não deixa criar trigger. As partes 1 a 4
--  já terão sido aplicadas e o sistema funciona do mesmo jeito — a trava
--  passa a valer só na aplicação. Me mande o número do erro.
--  Erros esperados nesse caso: #1142 ou #1419.
--
--  NÃO cadastre produto à mão no painel antes de rodar isto: o painel
--  sugere código pelo maior existente e pode ocupar um código da planilha.
--
--  Gerado por tools/gerar_sql_unico.py a partir de migrations/.
-- =====================================================================


SET NAMES utf8mb4;


-- =====================================================================
-- PARTE 1 de 5 — Tabelas
-- (de migrations/001_esquema_inicial.sql)
-- =====================================================================

-- ---------------------------------------------------------------------
-- Unidades. Tabela (não ENUM) para o admin poder incluir novas sem ALTER.
-- permite_decimal: 1 aceita quantidade fracionada (ex.: 2,5 KG).
-- Confirmado pelo dono: UN = inteiro, KG = decimal. As demais ficam em 0
-- (conservador: recusa fração) até confirmação.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS unidade (
  sigla           VARCHAR(10) NOT NULL,
  nome            VARCHAR(40) NOT NULL,
  permite_decimal TINYINT(1)  NOT NULL DEFAULT 0,
  PRIMARY KEY (sigla)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO unidade (sigla, nome, permite_decimal) VALUES
  ('UN',      'Unidade', 0),
  ('KG',      'Quilograma', 1),
  ('G',       'Grama', 0),
  ('L',       'Litro', 0),
  ('PCT',     'Pacote', 0),
  ('CX',      'Caixa', 0),
  ('PC',      'Peça', 0),
  ('PORÇÃO',  'Porção', 0),
  ('PEÇA',    'Peça (inteira)', 0),
  ('POTE',    'Pote', 0),
  ('BANDEJA', 'Bandeja', 0);

-- ---------------------------------------------------------------------
-- Categorias. Sem seed: vêm da planilha, na etapa 2.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categoria (
  id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome  VARCHAR(60)       NOT NULL,
  ativo TINYINT(1)        NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categoria_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Produtos. codigo é CHAR(6) (texto) para preservar zeros à esquerda.
-- controla_validade = 0 (ex.: sabão) usa um único lote sentinela, ver lote.
-- validade_max_dias: prazo máximo plausível para pedir confirmação na
-- entrada. NULL = sem limite configurado.
-- estoque_minimo: NULL = sem mínimo definido (situação atual de todos).
-- Produto nunca é apagado, só desativado.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS produto (
  id                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  codigo             CHAR(6)           NOT NULL,
  nome               VARCHAR(150)      NOT NULL,
  categoria_id       SMALLINT UNSIGNED NOT NULL,
  unidade_sigla      VARCHAR(10)       NOT NULL,
  controla_validade  TINYINT(1)        NOT NULL DEFAULT 1,
  validade_max_dias  SMALLINT UNSIGNED NULL,
  estoque_minimo     DECIMAL(12,3)     NULL,
  ativo              TINYINT(1)        NOT NULL DEFAULT 1,
  criado_em          DATETIME          NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_produto_codigo (codigo),
  KEY ix_produto_nome (nome),
  KEY ix_produto_categoria (categoria_id),
  CONSTRAINT fk_produto_categoria FOREIGN KEY (categoria_id) REFERENCES categoria (id),
  CONSTRAINT fk_produto_unidade   FOREIGN KEY (unidade_sigla) REFERENCES unidade (sigla)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Funcionários. Nunca apagar (preserva o log). PIN guardado só como hash.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS funcionario (
  id        SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome      VARCHAR(60)       NOT NULL,
  pin_hash  VARCHAR(255)      NOT NULL,
  ativo     TINYINT(1)        NOT NULL DEFAULT 1,
  criado_em DATETIME          NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_funcionario_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Administradores (login separado dos funcionários).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS administrador (
  id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario    VARCHAR(60)       NOT NULL,
  senha_hash VARCHAR(255)      NOT NULL,
  ativo      TINYINT(1)        NOT NULL DEFAULT 1,
  criado_em  DATETIME          NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_administrador_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Lotes: um lote por (produto, validade). Entrar duas vezes com a mesma
-- validade reaproveita o lote. Linhas desta tabela nunca são alteradas:
-- o saldo NÃO mora aqui, é sempre a soma de movimentacao.quantidade.
-- A tabela existe também como âncora de bloqueio (SELECT ... FOR UPDATE)
-- para saídas concorrentes do mesmo produto.
-- Produto sem validade: um único lote com validade 9999-12-31 (sentinela).
-- UNIQUE (id, produto_id) permite a FK composta de movimentacao, que
-- impede gravar movimentação cujo lote pertence a outro produto.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS lote (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  produto_id INT UNSIGNED NOT NULL,
  validade   DATE         NOT NULL,
  criado_em  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lote_produto_validade (produto_id, validade),
  UNIQUE KEY uq_lote_id_produto (id, produto_id),
  CONSTRAINT fk_lote_produto FOREIGN KEY (produto_id) REFERENCES produto (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tipos de movimentação. sinal: 1 = quantidade positiva, -1 = negativa,
-- 0 = qualquer sinal (Ajuste). A aplicação valida o sinal contra esta tabela.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tipo_movimentacao (
  codigo VARCHAR(20) NOT NULL,
  nome   VARCHAR(40) NOT NULL,
  sinal  TINYINT     NOT NULL,
  PRIMARY KEY (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tipo_movimentacao (codigo, nome, sinal) VALUES
  ('ENTRADA',             'Entrada',                  1),
  ('SAIDA',               'Saída',                   -1),
  ('ESTOQUE_INICIAL',     'Estoque inicial',          1),
  ('AJUSTE',              'Ajuste',                   0),
  ('DESCARTE_VENCIMENTO', 'Descarte por vencimento', -1);

-- ---------------------------------------------------------------------
-- Movimentações: APPEND-ONLY. Nunca UPDATE nem DELETE.
-- quantidade tem SINAL: entradas positivas, saídas negativas.
-- Saldo do lote = SUM(quantidade) onde lote_id = X.
-- criado_em: UTC, enviado pela aplicação (gmdate). Exibir em America/Sao_Paulo.
-- Quem fez: funcionario_id OU administrador_id (exatamente um, validado
-- pela aplicação). Estoque inicial, Ajuste e Descarte podem vir do admin.
-- observacao: obrigatória para AJUSTE (validado pela aplicação).
-- estorna_id: aponta a movimentação corrigida, para rastrear o erro.
-- chave_idempotencia: UUID gerado no celular a cada tela de confirmação.
-- Toque duplo ou reenvio do service worker não gera saída duplicada.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS movimentacao (
  id                 BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
  produto_id         INT UNSIGNED      NOT NULL,
  lote_id            INT UNSIGNED      NOT NULL,
  tipo               VARCHAR(20)       NOT NULL,
  quantidade         DECIMAL(12,3)     NOT NULL,
  funcionario_id     SMALLINT UNSIGNED NULL,
  administrador_id   SMALLINT UNSIGNED NULL,
  criado_em          DATETIME          NOT NULL,
  observacao         VARCHAR(500)      NULL,
  estorna_id         BIGINT UNSIGNED   NULL,
  chave_idempotencia CHAR(36)          NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mov_idempotencia (chave_idempotencia),
  KEY ix_mov_lote_produto (lote_id, produto_id),
  KEY ix_mov_produto_data (produto_id, criado_em),
  KEY ix_mov_func_data (funcionario_id, criado_em),
  KEY ix_mov_data (criado_em),
  CONSTRAINT fk_mov_lote_produto FOREIGN KEY (lote_id, produto_id) REFERENCES lote (id, produto_id),
  CONSTRAINT fk_mov_tipo         FOREIGN KEY (tipo)             REFERENCES tipo_movimentacao (codigo),
  CONSTRAINT fk_mov_funcionario  FOREIGN KEY (funcionario_id)   REFERENCES funcionario (id),
  CONSTRAINT fk_mov_admin        FOREIGN KEY (administrador_id) REFERENCES administrador (id),
  CONSTRAINT fk_mov_estorna      FOREIGN KEY (estorna_id)       REFERENCES movimentacao (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Log de login (sucesso e falha). Também serve de base para o limite de
-- tentativas: contar falhas recentes por usuário e por IP, sem contador
-- mutável. ip em formato binário (inet_pton).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS log_login (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  papel      VARCHAR(15)     NOT NULL,
  usuario_id INT UNSIGNED    NULL,
  ip         VARBINARY(16)   NOT NULL,
  sucesso    TINYINT(1)      NOT NULL,
  criado_em  DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY ix_login_usuario (papel, usuario_id, criado_em),
  KEY ix_login_ip (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Log de ações do admin (cadastro, edição, exportação, etc.).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS log_admin (
  id               BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
  administrador_id SMALLINT UNSIGNED NOT NULL,
  acao             VARCHAR(60)       NOT NULL,
  entidade         VARCHAR(40)       NULL,
  entidade_id      BIGINT UNSIGNED   NULL,
  detalhes         VARCHAR(1000)     NULL,
  ip               VARBINARY(16)     NOT NULL,
  criado_em        DATETIME          NOT NULL,
  PRIMARY KEY (id),
  KEY ix_logadmin_admin_data (administrador_id, criado_em),
  CONSTRAINT fk_logadmin_admin FOREIGN KEY (administrador_id) REFERENCES administrador (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Configurações. Só o que o projeto já definiu.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS config (
  chave         VARCHAR(60)  NOT NULL,
  valor         VARCHAR(255) NOT NULL,
  atualizado_em DATETIME     NULL,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO config (chave, valor) VALUES ('alerta_vencimento_dias', '7');


-- =====================================================================
-- PARTE 2 de 5 — Parâmetros de PIN e validade
-- (de migrations/002_config_autenticacao.sql)
-- =====================================================================

INSERT IGNORE INTO config (chave, valor) VALUES
  ('pin_max_tentativas',       '5'),
  ('pin_janela_minutos',       '15'),
  ('ip_max_tentativas',        '20'),
  ('ip_janela_minutos',        '15'),
  ('validade_max_dias_padrao', '1095'),
  ('sessao_minutos',           '720');


-- =====================================================================
-- PARTE 3 de 5 — Índice que mantém o painel rápido
-- (de migrations/005_indice_lote_validade.sql)
-- =====================================================================

SET @ja_existe := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME   = 'lote'
     AND INDEX_NAME   = 'ix_lote_validade'
);

SET @comando := IF(@ja_existe = 0, 'CREATE INDEX ix_lote_validade ON lote (validade)', 'DO 0');

PREPARE criar_indice FROM @comando;
EXECUTE criar_indice;
DEALLOCATE PREPARE criar_indice;

-- Conferência: tem que listar ix_lote_validade.
SHOW INDEX FROM lote;


-- =====================================================================
-- PARTE 4 de 5 — Os 195 produtos
-- (de migrations/003_dados_catalogo_inicial.sql)
-- =====================================================================

-- Categorias -----------------------------------------------------------
INSERT IGNORE INTO categoria (nome) VALUES
  ('DISPENSA'),
  ('GELADEIRA / FREEZER'),
  ('LIMPEZA');

-- Produtos -------------------------------------------------------------
-- estoque_minimo fica NULL: nenhum produto tem mínimo definido hoje.
-- validade_max_dias fica NULL: usa o padrão da tabela config.

INSERT IGNORE INTO produto
  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)
SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()
  FROM (
    SELECT '000001' AS codigo, 'Acucar' AS nome, 'KG' AS unidade, 1 AS valida, 'DISPENSA' AS categoria
    UNION ALL SELECT '000002', 'Acucar de confeiteiro ou glacucar', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000304', 'Adocante', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000003', 'Alcaparras', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000004', 'Arroz', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000319', 'Arroz arboreo para risoto', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000005', 'Azeite cozinha', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000279', 'Azeite verde restaurante', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000006', 'Azeitona preta', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000007', 'Azeitona verde', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000008', 'Batata palha', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000195', 'Biscoito cream cracker', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000193', 'Biscoito doce', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000009', 'Biscoito waffle', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000010', 'Cafe', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000237', 'Calda de chocolate', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000153', 'Caldo kinor de carne', 'CX', 1, 'DISPENSA'
    UNION ALL SELECT '000297', 'Caldo knnor frango', 'CX', 1, 'DISPENSA'
    UNION ALL SELECT '000152', 'Cereja em calda', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000328', 'Cerveja preta', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000012', 'Champignon balde', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000196', 'Chas', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000014', 'Chocolate barra ao leite nestle', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000015', 'Chocolate barra branco', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000013', 'Chocolate barra nestle amargo 1kg', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000016', 'Chocolate em po', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000247', 'Copo para cafe de isopor', 'PC', 0, 'DISPENSA'
    UNION ALL SELECT '000018', 'Creme confeiteiro', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000019', 'Creme de cebola', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000020', 'Creme de leite', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000244', 'Embalagem de aluminio', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000245', 'Embalagem de pizza', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000021', 'Ervilha lata', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000327', 'Ervilha pacote', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000022', 'Farinha de trigo', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000023', 'Farinha mandioca', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000024', 'Feijao', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000273', 'Fermento biologico', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000329', 'Fermento royal', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000330', 'Fettutine despensa', 'PCT', 1, 'DISPENSA'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

INSERT IGNORE INTO produto
  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)
SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()
  FROM (
    SELECT '000026' AS codigo, 'Filtro cafe 103' AS nome, 'CX' AS unidade, 0 AS valida, 'DISPENSA' AS categoria
    UNION ALL SELECT '000238', 'Fosforo grande', 'CX', 0, 'DISPENSA'
    UNION ALL SELECT '000027', 'Fuba', 'KG', 1, 'DISPENSA'
    UNION ALL SELECT '000159', 'Funghi seco', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000053', 'Geleia amora', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000030', 'Geleia de damasco', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000331', 'Geleia de pimenta', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000029', 'Geleia morango', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000226', 'Gordura vegetal lata 14,5kg', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000251', 'Guardanapo grande', 'PC', 0, 'DISPENSA'
    UNION ALL SELECT '000233', 'Guardanapo pequeno', 'PC', 0, 'DISPENSA'
    UNION ALL SELECT '000032', 'Ketchup', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000332', 'Lasanha', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000033', 'Leite', 'CX', 1, 'DISPENSA'
    UNION ALL SELECT '000034', 'Leite condensado', 'CX', 1, 'DISPENSA'
    UNION ALL SELECT '000242', 'Licor de cassis', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000154', 'Macarrao funcionario', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000036', 'Maionese', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000035', 'Maisena', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000243', 'Marshmallow para fondue', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000037', 'Massa lasanha', 'PC', 1, 'DISPENSA'
    UNION ALL SELECT '000298', 'Mel', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000038', 'Milho', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000340', 'Molho demiglace', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000039', 'Molho shoyo', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000040', 'Molho tomate pomarola', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000041', 'Mostarda amarela', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000042', 'Mostarda escura (v validade)', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000043', 'Oleo', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000044', 'Palmito', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000239', 'Papel aluminio', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000113', 'Papel manteiga', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000299', 'Papel plastico filme', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000114', 'Papel toalha rolo', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000291', 'Passas', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000246', 'Sacos embalagens', 'UN', 0, 'DISPENSA'
    UNION ALL SELECT '000048', 'Sal', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000049', 'Spaghetti', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000197', 'Suco concentrado', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000198', 'Suco concentrado maracuja', 'UN', 1, 'DISPENSA'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

INSERT IGNORE INTO produto
  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)
SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()
  FROM (
    SELECT '000334' AS codigo, 'Tempero acafrao' AS nome, 'UN' AS unidade, 1 AS valida, 'DISPENSA' AS categoria
    UNION ALL SELECT '000333', 'Tempero canela', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000338', 'Tempero ervas finas', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000157', 'Tempero noz moscada', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000241', 'Tempero oregano', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000339', 'Tempero paprica defumada', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000158', 'Tempero pimenta branca', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000336', 'Tempero pimenta do reino', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000337', 'Tempero pimenta verde', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000236', 'Torradas prontas', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000050', 'Vinho galliotto tinto suave', 'UN', 1, 'DISPENSA'
    UNION ALL SELECT '000089', 'Abacaxi', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000090', 'Alface', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000091', 'Alho', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000086', 'Bacalhau desfiado', 'KG', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000288', 'Bacon', 'PCT', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000092', 'Banana', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000178', 'Batata calabresa', 'KG', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000252', 'Batata congelado 150g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000179', 'Batata doce', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000093', 'Batata inglesa', 'KG', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000176', 'Batata rostie', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000280', 'Batata saute', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000056', 'Bolinho de bacalhau', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000306', 'Brocolis congelado', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000160', 'Brownie', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000058', 'Camarao 100g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000059', 'Camarao 150g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000082', 'Carne moida', 'G', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000228', 'Carne moida patinho congelado 1kg', 'KG', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000095', 'Cebola', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000096', 'Cenoura', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000177', 'Chuchu', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000097', 'Couve', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000060', 'Croquete', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000061', 'Disco de pizza', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000054', 'Fettutine 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000063', 'Filezinho 150g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000064', 'Filezinho 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000065', 'Fondue queijo', 'UN', 1, 'GELADEIRA / FREEZER'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

INSERT IGNORE INTO produto
  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)
SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()
  FROM (
    SELECT '000066' AS codigo, 'Frango embalado' AS nome, 'PCT' AS unidade, 1 AS valida, 'GELADEIRA / FREEZER' AS categoria
    UNION ALL SELECT '000156', 'Funghi pronto', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000307', 'Geleia de abacaxi', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000309', 'Geleia de jambo', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000308', 'Geleia de morango', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000083', 'Inhoque', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000310', 'Iogurte', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000100', 'Kiwi', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000101', 'Laranja', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000102', 'Limao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000326', 'Limao siciliano', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000292', 'Linguado 250g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000230', 'Linguiça calabresa', 'KG', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000088', 'Linguica mista', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000103', 'Maca', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000313', 'Maionese caseira', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000104', 'Mamao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000068', 'Manteiguinha cafe da manha', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000276', 'Medalhao 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000105', 'Melao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000062', 'Mignon 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000312', 'Molho alho fresco', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000317', 'Molho ervas', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000316', 'Molho laranja', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000315', 'Molho madeira fresco', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000314', 'Molho ragu de carne', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000311', 'Molho tomate fresco', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000106', 'Morango', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000069', 'Mousse', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000107', 'Ovos', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000202', 'Paes caseiros doces', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000203', 'Paes caseiros salgados', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000046', 'Pao de forma comum', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000045', 'Pao de forma integral', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000165', 'Pao de queijo 1kg', 'PCT', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000294', 'Pao de queijo 400g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000302', 'Pastel massa', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000166', 'Penne 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000108', 'Pimentao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000323', 'Polpa abacate', 'UN', 1, 'GELADEIRA / FREEZER'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

INSERT IGNORE INTO produto
  (codigo, nome, categoria_id, unidade_sigla, controla_validade, validade_max_dias, estoque_minimo, ativo, criado_em)
SELECT v.codigo, v.nome, c.id, v.unidade, v.valida, NULL, NULL, 1, UTC_TIMESTAMP()
  FROM (
    SELECT '000320' AS codigo, 'Polpa abacaxi' AS nome, 'UN' AS unidade, 1 AS valida, 'GELADEIRA / FREEZER' AS categoria
    UNION ALL SELECT '000325', 'Polpa banana', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000324', 'Polpa mamao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000322', 'Polpa melao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000321', 'Polpa morango', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000073', 'Presunto', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000081', 'Provolone', 'PEÇA', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000205', 'Pudim', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000074', 'Qualy', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000011', 'Queijo catupiry', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000075', 'Queijo minas', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000162', 'Queijo mussarela 1/2', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000318', 'Queijo mussarela de bufala', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000077', 'Queijo parmesao', 'PEÇA', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000277', 'Queijo prato 200g para fondue', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000163', 'Ricota', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000164', 'Salame', 'PCT', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000079', 'Salmao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000272', 'Salsicha', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000109', 'Salsinha', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000080', 'Sorvete', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000167', 'Spaghetti 200g', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000342', 'Tempero alecrim', 'POTE', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000341', 'Tempero manjericao', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000071', 'Tilapia', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000110', 'Tomate', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000000', 'Torresmo', 'PORÇÃO', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000111', 'Uva', 'UN', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000181', 'Vagem', 'BANDEJA', 1, 'GELADEIRA / FREEZER'
    UNION ALL SELECT '000223', 'Alcool 1l', 'UN', 0, 'LIMPEZA'
    UNION ALL SELECT '000234', 'Bombril', 'UN', 0, 'LIMPEZA'
    UNION ALL SELECT '000112', 'Detergente', 'UN', 0, 'LIMPEZA'
    UNION ALL SELECT '000249', 'Esponja', 'UN', 0, 'LIMPEZA'
    UNION ALL SELECT '000225', 'Perfex - pacote c/ 5 unidades', 'PCT', 0, 'LIMPEZA'
    UNION ALL SELECT '000240', 'Sabao em pedra', 'UN', 0, 'LIMPEZA'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

-- Conferência ----------------------------------------------------------
-- Tem que devolver 195 produtos. Menos que isso = houve colisão de código.
SELECT COUNT(*) AS produtos_no_catalogo FROM produto;

-- Produtos por categoria, para bater com o relatório de conferência.
SELECT c.nome AS categoria, COUNT(*) AS quantos
  FROM produto p JOIN categoria c ON c.id = p.categoria_id
 GROUP BY c.nome ORDER BY c.nome;


-- =====================================================================
-- PARTE 5 de 5 — Trava de imutabilidade (pode não ser aceita)
-- (de migrations/004_trigger_append_only.sql)
-- =====================================================================

DROP TRIGGER IF EXISTS movimentacao_sem_update;
CREATE TRIGGER movimentacao_sem_update BEFORE UPDATE ON movimentacao
FOR EACH ROW SIGNAL SQLSTATE '45000'
  SET MESSAGE_TEXT = 'movimentacao e append-only: UPDATE bloqueado. Corrija com movimentacao contraria.';

DROP TRIGGER IF EXISTS movimentacao_sem_delete;
CREATE TRIGGER movimentacao_sem_delete BEFORE DELETE ON movimentacao
FOR EACH ROW SIGNAL SQLSTATE '45000'
  SET MESSAGE_TEXT = 'movimentacao e append-only: DELETE bloqueado. Corrija com movimentacao contraria.';

-- Conferência: tem que listar os dois triggers.
SHOW TRIGGERS LIKE 'movimentacao';


-- =====================================================================
-- CONFERÊNCIA FINAL — me mande o resultado destas três consultas
-- =====================================================================

SELECT 'produtos (tem que dar 195)' AS conferencia, COUNT(*) AS resultado FROM produto
UNION ALL
SELECT 'categorias (tem que dar 3)', COUNT(*) FROM categoria
UNION ALL
SELECT 'movimentacoes (tem que dar 0)', COUNT(*) FROM movimentacao
UNION ALL
SELECT 'triggers de protecao (tem que dar 2)', COUNT(*)
  FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'movimentacao';

SELECT c.nome AS categoria, COUNT(*) AS produtos
  FROM produto p JOIN categoria c ON c.id = p.categoria_id
 GROUP BY c.nome ORDER BY c.nome;

SELECT VERSION() AS versao_do_banco;
