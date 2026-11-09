-- =====================================================================
-- 003_dados_catalogo_inicial.sql
-- Catálogo de produtos da pousada. Gerado por tools/gerar_sql_catalogo.py
-- a partir de dados/Controle_Estoque_Pousada_CORRIGIDO.xlsx e do PDF de limpeza.
--
-- Como rodar: phpMyAdmin -> selecionar o banco -> aba SQL -> colar tudo.
-- Idempotente: rodar duas vezes não duplica nada (INSERT IGNORE).
--
-- NÃO cria estoque. Só o catálogo. O estoque nasce da contagem física
-- do dia da virada, um lote por validade encontrada.
--
-- IMPORTANTE: rode ANTES de cadastrar produto à mão no painel. O painel
-- sugere código pelo maior existente, e cadastrar antes pode colidir com
-- um código da planilha (as colisões são ignoradas em silêncio pelo
-- INSERT IGNORE). A última consulta deste arquivo confere a contagem.
--
-- Unidades vieram da planilha SEM conferência: veja docs/conferencia-catalogo.md.
-- =====================================================================

SET NAMES utf8mb4;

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
    UNION ALL SELECT '000223', 'Alcool 1l', 'UN', 1, 'LIMPEZA'
    UNION ALL SELECT '000234', 'Bombril', 'UN', 1, 'LIMPEZA'
    UNION ALL SELECT '000112', 'Detergente', 'UN', 1, 'LIMPEZA'
    UNION ALL SELECT '000249', 'Esponja', 'UN', 1, 'LIMPEZA'
    UNION ALL SELECT '000225', 'Perfex - pacote c/ 5 unidades', 'PCT', 1, 'LIMPEZA'
    UNION ALL SELECT '000240', 'Sabao em pedra', 'UN', 1, 'LIMPEZA'
  ) v
  JOIN categoria c ON c.nome = v.categoria;

-- Conferência ----------------------------------------------------------
-- Tem que devolver 195 produtos. Menos que isso = houve colisão de código.
SELECT COUNT(*) AS produtos_no_catalogo FROM produto;

-- Produtos por categoria, para bater com o relatório de conferência.
SELECT c.nome AS categoria, COUNT(*) AS quantos
  FROM produto p JOIN categoria c ON c.id = p.categoria_id
 GROUP BY c.nome ORDER BY c.nome;
