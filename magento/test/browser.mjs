// Uses the settings page like a shop owner: Chromium on a phone, WebKit (Safari) on a desktop.
//
//   PLAYWRIGHT=/path/to/node_modules/playwright/index.mjs node test/browser.mjs http://localhost:8087 dwb-mag-web [chromium|webkit]
//
// dowaba.com is never opened: the script answers that address itself and checks what would have been sent.
// Do not run it at the same time as another test in one shop: both change settings.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

const { default: playwright, chromium = playwright.chromium, webkit = playwright.webkit } = await import(process.env.PLAYWRIGHT);
const [SHOP, CONTAINER, only] = process.argv.slice(2);
const PUBLIC = 'https://magento-test.dowaba.com';
const CONNECT_PAGE = `https://dowaba.com/admin/connect?platform=magento&manifest=${encodeURIComponent(`${PUBLIC}/dowaba_ai/manifest`)}#k=mgm_`;

execFileSync('docker', ['cp', new URL('shop.php', import.meta.url).pathname, `${CONTAINER}:/tmp/shop.php`]);

/** Runs actions of shop.php in the container and returns their answers. */
function inside(...actions) {
  const output = execFileSync('docker', ['exec', '-i', '-u', 'www-data', CONTAINER, 'php', '/tmp/shop.php'],
    { input: actions.map((action) => `${JSON.stringify(action)}\n`).join('') }).toString();
  const answers = output.split('\n').filter((line) => line.startsWith('#JSON#')).map((line) => JSON.parse(line.slice(6)));
  answers.forEach((answer) => assert(!answer?.exception, answer?.exception));
  return answers;
}

