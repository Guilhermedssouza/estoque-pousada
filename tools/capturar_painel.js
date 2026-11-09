/*
 * Percorre o painel admin num navegador de verdade e salva as capturas.
 * Confere de ponta a ponta: entrar, ver os gráficos, cadastrar produto e
 * funcionário, dar baixa em vencido, filtrar histórico e ler os logs.
 *
 * Uso: node tools/capturar_painel.js <url> <pasta> <usuario> <senha>
 */
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const BASE = process.argv[2] || 'http://127.0.0.1:8080/admin/';
const SAIDA = process.argv[3] || '/tmp/painel';
const USUARIO = process.argv[4] || 'guilherme';
const SENHA = process.argv[5] || 'pousada12345';

(async () => {
  fs.mkdirSync(SAIDA, { recursive: true });
  const navegador = await chromium.launch();
  const ctx = await navegador.newContext({
    viewport: { width: 1280, height: 900 },
    deviceScaleFactor: 2,
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
  });
  const pg = await ctx.newPage();

  const erros = [];
  const esperado = /Failed to load resource.*\b(401|409|419|422|429)\b/;
  pg.on('console', (m) => { if (m.type() === 'error' && !esperado.test(m.text())) erros.push(m.text()); });
  pg.on('pageerror', (e) => erros.push('pageerror: ' + e.message));

  let n = 0;
  const foto = async (nome, completa) => {
    await pg.waitForTimeout(400);
    const arquivo = path.join(SAIDA, String(++n).padStart(2, '0') + '-' + nome + '.png');
    await pg.screenshot({ path: arquivo, fullPage: completa === true });
    console.log('  ' + path.basename(arquivo));
  };

  console.log('1. Entrar');
  await pg.goto(BASE, { waitUntil: 'networkidle' });
  await pg.waitForSelector('#tela-login:not([hidden])');
  await foto('entrada');
  await pg.fill('#usuario', USUARIO);
  await pg.fill('#senha', SENHA);
  await pg.click('#form-login button[type=submit]');
  await pg.waitForSelector('#app:not([hidden])', { timeout: 10000 });
  await pg.waitForSelector('#gr-categoria svg', { timeout: 10000 });

  const tiles = await pg.locator('.tile').count();
  if (tiles !== 6) throw new Error('Esperava 6 indicadores, vieram ' + tiles);
  const barras = await pg.locator('#gr-categoria path').count();
  if (barras < 1) throw new Error('O gráfico de categorias não desenhou barra nenhuma');
  console.log('   indicadores: ' + tiles + ', barras no grafico: ' + barras);
  await foto('painel', true);

  console.log('2. Dar baixa em lote vencido');
  const temVencido = await pg.locator('#lista-vencidos button', { hasText: 'Dar baixa' }).count();
  if (temVencido > 0) {
    await pg.locator('#lista-vencidos button', { hasText: 'Dar baixa' }).first().click();
    await pg.waitForSelector('#gaveta:not([hidden])');
    await pg.fill('#c_observacao', 'Mofado, jogado fora');
    await foto('baixa-vencido');
    await pg.click('#gaveta-form button[type=submit]');
    await pg.waitForSelector('#ok:not([hidden])', { timeout: 10000 });
    console.log('   ' + (await pg.locator('#ok').textContent()).trim());
  } else {
    console.log('   (sem lote vencido para dar baixa)');
  }

  console.log('3. Cadastrar produto');
  await pg.click('[data-aba="produtos"]');
  await pg.waitForSelector('#pg-produtos:not([hidden])');
  await pg.waitForSelector('#tabela-produtos table', { timeout: 10000 });
  await foto('produtos', true);

  await pg.click('#btn-novo-produto');
  await pg.waitForSelector('#gaveta:not([hidden])');
  const codigoSugerido = await pg.inputValue('#c_codigo');
  if (!/^\d{6}$/.test(codigoSugerido)) throw new Error('Codigo sugerido invalido: ' + codigoSugerido);
  console.log('   codigo sugerido: ' + codigoSugerido);
  await pg.fill('#c_nome', 'Manteiga sem sal');
  await pg.selectOption('#c_unidade_sigla', 'KG');
  await pg.fill('#c_validade_max_dias', '180');
  await pg.fill('#c_estoque_minimo', '1,5');
  await foto('novo-produto');
  await pg.click('#gaveta-form button[type=submit]');
  await pg.waitForSelector('#ok:not([hidden])', { timeout: 10000 });
  await pg.waitForTimeout(600);
  await pg.fill('#busca-produto', 'Manteiga sem sal');
  await pg.waitForTimeout(400);
  const achou = await pg.locator('#tabela-produtos td', { hasText: 'Manteiga sem sal' }).count();
  if (achou === 0) throw new Error('O produto novo nao apareceu na tabela');
  console.log('   produto criado e listado');

  console.log('4. Unidade travada em produto com estoque');
  // Busca pelo código, que é único: o nome "Arroz" também casa com
  // "Arroz arboreo para risoto" e o clique ficaria ambíguo.
  await pg.fill('#busca-produto', '000004');
  await pg.waitForTimeout(400);
  await pg.locator('#tabela-produtos tbody tr').first().locator('button').click();
  await pg.waitForSelector('#gaveta:not([hidden])');
  const travada = await pg.locator('#c_unidade_sigla').isDisabled();
  if (!travada) throw new Error('A unidade deveria estar travada num produto com estoque');
  console.log('   ok: unidade travada');
  await foto('editar-produto-unidade-travada');
  await pg.click('#btn-fechar-gaveta');

  console.log('5. Cadastrar funcionario');
  await pg.click('[data-aba="funcionarios"]');
  await pg.waitForSelector('#tabela-funcionarios table', { timeout: 10000 });
  await pg.click('#btn-novo-funcionario');
  await pg.waitForSelector('#gaveta:not([hidden])');
  await pg.fill('#c_nome', 'Paulo');
  await pg.fill('#c_pin', '7788');
  await foto('novo-funcionario');
  await pg.click('#gaveta-form button[type=submit]');
  await pg.waitForSelector('#ok:not([hidden])', { timeout: 10000 });
  await pg.waitForTimeout(600);
  await foto('funcionarios', true);

  console.log('6. Historico e filtro');
  await pg.click('[data-aba="historico"]');
  await pg.waitForSelector('#tabela-historico table', { timeout: 10000 });
  await foto('historico', true);
  await pg.selectOption('#filtros-historico select[name=tipo]', 'SAIDA');
  await pg.click('#filtros-historico button[type=submit]');
  await pg.waitForTimeout(900);
  const tipos = await pg.locator('#tabela-historico tbody .marca-tipo').allTextContents();
  const soSaida = tipos.length === 0 || tipos.every((t) => t.trim() === 'Saída');
  if (!soSaida) throw new Error('O filtro de tipo nao funcionou: ' + tipos.join(','));
  console.log('   filtro por tipo ok (' + tipos.length + ' linhas)');
  await foto('historico-filtrado');

  console.log('7. Logs');
  await pg.click('[data-aba="logs"]');
  await pg.waitForSelector('#tabela-logs table', { timeout: 10000 });
  await foto('logs-acesso', true);
  await pg.click('[data-log="admin"]');
  await pg.waitForTimeout(900);
  const acoes = await pg.locator('#tabela-logs tbody tr').count();
  if (acoes === 0) throw new Error('O log de acoes do admin deveria ter registros');
  console.log('   acoes do admin registradas: ' + acoes);
  await foto('logs-acoes', true);

  console.log('8. No celular');
  await pg.setViewportSize({ width: 390, height: 844 });
  await pg.click('[data-aba="painel"]');
  await pg.waitForSelector('#gr-categoria svg', { timeout: 10000 });
  await foto('painel-celular', true);

  if (erros.length) throw new Error('Erros no console:\n' + erros.join('\n'));

  await navegador.close();
  console.log('\nTudo certo. ' + n + ' capturas em ' + SAIDA);
})().catch((e) => { console.error('\nFALHOU: ' + e.message); process.exit(1); });
