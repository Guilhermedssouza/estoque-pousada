-- =====================================================================
-- TESTE DE BRINQUEDO: a HostGator aceita trigger no meu plano?
-- Rodar no phpMyAdmin, com o banco do projeto selecionado, aba SQL.
-- Rode UM PASSO POR VEZ (cole só o bloco do passo, clique em Executar)
-- e me mande o resultado/erro exato de cada um.
-- Só mexe na tabela zz_toy_mov, que é apagada no passo 4.
-- Os triggers são de uma única instrução (sem BEGIN/END), então NÃO é
-- preciso mudar o delimitador do phpMyAdmin.
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASSO 0: diagnóstico (só leitura). Me mande o resultado das 2 consultas.
-- ---------------------------------------------------------------------
SELECT VERSION() AS versao,
       @@log_bin AS log_bin,
       @@log_bin_trust_function_creators AS trust_creators,
       @@default_storage_engine AS engine,
       @@time_zone AS fuso_sessao,
       @@sql_mode AS sql_mode;

SHOW GRANTS FOR CURRENT_USER();


-- ---------------------------------------------------------------------
-- PASSO 1: criar tabela de teste e os dois triggers.
-- Se o CREATE TRIGGER falhar, o erro é a resposta. Os mais prováveis:
--   #1142 TRIGGER command denied     -> o plano/usuário não tem privilégio TRIGGER
--   #1419 You do not have the SUPER privilege and binary logging is enabled
--                                    -> binlog ligado e sem SUPER
-- Em qualquer um dos dois: o trigger NÃO é possível aí, me avise.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS zz_toy_mov;

CREATE TABLE zz_toy_mov (
  id  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  qtd DECIMAL(12,3) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

DROP TRIGGER IF EXISTS zz_toy_mov_bu;
CREATE TRIGGER zz_toy_mov_bu BEFORE UPDATE ON zz_toy_mov
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'zz_toy_mov e append-only: UPDATE bloqueado';

DROP TRIGGER IF EXISTS zz_toy_mov_bd;
CREATE TRIGGER zz_toy_mov_bd BEFORE DELETE ON zz_toy_mov
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'zz_toy_mov e append-only: DELETE bloqueado';

INSERT INTO zz_toy_mov (qtd) VALUES (1.000);

SHOW TRIGGERS LIKE 'zz_toy_mov';


-- ---------------------------------------------------------------------
-- PASSO 2: o UPDATE tem que FALHAR com
--   #1644 - zz_toy_mov e append-only: UPDATE bloqueado
-- Se NÃO der erro, o trigger foi aceito mas não está agindo: me avise.
-- ---------------------------------------------------------------------
UPDATE zz_toy_mov SET qtd = 99.000 WHERE id = 1;


-- ---------------------------------------------------------------------
-- PASSO 3: o DELETE tem que FALHAR com
--   #1644 - zz_toy_mov e append-only: DELETE bloqueado
-- ---------------------------------------------------------------------
DELETE FROM zz_toy_mov WHERE id = 1;


-- ---------------------------------------------------------------------
-- PASSO 4: limpeza. Remove o brinquedo (DROP não é barrado pelo trigger).
-- ---------------------------------------------------------------------
DROP TRIGGER IF EXISTS zz_toy_mov_bu;
DROP TRIGGER IF EXISTS zz_toy_mov_bd;
DROP TABLE IF EXISTS zz_toy_mov;


-- Limite conhecido: o trigger NÃO barra TRUNCATE nem DROP TABLE, e quem
-- tem a senha do banco (phpMyAdmin) pode dropar o próprio trigger. Ele
-- protege contra bug da aplicação e SQL injection, não contra o dono.