async function signIn(page, user) {
  await page.goto(`${SHOP}/admin`);
  await page.fill('#username', user.user);
  await page.fill('#login', user.password);
  await Promise.all([page.waitForURL(/\/key\//), page.click('.action-login')]);
}

async function owner(engine, viewport) {
  const [admin, clerk] = inside(['admin'], ['admin', true], ['settings', {
    'dowaba_ai/general/status': 0, 'dowaba_ai/scope/read': 0, 'dowaba_ai/scope/write': 0, 'dowaba_ai/general/api_key_hash': '',
    'dowaba_ai/general/api_key_prefix': '', 'dowaba_ai/general/manifest_base_url': PUBLIC,
    'csp/mode/admin/report_only': 0, 'csp/policies/admin/scripts/inline': 0, // the browser runs only the scripts that Magento marks as allowed
  }]);
  const browser = await engine.launch();
  const context = await browser.newContext({ viewport });
  context.setDefaultTimeout(45_000);
  const sent = [];
  await context.route('https://dowaba.com/**', (route) => {
    sent.push(route.request().url());
    return route.fulfill({ contentType: 'text/html', body: '<title>DoWaba</title>' });
  });
  const page = await context.newPage();
  const errors = [];
  // Only errors of this module: its script is part of the page. The scripts of Magento have their own files and their own errors.
  page.on('pageerror', (error) => { if (String(error.stack).includes('/dowaba_ai/settings')) errors.push(error.stack); });
  let question = '';
  let agree = true;
  page.on('dialog', (dialog) => { question = dialog.message(); return agree ? dialog.accept() : dialog.dismiss(); });

  const openSettings = async () => {
    const answer = await page.goto(await page.$eval('a[href*="dowaba_ai/settings"]', (link) => link.href));
    const scripts = answer.headers()['content-security-policy'].match(/script-src [^;]*/)[0];
    assert(!scripts.includes("'unsafe-inline'"), scripts);
    await page.waitForLoadState('load');
  };
  const press = async () => {
    const [tab] = await Promise.all([context.waitForEvent('page'), page.click('#dwb-connect')]);
    await tab.waitForURL('https://dowaba.com/**');
    return tab;
  };
  const fits = () => page.$eval('#dwb-wizard', (part) => part.scrollWidth <= part.clientWidth + 1);
  const checked = () => page.evaluate(() => ['status', 'scope_read', 'scope_write'].map((name) => document.querySelector(`[name=${name}]`).checked));

  await signIn(page, admin);
  await openSettings();
  assert.match(await page.innerText('#dwb-state'), /Not connected yet/);
  assert.equal(await page.$eval('.dwb-manual', (part) => part.open), false);
  assert(await fits(), 'the page is wider than the screen');

  // First click: no question, DoWaba opens in a new tab.
  let tab = await press();
  assert.equal(question, '');
  assert(tab.url().startsWith(CONNECT_PAGE));
  assert(sent.length === 1 && !sent[0].includes('mgm_'), 'the key was sent to a server');
  assert.equal(await tab.evaluate(() => window.opener), null);
  await tab.close();
  await page.waitForSelector('#dwb-connect-result.dwb-ok');
  assert.match(await page.innerText('#dwb-connect-result'), /opened in a new tab/);
  assert.deepEqual(await checked(), [true, true, false]);

  // Second click: the old key would stop working, so the page asks first.
  const [first] = inside(['key_hash']);
  agree = false;
  await page.click('#dwb-connect');
  assert.match(question, /stop working right away.*Replace existing connection/);
  assert.equal(inside(['key_hash'])[0], first);
  agree = true;
  tab = await press();
  await tab.close();
  assert.notEqual(inside(['key_hash'])[0], first);

  // The page was opened while the module was off. Saving its form keeps the module on.
  await Promise.all([page.waitForNavigation(), page.click('#dwb-settings-form button[type=submit]')]);
  await openSettings();
  assert.match(await page.innerText('#dwb-state'), /module is on/);
  assert.deepEqual(await checked(), [true, true, false]);

  // The browser blocks the new tab, or the owner closes it too early: a link takes its place.
  for (const closed of [null, true]) {
    await page.reload();
    await page.evaluate((lost) => { window.open = () => lost && { closed: true, close() {} }; }, closed);
    await page.click('#dwb-connect');
    assert((await page.getAttribute('#dwb-connect-result a', 'href')).startsWith(CONNECT_PAGE));
  }

  // Connect by copy and paste. The link of the button has the old key, so it goes away.
  assert(await page.isVisible('#dwb-connect-result a'));
  await page.click('.dwb-manual summary');
  assert(await fits(), 'the page with the manual steps is wider than the screen');
  question = '';
  await page.click('#dwb-regenerate');
  assert.match(await page.waitForSelector('#dwb-key-result', { state: 'visible' }).then(() => page.inputValue('#dwb-plain-key')), /^mgm_/);
  assert.match(question, /stop working right away/);
  assert(!await page.isVisible('#dwb-connect-result') && !await page.isVisible('#dwb-key-state') && !(await page.getAttribute('.dwb-manual a', 'href')).includes('#'));

  // The other way round: the button makes the key in the box useless.
  await page.click('#dwb-connect');
  await page.waitForSelector('#dwb-connect-result a');
  assert(!await page.isVisible('#dwb-key-result') && await page.inputValue('#dwb-plain-key') === '');

  // The page was open for too long: Magento refuses the request with an empty answer.
  await page.evaluate(() => document.getElementById('dwb-wizard').setAttribute('data-form-key', 'old'));
  await page.click('#dwb-connect');
  await page.waitForSelector('#dwb-connect-result.dwb-bad');
  assert.match(await page.innerText('#dwb-connect-result'), /Reload the page and try again/);

  // A shop that DoWaba cannot reach.
  inside(['settings', { 'dowaba_ai/general/manifest_base_url': null }]);
  await openSettings();
  assert(!await page.$('#dwb-connect') && await page.$eval('.dwb-manual', (part) => part.open));
  assert.match(await page.innerText('#dwb-connect-problem'), /local address/);

  // An administrator who may only see orders.
  const other = await (await browser.newContext()).newPage();
  await signIn(other, clerk);
  assert.equal(await other.$('a[href*="dowaba_ai"]'), null);
  inside(['settings', { 'admin/security/use_form_key': 0 }]); // an address without a secret, so that the refusal comes from the permission
  assert.equal((await other.goto(`${SHOP}/admin/dowaba_ai/settings/index`)).status(), 403);
  assert.equal(await other.$('#dwb-wizard'), null);

  assert.deepEqual(errors, []);
  await browser.close();
  inside(['settings', { 'dowaba_ai/scope/write': 1, 'csp/mode/admin/report_only': null, 'csp/policies/admin/scripts/inline': null,
    'admin/security/use_form_key': null }]);
}

for (const [name, engine, viewport] of [['chromium', chromium, { width: 390, height: 800 }], ['webkit', webkit, { width: 1280, height: 900 }]]) {
  if (only && only !== name) continue;
  await owner(engine, viewport);
  console.log(`${SHOP}: ${name} passed`);
}
