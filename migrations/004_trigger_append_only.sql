-- =====================================================================
-- 004_trigger_append_only.sql
--
-- NÃO RODE ESTE ARQUIVO ANTES DE FAZER O TESTE DE BRINQUEDO.
-- Primeiro rode sql/teste_trigger_hostgator.sql. Se o passo 1 falhar lá,
-- a HostGator não aceita trigger no seu plano e este arquivo também vai
-- falhar. Nesse caso NÃO rode: o bloqueio fica só na aplicação, que já
-- existe e já é testado (tests/AppendOnlyTest.php).
--
-- O que faz: impede UPDATE e DELETE na tabela `movimentacao` no nível do
-- banco. Erro se corrige com movimentação contrária, nunca editando.
--
-- Como rodar: phpMyAdmin -> selecionar o banco -> aba SQL -> colar tudo.
-- Os triggers são de uma instrução só (sem BEGIN/END), então NÃO é preciso
-- mudar o delimitador.
--
-- Idempotente: o DROP antes de cada CREATE deixa rodar quantas vezes quiser.
--
-- O QUE ISTO **NÃO** PROTEGE, e você precisa saber:
--   - TRUNCATE TABLE movimentacao  (trigger não dispara)
--   - DROP TABLE movimentacao      (trigger não dispara)
--   - quem tem a senha do banco pode dropar o próprio trigger
-- Ou seja: protege contra bug da aplicação e contra SQL injection.
-- NÃO protege contra você mesmo no phpMyAdmin. Para isso existe o backup.
-- =====================================================================

SET NAMES utf8mb4;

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
