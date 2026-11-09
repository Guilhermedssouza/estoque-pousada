-- =====================================================================
-- 002_config_autenticacao.sql
-- Parâmetros de autenticação e de validade. Idempotente.
-- Rodar depois da 001, no phpMyAdmin (aba SQL).
-- Nenhuma tabela nova: só linhas na tabela `config` criada na 001.
-- =====================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO config (chave, valor) VALUES
  ('pin_max_tentativas',       '5'),
  ('pin_janela_minutos',       '15'),
  ('ip_max_tentativas',        '20'),
  ('ip_janela_minutos',        '15'),
  ('validade_max_dias_padrao', '1095'),
  ('sessao_minutos',           '720');
