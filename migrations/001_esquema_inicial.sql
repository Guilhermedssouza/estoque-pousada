-- =====================================================================
-- 001_esquema_inicial.sql
-- Controle de estoque da pousada. Idempotente (pode rodar mais de uma vez).
--
-- Como rodar: phpMyAdmin -> selecionar o banco -> aba SQL -> colar tudo.
-- Sem CREATE DATABASE, sem USE, sem triggers, sem views, sem CHECK,
-- sem privilégio SUPER. Triggers ficam para uma migração própria (002),
-- só depois do teste de brinquedo na HostGator (sql/teste_trigger_hostgator.sql).
--
-- Alvo de compatibilidade (provisório, até eu saber a versão do cPanel):
-- MySQL 5.7 / MariaDB 10.3. Nada de recurso mais novo que isso.
--
-- REGRA PARA QUEM EDITAR: não usar ponto-e-vírgula dentro de comentários
-- nem de textos, porque o runner de testes separa os comandos por ";".
-- =====================================================================

SET NAMES utf8mb4;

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
