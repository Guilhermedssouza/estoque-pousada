-- =====================================================================
--  LIMPAR OS DADOS DE TESTE
-- =====================================================================
--
--  QUANDO USAR: uma vez, DEPOIS de testar e ANTES de liberar para os
--  funcionários e de fazer a contagem física de verdade.
--
--  ESTE ARQUIVO APAGA TODO O HISTÓRICO. NÃO RODE DEPOIS QUE O SISTEMA
--  ESTIVER EM USO REAL: não existe desfazer.
--
--  O QUE APAGA
--    - todas as movimentações (entradas, saídas, descartes)
--    - todos os lotes (o estoque volta a zero)
--    - o registro de acessos e de ações do administrador
--
--  O QUE FICA
--    - os 195 produtos, as categorias e as unidades
--    - o estoque mínimo que você definiu
--    - o seu usuário de administrador
--    - os funcionários cadastrados (para apagar um de teste, veja o fim)
--
--  COMO RODAR: phpMyAdmin > clique no nome do banco > aba SQL >
--  cole tudo > Executar. Mostra a contagem antes e depois.
--
--  OBSERVAÇÃO: o trigger de proteção do histórico, se existir, não
--  bloqueia isto (TRUNCATE não dispara trigger). É por isso que este
--  arquivo existe só como ferramenta do dono, fora do sistema.
-- =====================================================================

SELECT 'ANTES' AS momento,
       (SELECT COUNT(*) FROM movimentacao) AS movimentacoes,
       (SELECT COUNT(*) FROM lote)         AS lotes,
       (SELECT COUNT(*) FROM log_login)    AS acessos,
       (SELECT COUNT(*) FROM log_admin)    AS acoes_do_admin;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE movimentacao;
TRUNCATE TABLE lote;
TRUNCATE TABLE log_login;
TRUNCATE TABLE log_admin;
SET FOREIGN_KEY_CHECKS = 1;

SELECT 'DEPOIS' AS momento,
       (SELECT COUNT(*) FROM movimentacao) AS movimentacoes,
       (SELECT COUNT(*) FROM lote)         AS lotes,
       (SELECT COUNT(*) FROM log_login)    AS acessos,
       (SELECT COUNT(*) FROM log_admin)    AS acoes_do_admin;

SELECT 'o que ficou' AS conferencia,
       (SELECT COUNT(*) FROM produto)       AS produtos,
       (SELECT COUNT(*) FROM funcionario)   AS funcionarios,
       (SELECT COUNT(*) FROM administrador) AS administradores;

-- ---------------------------------------------------------------------
--  OPCIONAL: apagar um funcionário que foi só de teste
--  Só funciona porque as movimentações acabaram de ser apagadas.
--  Depois que o sistema estiver em uso, funcionário NUNCA se apaga:
--  marque como inativo no painel. Tire os "-- " da linha abaixo e troque
--  o nome para usar.
-- ---------------------------------------------------------------------
-- DELETE FROM funcionario WHERE nome = 'Beto';
