/**
 * Browser QA for the MODX 3 mgr UI (manual, not CI): drives a real
 * Chrome via puppeteer-core against a locally running stand
 * (see run.sh / run-modx33.sh server steps in SPIKE increment 14).
 *
 * Usage:
 *   npm i puppeteer-core   (in a scratch dir, system Chrome used)
 *   BASE=http://127.0.0.1:18923 node browser-qa.js
 *
 * Covers: manager login, Tickets home controller panels/grids via
 * the assets connector, derivative ticket create/update and section
 * update page renders, console/page errors, failed requests.
 */
const puppeteer = require('puppeteer-core');

const BASE = process.env.BASE || 'http://127.0.0.1:18923';
const CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  const browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: 'new',
    userDataDir: '/tmp/tkt-browser-qa/profile',
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--window-size=1400,900'],
  });
  const page = await browser.newPage();
  await page.setViewport({ width: 1400, height: 900 });

  const consoleErrors = [];
  const pageErrors = [];
  const failedRequests = [];
  const connectorResponses = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text().slice(0, 400));
  });
  page.on('pageerror', (err) => pageErrors.push(String(err).slice(0, 400)));
  page.on('requestfailed', (req) => {
    failedRequests.push({ url: req.url(), error: req.failure()?.errorText || '' });
  });
  page.on('response', async (res) => {
    const url = res.url();
    if (url.includes('connector.php') || url.includes('connectors/index.php')) {
      let body = '';
      try { body = (await res.text()).slice(0, 200); } catch (e) {}
      connectorResponses.push({ url: url.split('/').slice(-2).join('/'), status: res.status(), body });
    } else if (res.status() >= 400) {
      failedRequests.push({ url, error: 'HTTP ' + res.status() });
    }
  });

  const result = { steps: {}, consoleErrors, pageErrors, failedRequests, connectorResponses };

  // 1) Open manager (login page), then log in via fetch (same as UI flow).
  await page.goto(BASE + '/manager/index.php', { waitUntil: 'networkidle2', timeout: 60000 });
  result.steps.loginPageLoaded = true;
  const login = await page.evaluate(async () => {
    const fd = new FormData();
    fd.append('action', 'Security/Login');
    fd.append('username', 'admin');
    fd.append('password', 'AdminAdmin1');
    fd.append('login_context', 'mgr');
    const res = await fetch('/connectors/index.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    return { status: res.status, body: (await res.text()).slice(0, 300) };
  });
  result.steps.login = login;
  if (!login.body.includes('"success":true')) {
    console.log(JSON.stringify(result, null, 2));
    await browser.close();
    process.exit(2);
  }

  // 2) Tickets home controller page (ExtJS panels + grids).
  await page.goto(BASE + '/manager/index.php?a=home&namespace=tickets', { waitUntil: 'networkidle2', timeout: 60000 });
  await sleep(8000);
  result.steps.home = await page.evaluate(() => ({
    hasHomePanel: !!document.querySelector('#tickets-panel-home-div'),
    bodyHasTickets: document.body.innerText.toLowerCase().includes('ticket'),
    textSample: document.body.innerText.replace(/\s+/g, ' ').slice(0, 300),
  }));
  await page.screenshot({ path: '/tmp/tkt-browser-qa/home.png' });

  // 3) Discover a section id via mgr connector (for derivative pages).
  const BC = String.fromCharCode(92);
  const ACTIONS = {
    section: ['Tickets', 'Processors', 'Mgr', 'Section', 'GetList'].join(BC),
    ticket: ['Tickets', 'Processors', 'Mgr', 'Ticket', 'GetList'].join(BC),
  };
  const ids = await page.evaluate(async (acts) => {
    const tokenMatch = document.documentElement.innerHTML.match(/HTTP_MODAUTH=([A-Za-z0-9_.\-]+)/);
    const token = tokenMatch ? tokenMatch[1] : '';
    const call = async (action, params) => {
      const fd = new FormData();
      fd.append('action', action);
      fd.append('HTTP_MODAUTH', token);
      Object.entries(params).forEach(([k, v]) => fd.append(k, v));
      const res = await fetch('/connectors/index.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      return res.json();
    };
    const sections = await call(acts.section, { query: 'Modx3MgrSection', limit: 5 });
    const tickets = await call(acts.ticket, { limit: 5 });
    return { sections, tickets, tokenFound: !!token };
  }, ACTIONS);
  result.steps.ids = {
    tokenFound: ids.tokenFound,
    sectionId: ids.sections?.results?.[0]?.id || null,
    ticketId: ids.tickets?.results?.[0]?.id || null,
    sectionTotal: ids.sections?.total ?? null,
    ticketTotal: ids.tickets?.total ?? null,
  };

  // 4) Derivative create/update pages.
  const checkPage = async (label, url) => {
    await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
    await sleep(6000);
    const info = await page.evaluate(() => ({
      sample: document.body.innerText.replace(/\s+/g, ' ').slice(0, 250),
    }));
    result.steps[label] = info;
    await page.screenshot({ path: `/tmp/tkt-browser-qa/${label.replace(/\s+/g, '-')}.png` });
  };

  if (result.steps.ids.sectionId) {
    await checkPage('ticket create', BASE + '/manager/index.php?a=resource/create&class_key=' + encodeURIComponent('tickets\\Model\\Ticket') + '&parent=' + result.steps.ids.sectionId + '&context_key=web');
  }
  if (result.steps.ids.ticketId) {
    await checkPage('ticket update', BASE + '/manager/index.php?a=resource/update&id=' + result.steps.ids.ticketId);
  }
  if (result.steps.ids.sectionId) {
    await checkPage('section update', BASE + '/manager/index.php?a=resource/update&id=' + result.steps.ids.sectionId);
  }

  console.log(JSON.stringify(result, null, 2));
  await browser.close();

  const badConnector = connectorResponses.filter((r) => r.status >= 400 || r.body.includes('"success":false'));
  const failures = [];
  if (!result.steps.home?.hasHomePanel && !result.steps.home?.bodyHasTickets) failures.push('home panel missing');
  if (pageErrors.length) failures.push('pageerrors: ' + pageErrors.length);
  if (badConnector.length) failures.push('bad connector responses: ' + badConnector.length);
  if (failures.length) {
    console.log('QA_FAIL: ' + failures.join('; '));
    process.exit(1);
  }
  console.log('QA_OK');
})().catch((e) => {
  console.error('QA_FATAL', e);
  process.exit(3);
});
