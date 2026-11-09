-- =====================================================================
-- 005_indice_lote_validade.sql
--
-- Índice em lote(validade). Sem ele, o painel fica lento conforme o
-- histórico cresce.
--
-- Por quê: as consultas de "vencendo" e "vencido" filtram por faixa de
-- validade. A única chave que existia era UNIQUE (produto_id, validade),
-- e o banco não consegue usar a segunda coluna de uma chave composta para
-- filtrar sozinha. Sem alternativa, o otimizador começava por categoria,
-- ia para produto e varria a tabela inteira de movimentação.
--
-- Medido aqui com 195 produtos, 1080 lotes e 5400 movimentações
-- (mais ou menos dois anos de uso da pousada):
--   antes:  painel em 458 ms
--   depois: painel em  17 ms
-- Em hospedagem compartilhada, que é bem mais lenta que esta máquina,
-- 458 ms vira alguns segundos de espera na tela.
--
-- Como rodar: phpMyAdmin -> selecionar o banco -> aba SQL -> colar tudo.
--
-- Idempotente sem depender de "CREATE INDEX IF NOT EXISTS", que o MySQL
-- 5.7 não tem: consulta o catálogo do banco e só cria se faltar.
-- =====================================================================

SET NAMES utf8mb4;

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
