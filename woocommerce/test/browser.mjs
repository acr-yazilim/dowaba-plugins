// Uses the setup screen like a store owner: Chromium on a desktop, WebKit (Safari) on a phone.
// Also takes the three screenshots for the WordPress.org page.
//
//   PLAYWRIGHT=/path/to/node_modules/playwright/index.mjs node test/browser.mjs
//
// dowaba.com is never opened: the script answers that address itself and checks what would have been sent.
import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';

const { chromium, webkit, devices } = await import(process.env.PLAYWRIGHT);
const root = new URL('..', import.meta.url).pathname;
const SHOP = 'http://localhost:8090';
const PAGE = `${SHOP}/wp-admin/admin.php?page=dowaba-ai`;
const password = readFileSync(`${root}docker/data/admin-password.txt`, 'utf8').trim();
const shots = `${root}marketing/assets/`;
mkdirSync(shots, { recursive: true });

async function owner(browser, options, { screenshots }) {
  const context = await browser.newContext(options);
  context.setDefaultTimeout(90_000);
  const problems = [];
  const outside = new Set();
  const opened = [];
  await context.route((url) => url.origin !== SHOP, (route) => {
    const url = new URL(route.request().url());
    if (url.hostname === 'dowaba.com') {
      opened.push(route.request().url());
      return route.fulfill({ contentType: 'text/html', body: '<title>DoWaba</title>' });
    }
    if (route.request().frame().url().startsWith(PAGE)) outside.add(url.hostname);
    return route.abort();
  });

  const page = await context.newPage();
  page.on('dialog', (dialog) => dialog.accept());

  await page.goto(`${SHOP}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', password);
  await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
  await page.goto(PAGE);
  // Listen only now: leaving the dashboard cancels its requests, and WebKit reports them as page errors.
  page.on('pageerror', (error) => problems.push(error.message));
  await page.reload();

  // Start from "not connected".
  const disconnect = page.locator('form[data-confirm="confirmDisconnect"] button');
  if (await disconnect.count()) {
    await disconnect.click();
    await page.waitForURL(/disconnected/);
    await page.goto(PAGE);
  }

  // The page must not be wider than the screen.
  const overflow = await page.evaluate(() => document.querySelector('.dowaba-ai').scrollWidth - document.querySelector('.dowaba-ai').clientWidth);
  assert.ok(overflow <= 1, `content is ${overflow}px too wide`);
  // Both ways to start are visible without scrolling.
  const { height } = page.viewportSize();
  for (const button of await page.locator('.dowaba-ai-connect button').all()) {
    const box = await button.boundingBox();
    assert.ok(box.y + box.height <= height, 'a start button is below the first screen');
  }
  // For the pictures the page looks like in a public store: no warning about localhost, an example address,
  // the default number of days, and only the calls of this visit instead of the errors that other tests made on purpose.
  const picture = async (name, part = '.wrap.dowaba-ai') => {
    if (!screenshots) return;
    await page.addStyleTag({ content: '.dowaba-ai .notice-warning { display: none } .wrap.dowaba-ai { margin: 0; padding: 20px }' });
    await page.evaluate(() => {
      document.getElementById('dowaba-ai-manifest').value = 'https://your-store.com/wp-json/dowaba/v1/manifest';
      document.getElementById('dowaba-ai-retention').value = 30;
      document.querySelectorAll('.dowaba-ai tbody tr:nth-child(n+4)').forEach((row) => { if (row.closest('.widefat')) row.remove(); });
    });
    await page.locator(part).screenshot({ path: `${shots}${name}.png` });
  };
  await picture('screenshot-1');

  // "I have no account" opens DoWaba in a new tab.
  const [tab] = await Promise.all([context.waitForEvent('page'), page.click('[name="dowaba_ai_new_account"]')]);
  await tab.waitForURL(/dowaba\.com/);
  const address = new URL(tab.url());
  assert.equal(address.pathname, '/admin/connect');
  assert.equal(address.searchParams.get('signup'), '1');
  assert.match(address.hash, /^#k=wcm_[a-f0-9]{64}$/);
  assert.equal(opened.some((url) => url.includes('wcm_')), false, 'the key must stay after "#" and never reach a server log');
  const key = address.hash.slice(3);
  await tab.close();

  // DoWaba makes the first call. The owner comes back and sees the connection.
  const call = (path) => fetch(`${SHOP}/wp-json/dowaba/v1${path}`, { headers: { Authorization: `Bearer ${key}` } });
  for (const path of ['/categories', '/stock?sku=KF-1', '/products?q=fincan']) {
    assert.equal((await call(path)).status, 200);
  }
  await page.goto(PAGE);
  await page.locator('.dowaba-ai-ok').waitFor();
  await page.check('[name="dowaba_ai_scope_write"]');
  await page.locator('#submit').click();
  await page.waitForURL(/dowaba_ai_message=saved/);
  assert.equal(await page.isChecked('[name="dowaba_ai_scope_write"]'), true);
  await page.goto(PAGE);
  await picture('screenshot-2');

  await page.click('.dowaba-ai summary');
  await picture('screenshot-3', '.dowaba-ai details');
  await page.click('#dowaba-ai-test');
  // Inside the container nothing listens on port 8090, so the correct answer here is "does not answer".
  await page.waitForFunction(() => /answer/.test(document.getElementById('dowaba-ai-test-result').textContent));
  const result = await page.textContent('#dowaba-ai-test-result');

  await page.click('#dowaba-ai-new-key');
  await page.locator('#dowaba-ai-key').waitFor();
  assert.match(await page.inputValue('#dowaba-ai-key'), /^wcm_[a-f0-9]{64}$/);
  assert.equal((await call('/categories')).status, 401, 'the old key stops working');

  const language = await page.getAttribute('html', 'lang');
  await context.close();
  assert.deepEqual(problems, []);
  // WordPress itself shows the picture of the user from gravatar.com. The setup screen loads nothing from other servers.
  assert.deepEqual([...outside].filter((host) => !host.endsWith('gravatar.com')), []);
  return { language, result: result.trim() };
}

const screenshots = process.env.SCREENSHOTS === '1';
const runs = [
  ['Chromium, desktop', chromium, { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1 }, { screenshots }],
  ['WebKit, iPhone', webkit, devices['iPhone 14'], { screenshots: false }],
];
for (const [name, engine, options, extra] of runs) {
  const browser = await engine.launch();
  try {
    console.log(`${name}: passed`, JSON.stringify(await owner(browser, options, extra)));
  } finally {
    await browser.close();
  }
}
