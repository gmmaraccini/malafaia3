'use strict';

const { chromium } = require('playwright-core');
const fs = require('fs');

const PRAZO = 80000;
const LIMITE_TEXTO = 80000;
let browser;
let finished = false;
let etapa = 'iniciar_navegador';

class PortalError extends Error {
  constructor(codigo, message) {
    super(message);
    this.codigo = codigo;
  }
}

function finish(result) {
  if (finished) return;
  finished = true;
  process.stdout.write(JSON.stringify(result), () => process.exit(result.status === 'ok' ? 0 : 1));
}

const timer = setTimeout(() => finish({ status: 'erro', codigo: 'tempo_excedido', etapa, mensagem: 'Tempo limite da consulta excedido.' }), PRAZO);

function configuracao() {
  const cfg = {
    operador: process.env.SPC_OPERADOR,
    senha: process.env.SPC_SENHA,
    palavraSecreta: process.env.SPC_PALAVRA_SECRETA,
    urlLogin: process.env.SPC_URL_LOGIN,
    urlMenu: process.env.SPC_URL_MENU
  };
  if (Object.values(cfg).some(valor => !valor)) {
    throw new PortalError('configuracao_ausente', 'Configuração do portal incompleta no servidor.');
  }
  return cfg;
}

async function autenticar(page, cfg) {
  etapa = 'abrir_login';
  await page.goto(cfg.urlLogin, { waitUntil: 'domcontentloaded', timeout: 30000 });
  etapa = 'enviar_credenciais';
  await page.fill('#username', cfg.operador);
  await page.fill('#password', cfg.senha);
  await page.click('#kc-login');
  const segundaEtapa = await page.locator('#palavra-secreta').waitFor({ timeout: 15000 }).then(() => true).catch(() => false);
  if (!segundaEtapa) throw new PortalError('credenciais_invalidas', 'O portal não aceitou o operador ou a senha.');
  etapa = 'enviar_palavra_secreta';
  await page.fill('#palavra-secreta', cfg.palavraSecreta);
  await page.click('#kc-login');
  await page.waitForURL(/painelcontrole|loginnegado/, { timeout: 30000 }).catch(() => {});
  if (/loginnegado/.test(page.url())) {
    const corpo = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
    const motivo = (corpo.match(/MOTIVO:\s*(.*?)(?:\s*Entre em contato|\s*Voltar para|$)/i) || [])[1] || 'não informado';
    const codigo = /hor[aá]rio n[aã]o permitido/i.test(motivo) ? 'operador_horario_nao_permitido' : 'operador_bloqueado';
    throw new PortalError(codigo, 'O usuário está bloqueado. MOTIVO: ' + motivo.trim());
  }
  if (!/painelcontrole/.test(page.url())) throw new PortalError('palavra_secreta_invalida', 'O portal não aceitou a palavra secreta.');
}

async function consultar(page, cfg, entrada, dialogos) {
  etapa = 'abrir_consulta';
  await page.goto(cfg.urlMenu, { waitUntil: 'domcontentloaded', timeout: 30000 });
  const opcao = page.locator(`option[value*="idProdutoWeb=${entrada.produto}"][value*="__idFuncionalidade=${entrada.funcionalidade}"]`).first();
  const destino = await opcao.getAttribute('value', { timeout: 10000 }).catch(() => null);
  if (!destino) throw new PortalError('consulta_indisponivel', 'A consulta não está disponível para este operador.');
  await page.goto(new URL(destino, page.url()).href, { waitUntil: 'domcontentloaded', timeout: 30000 });
  etapa = 'preencher_consulta';
  await page.locator('[id="filtros0.tipoPessoa"]').selectOption(entrada.tipoPessoa);
  const campo = page.locator('[id="filtros0.numeroDocumento"]');
  await campo.click();
  await campo.pressSequentially(entrada.documento, { delay: 20 });
  etapa = 'executar_consulta';
  await page.locator('#btnFilterConsulta').click();
  etapa = 'aguardar_resultado';
  const recusaOferta = page.getByText('NÃO QUERO INCLUIR', { exact: false }).first();
  const limite = Date.now() + 40000;
  while (Date.now() < limite && !/find\.action/.test(page.url()) && !dialogos.length) {
    if (await recusaOferta.isVisible().catch(() => false)) await recusaOferta.click().catch(() => {});
    await page.waitForTimeout(500);
  }
  if (dialogos.length) throw new PortalError('consulta_recusada', dialogos.join(' | '));
  if (!/find\.action/.test(page.url())) throw new PortalError('resultado_nao_encontrado', 'O portal não apresentou a tela de resultado da consulta.');
  await page.waitForLoadState('networkidle', { timeout: 30000 }).catch(() => {});
  etapa = 'ler_resultado';
  const texto = (await page.locator('body').innerText()).trim();
  if (!/Resultado SPC MAXI/i.test(texto)) throw new PortalError('resultado_nao_encontrado', 'A tela de resultado não foi reconhecida.');
  return { status: 'ok', resultado: { texto: texto.slice(0, LIMITE_TEXTO) } };
}

async function main() {
  const entrada = JSON.parse(fs.readFileSync(0, 'utf8'));
  const cfg = configuracao();
  browser = await chromium.launch({
    executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome',
    headless: process.env.HEADLESS !== 'false',
    args: process.env.CHROME_NO_SANDBOX === '1' ? ['--no-sandbox'] : []
  });
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await context.newPage();
  const dialogos = [];
  page.on('dialog', async dialog => {
    if (dialog.type() === 'confirm' && /deseja continuar a consulta/i.test(dialog.message())) {
      await dialog.accept().catch(() => {});
      return;
    }
    dialogos.push(dialog.message());
    await dialog.dismiss().catch(() => {});
  });
  page.setDefaultTimeout(15000);
  await autenticar(page, cfg);
  const result = await consultar(page, cfg, entrada, dialogos);
  clearTimeout(timer);
  await browser.close();
  finish(result);
}

main().catch(async error => {
  clearTimeout(timer);
  if (browser) await browser.close().catch(() => {});
  if (error instanceof PortalError) {
    finish({ status: 'erro', codigo: error.codigo, etapa, mensagem: error.message });
    return;
  }
  const codigoRede = String(error.message).match(/net::ERR_[A-Z0-9_]+/);
  finish({
    status: 'erro',
    codigo: 'falha_portal',
    etapa,
    mensagem: 'Falha ao acessar o portal ou executar o navegador.',
    ...(codigoRede ? { codigo_rede: codigoRede[0] } : {})
  });
});
