// Tests over real HTTP: headers, page caches, links for the customer, setup screen.
// Run by test/run.sh. Needs SEED (json file from seed.php) and ADMIN_PASSWORD.
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const SHOP = 'http://localhost:8090';
const API = `${SHOP}/wp-json/dowaba/v1`;
const { key, ids } = JSON.parse(readFileSync(process.env.SEED, 'utf8'));
const auth = (token = key) => ({ Authorization: `Bearer ${token}` });
const post = (path, body, token) => fetch(API + path, {
  method: 'POST',
  headers: { ...auth(token), 'Content-Type': 'application/json' },
  body: JSON.stringify(body),
});

/** A browser with cookies. It does not follow redirects by itself. */
function browser() {
  const cookies = new Map();
  return async function open(url, options = {}) {
    const response = await fetch(url, {
      redirect: 'manual',
      ...options,
      headers: { Cookie: [...cookies].map(([name, value]) => `${name}=${value}`).join('; '), ...options.headers },
    });
    for (const line of response.headers.getSetCookie()) {
      const [, name, value] = line.match(/^([^=]+)=([^;]*)/);
      cookies.set(name, value);
    }
    return response;
  };
}

/** Follows redirects inside the shop and returns the last address and page. */
async function visit(open, url) {
  for (let step = 0; step < 6; step++) {
    const response = await open(url);
    const next = response.headers.get('location');
    if (!next) return { url, status: response.status, html: await response.text() };
    url = new URL(next, url).href;
  }
  throw new Error(`too many redirects: ${url}`);
}

const buyer = { name: 'Ali Demir', phone: '05551112233', address: 'Bağdat Cad. 1', city: 'İstanbul' };

test('the manifest is public and contains no secret', async () => {
  const response = await fetch(`${API}/manifest`, { headers: { Origin: 'https://dowaba.com' } });
  const text = await response.text();
  assert.equal(response.status, 200);
  assert.equal(JSON.parse(text).connection.base_url, API);
  assert.equal(JSON.parse(text).functions.length, 10);
  assert.doesNotMatch(text, /wcm_[a-f0-9]{8}/);
  assert.equal(response.headers.get('access-control-allow-origin'), 'https://dowaba.com');
});

test('answers and refusals are never stored by a page cache and set no cookie', async () => {
  for (const [headers, status] of [[auth(), 200], [{}, 401]]) {
    const response = await fetch(`${API}/products?q=fincan`, { headers });
    assert.equal(response.status, status);
    assert.match(response.headers.get('cache-control'), /no-store/);
    assert.deepEqual(response.headers.getSetCookie(), []);
  }
  const preview = await post('/order/preview', { items: [{ product_id: ids.virtual }], customer: buyer });
  assert.equal(preview.status, 200);
  assert.deepEqual(preview.headers.getSetCookie(), []);
});

test('a store with plain permalinks works too', async () => {
  // DoWaba adds the path to base_url and joins the parameters with "&", because base_url already has a "?".
  const response = await fetch(`${SHOP}/index.php?rest_route=/dowaba/v1/products&q=fincan`, { headers: auth() });
  assert.equal(response.status, 200);
  assert.equal((await response.json()).count, 1);
});

test('the limit counts only products that visitors find', async () => {
  for (const query of ['Masa', 'Aydinlatma']) { // a word of the names, the name of the category
    for (const limit of [1, 10]) {
      const answer = await (await fetch(`${API}/products?q=${query}&limit=${limit}`, { headers: auth() })).json();
      assert.deepEqual(answer.data.map((product) => product.product_id), [ids.lamp], `${query}, limit ${limit}`);
    }
  }
  // The shop agrees: WooCommerce opens the product at once when its own search finds only one.
  const page = await fetch(`${SHOP}/?s=Masa&post_type=product`);
  assert.ok(page.redirected && (await page.text()).includes(` postid-${ids.lamp} `), page.url);
});

