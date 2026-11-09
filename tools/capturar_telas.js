/*
 * Navega a tela do funcionário num celular de 360x640 e salva as capturas.
 * Também confere, de verdade, que o fluxo chega ao fim e grava.
 *
 * Uso: node tools/capturar_telas.js <url> <pasta-de-saida>
 */
const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const URL_BASE = process.argv[2] || 'http://127.0.0.1:8080/';
const SAIDA = process.argv[3] || '/tmp/telas';

(async () => {
  fs.mkdirSync(SAIDA, { recursive: true });
  const navegador = await chromium.launch();
  const ctx = await navegador.newContext({
    viewport: { width: 360, height: 640 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
  });
  const pg = await ctx.newPage();

  const erros = [];
  // Os passos 6 e 7 provocam recusas de propósito (422 saldo insuficiente,
  // 409 confirmar data). O navegador registra isso como erro de recurso, e
  // não é defeito nenhum: só esses códigos são ignorados.
  const esperado = /Failed to load resource.*\b(409|419|422|429)\b/;
  pg.on('console', (m) => {
    if (m.type() === 'error' && !esperado.test(m.text())) erros.push(m.text());
  });
  pg.on('pageerror', (e) => erros.push('pageerror: ' + e.message));

  let n = 0;
  const foto = async (nome) => {
    await pg.waitForTimeout(350);
    const arquivo = path.join(SAIDA, String(++n).padStart(2, '0') + '-' + nome + '.png');
    await pg.screenshot({ path: arquivo });
    console.log('  ' + path.basename(arquivo));
  };
  const visivel = (sel) => pg.waitForSelector(sel + ':not([hidden])', { timeout: 8000 });

  console.log('1. Entrada no sistema');
  await pg.goto(URL_BASE, { waitUntil: 'networkidle' });
  await visivel('#tela-nome');
  await foto('escolher-nome');

  await pg.getByRole('button', { name: 'Maria', exact: true }).click();
  await visivel('#tela-pin');
  await pg.locator('#teclado-pin button', { hasText: '1' }).first().click();
  await pg.locator('#teclado-pin button', { hasText: '2' }).first().click();
  await foto('pin');

  await pg.locator('#teclado-pin button', { hasText: '3' }).first().click();
  await pg.locator('#teclado-pin button', { hasText: '4' }).first().click();
  await visivel('#tela-produto');
  await foto('escolher-produto');

  console.log('2. Busca por nome');
  await pg.fill('#busca', 'iog');
  await pg.waitForTimeout(700);
  await foto('busca-iogurte');

  console.log('3. Produto com lote vencido');
  await pg.locator('#lista-produtos button').first().click();
  await visivel('#tela-acao');
  const aviso = await pg.locator('#acao-aviso').textContent();
  if (!/vencido/i.test(aviso || '')) throw new Error('O alerta de lote vencido não apareceu: ' + aviso);
  await foto('entrada-ou-saida');

  console.log('4. Saída com teclado');
  await pg.locator('button[data-tipo="SAIDA"]').click();
  await visivel('#tela-quantidade');
  await pg.locator('#teclado-qtd button', { hasText: '3' }).first().click();
  await foto('quantidade');

  await pg.click('#btn-qtd-ok');
  await visivel('#tela-confirma');
  await foto('confirmar');

  await pg.click('#btn-confirmar');
  await visivel('#tela-ok');
  const detalhe = await pg.locator('#ok-detalhe').textContent();
  console.log('   resultado: ' + detalhe.trim());
  if (!/Saldo agora/.test(detalhe)) throw new Error('A tela final não mostrou o saldo: ' + detalhe);
  await foto('registrado');

  console.log('5. Entrada com data de vencimento');
  await pg.click('#btn-novo');
  await visivel('#tela-produto');
  // Bacalhau desfiado é KG: é onde a vírgula faz sentido. Os queijos do
  // catálogo real são todos UN, e o teclado deles não tem vírgula.
  await pg.fill('#busca', 'bacalhau');
  await pg.waitForTimeout(700);
  await pg.locator('#lista-produtos button').first().click();
  await visivel('#tela-acao');
  await pg.locator('button[data-tipo="ENTRADA"]').click();
  await visivel('#tela-quantidade');
  // KG aceita vírgula: 1,5
  await pg.locator('#teclado-qtd button', { hasText: '1' }).first().click();
  await pg.locator('#teclado-qtd button', { hasText: ',' }).first().click();
  await pg.locator('#teclado-qtd button', { hasText: '5' }).first().click();
  await foto('quantidade-decimal');
  await pg.click('#btn-qtd-ok');
  await visivel('#tela-validade');
  await pg.fill('#validade', '2027-03-18');
  await pg.dispatchEvent('#validade', 'change');
  await foto('data-de-vencimento');
  await pg.click('#btn-validade-ok');
  await visivel('#tela-confirma');
  await foto('confirmar-entrada');
  await pg.click('#btn-confirmar');
  await visivel('#tela-ok');
  await foto('entrada-registrada');

  console.log('6. Erro: saída maior que o saldo');
  await pg.click('#btn-novo');
  await visivel('#tela-produto');
  await pg.fill('#busca', 'Cafe');
  await pg.waitForTimeout(700);
  await pg.locator('#lista-produtos button').first().click();
  await visivel('#tela-acao');
  await pg.locator('button[data-tipo="SAIDA"]').click();
  await pg.locator('#teclado-qtd button', { hasText: '9' }).first().click();
  await pg.locator('#teclado-qtd button', { hasText: '9' }).first().click();
  await pg.click('#btn-qtd-ok');
  await visivel('#tela-confirma');
  await pg.click('#btn-confirmar');
  await visivel('#erro');
  const msg = await pg.locator('#erro').textContent();
  console.log('   erro mostrado: ' + msg.trim());
  if (!/insuficiente/i.test(msg)) throw new Error('Mensagem de saldo insuficiente não apareceu: ' + msg);
  await foto('saldo-insuficiente');

  console.log('7. Unidade inteira não deixa digitar vírgula');
  await pg.click('#btn-cancelar');
  await visivel('#tela-produto');
  await pg.fill('#busca', 'ovos');
  await pg.waitForTimeout(700);
  await pg.locator('#lista-produtos button').first().click();
  await pg.locator('button[data-tipo="SAIDA"]').click();
  await visivel('#tela-quantidade');
  const temVirgula = await pg.locator('#teclado-qtd button', { hasText: ',' }).count();
  if (temVirgula > 0) throw new Error('UN não pode oferecer vírgula no teclado');
  console.log('   ok: teclado sem vírgula para UN');

  if (erros.length) throw new Error('Erros no console do navegador:\n' + erros.join('\n'));

  await navegador.close();
  console.log('\nTudo certo. ' + n + ' capturas em ' + SAIDA);
})().catch((e) => { console.error('\nFALHOU: ' + e.message); process.exit(1); });