test('two confirmations at the same moment create one order', async () => {
  const preview = await (await post('/order/preview', { items: [{ product_id: ids.virtual }], customer: buyer })).json();
  const body = { preview_id: preview.preview_id, confirmed: true };
  const answers = await Promise.all([1, 2, 3, 4].map(() => post('/order/confirm', body)));
  assert.deepEqual(answers.map((a) => a.status).sort(), [200, 410, 410, 410]);
});

test('the customer can pay with the link of the order', async () => {
  const preview = await (await post('/order/preview', { items: [{ product_id: ids.cup, quantity: 2 }], customer: buyer })).json();
  assert.equal(preview.summary.total, 224);
  const order = (await (await post('/order/confirm', { preview_id: preview.preview_id, confirmed: true })).json()).data;
  const page = await visit(browser(), order.payment_url);
  assert.equal(page.status, 200);
  assert.match(page.html, /id="order_review"/);
  assert.match(page.html, /Cash on delivery/);
  assert.match(page.html, /224[.,]00/);
});

test('the checkout link puts the product in the cart', async () => {
  const product = (await (await fetch(`${API}/product/${ids.glass}`, { headers: auth() })).json()).data;
  const open = browser();
  const page = await visit(open, product.buy_url);
  assert.match(page.url, /\/checkout\//);
  const cart = await (await open(`${SHOP}/wp-json/wc/store/v1/cart`)).json();
  assert.deepEqual(cart.items.map((item) => [item.id, item.quantity]), [[ids.glass, 1]]);
});

test('customer data only for the proven WhatsApp number', async () => {
  const lookup = (body) => post('/customer/lookup', body);
  assert.equal((await lookup({ identity_channel: 'whatsapp', identity_phone: '905321234567' })).status, 200);
  assert.equal((await lookup({ identity_channel: 'instagram', identity_phone: '905321234567' })).status, 403);
  assert.equal((await lookup({ identity_channel: 'whatsapp', identity_phone: '905550000000' })).status, 404);
  // Italy: the landline 0331 1234567 and the mobile phone 331 1234567 belong to two people.
  assert.equal((await lookup({ identity_channel: 'whatsapp', identity_phone: '3903311234567' })).status, 200);
  assert.equal((await lookup({ identity_channel: 'whatsapp', identity_phone: '393311234567' })).status, 404);
  // Two accounts have this short number: nobody is chosen.
  assert.equal((await lookup({ identity_channel: 'whatsapp', identity_phone: '43151234' })).status, 404);
  // This is what a store that was connected with version 0.3 still sends.
  const old = await lookup({ phone: '05321234567', email: 'ayse@example.com' });
  assert.equal(old.status, 403);
  assert.equal((await old.json()).error, 'identity_not_verified');
  assert.equal((await post('/cart/recover', { email: 'ayse@example.com', customer_id: ids.customer })).status, 403);

  // Personal data in the address of a request is not read: it would stay in the access log of the server.
  const query = new URLSearchParams({ identity_channel: 'whatsapp', identity_phone: '905321234567' });
  assert.equal((await fetch(`${API}/customer/lookup?${query}`, { headers: auth() })).status, 404);
  assert.equal((await fetch(`${API}/customer/lookup?${query}`, { method: 'POST', headers: auth() })).status, 403);
});

test('order status: number and e-mail address in the body', async () => {
  const answer = await post('/order/status', { order_id: ids.order, email: 'ayse@example.com' });
  assert.equal(answer.status, 200);
  assert.equal((await answer.json()).data.order_id, ids.order);
  assert.equal((await post('/order/status', { order_id: ids.order, email: 'x@example.com' })).status, 404);
  // Version 0.3 sent the e-mail address in the address of the request.
  assert.equal((await fetch(`${API}/order/${ids.order}?email=ayse@example.com`, { headers: auth() })).status, 404);
});

test('the link to a saved cart restores all items', async () => {
  const answer = await (await post('/cart/recover', { identity_channel: 'whatsapp', identity_phone: '905321234567' })).json();
  const open = browser();
  await visit(open, answer.data.recover_link);
  const cart = await (await open(`${SHOP}/wp-json/wc/store/v1/cart`)).json();
  assert.deepEqual(cart.items.map((item) => [item.id, item.quantity]), [[ids.cup, 2], [ids.shirt_m, 1]]);
});

test('setup screen: connect, save and disconnect', async () => {
  const PAGE = `${SHOP}/wp-admin/admin.php?page=dowaba-ai`;
  const ACTION = `${SHOP}/wp-admin/admin-post.php`;
  const open = browser();
  const send = (fields) => open(ACTION, { method: 'POST', body: new URLSearchParams(fields) });
  const nonce = async (action) => {
    const html = await (await open(PAGE)).text();
    const form = html.split('<form').find((part) => part.includes(`value="${action}"`));
    return form.match(/name="_wpnonce" value="([a-f0-9]+)"/)[1];
  };

  // A visitor without a login gets nothing.
  assert.equal((await fetch(PAGE, { redirect: 'manual' })).status, 302);
  const anonymous = await fetch(ACTION, { method: 'POST', redirect: 'manual', body: new URLSearchParams({ action: 'dowaba_ai_connect' }) });
  assert.equal(anonymous.headers.get('location')?.includes('dowaba.com') ?? false, false);

  await open(`${SHOP}/wp-login.php`);
  await open(`${SHOP}/wp-login.php`, { method: 'POST', body: new URLSearchParams({ log: 'admin', pwd: process.env.ADMIN_PASSWORD, testcookie: '1' }) });

  // The first admin page after the activation opens the setup screen, but only once.
  const first = await open(`${SHOP}/wp-admin/index.php`);
  assert.deepEqual([first.status, first.headers.get('location')], [302, PAGE]);
  assert.equal((await open(`${SHOP}/wp-admin/index.php`)).status, 200);

  // Without a nonce (a request that another website started) the key does not change.
  assert.equal((await send({ action: 'dowaba_ai_connect' })).status, 403);
  assert.equal((await fetch(`${API}/categories`, { headers: auth() })).status, 200);

  // Connect: a new key goes to dowaba.com in the part after "#". The old key stops working.
  const answer = await send({ action: 'dowaba_ai_connect', _wpnonce: await nonce('dowaba_ai_connect') });
  const target = new URL(answer.headers.get('location'));
  assert.equal(answer.status, 302);
  assert.equal(target.origin + target.pathname, 'https://dowaba.com/admin/connect');
  assert.equal(target.searchParams.get('platform'), 'woocommerce');
  assert.equal(target.searchParams.get('manifest'), `${API}/manifest`);
  const newKey = target.hash.replace('#k=', '');
  assert.match(newKey, /^wcm_[a-f0-9]{64}$/);
  assert.equal((await fetch(`${API}/categories`, { headers: auth() })).status, 401);
  assert.equal((await fetch(`${API}/categories`, { headers: auth(newKey) })).status, 200);

  // A wrong address is not saved, so DoWaba is not locked out. The other settings are saved.
  const saved = await send({ action: 'dowaba_ai_save', _wpnonce: await nonce('dowaba_ai_save'), dowaba_ai_scope_read: '1', dowaba_ai_ip_whitelist: '1.2.3', dowaba_ai_audit_retention_days: '9999' });
  assert.match(saved.headers.get('location'), /dowaba_ai_message=bad_ip/);
  assert.equal((await fetch(`${API}/categories`, { headers: auth(newKey) })).status, 200);
  assert.equal((await post('/order/preview', {}, newKey)).status, 403, 'orders are off after the box was cleared');
  assert.match(await (await open(PAGE)).text(), /name="dowaba_ai_audit_retention_days"[^>]*value="365"/);

  const off = await send({ action: 'dowaba_ai_disconnect', _wpnonce: await nonce('dowaba_ai_disconnect') });
  assert.match(off.headers.get('location'), /dowaba_ai_message=disconnected/);
  assert.equal((await fetch(`${API}/categories`, { headers: auth(newKey) })).status, 503);
  assert.match(await (await open(PAGE)).text(), /dowaba_ai_new_account/);
});
