'use strict';
// sdk/server/node — node --test. Ortak vektör: sdk/server/test-vector.json
const test = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { createTicket, revokeSessions, sign, DowabaAssistantError } = require('..');
const vec = require('../../test-vector.json');

function sahteFetch(status, body, kayit) {
  return async (url, init) => {
    kayit.push({ url, init });
    return { ok: status >= 200 && status < 300, status, json: async () => body };
  };
}

test('imza ortak test vektörüyle aynı', () => {
  const s = vec.signature;
  assert.equal(sign(s.timestamp, s.body, s.widget_secret), s.expected);
});

test('createTicket: uç, başlıklar, gövde, geçerli imza; sır başlıkta yok', async () => {
  const kayit = [];
  const now = () => 1760000000123;
  const t = await createTicket({
    apiKey: 'dsk_test', widgetSecret: 'gizli', baseUrl: 'https://dowaba.com/', now,
    fetch: sahteFetch(201, { url: 'https://dowaba.com/asistan-ekrani/abc', expires_in: 120 }, kayit),
    userId: 'u-42', name: 'Ayşe', locale: 'tr', codeChallenge: 'ch', email: '',
  });
  assert.deepEqual(t, { url: 'https://dowaba.com/asistan-ekrani/abc', expires_in: 120 });
  const { url, init } = kayit[0];
  assert.equal(url, 'https://dowaba.com/api/assistant/tickets');
  assert.equal(init.method, 'POST');
  assert.equal(init.redirect, 'manual');
  assert.equal(init.body, '{"user_id":"u-42","name":"Ayşe","locale":"tr","code_challenge":"ch"}');
  assert.equal(init.headers['X-Dowaba-Timestamp'], '1760000000');
  const beklenen = crypto.createHmac('sha256', 'gizli').update(`1760000000.${init.body}`).digest('hex');
  assert.equal(init.headers['X-Dowaba-Signature'], beklenen);
  assert.ok(!JSON.stringify(init.headers).includes('gizli'));
});

test('tam sayı kimlik türünü korur', async () => {
  const kayit = [];
  await createTicket({ apiKey: 'k', widgetSecret: 's', userId: 42, fetch: sahteFetch(201, { url: 'https://dowaba.com/asistan-ekrani/x' }, kayit) });
  assert.equal(kayit[0].init.body, '{"user_id":42}');
});

test('hata yanıtı kodu ve durumu taşır', async () => {
  await assert.rejects(
    createTicket({ apiKey: 'k', widgetSecret: 's', userId: '1', fetch: sahteFetch(403, { error: 'hosted_assistant_disabled' }, []) }),
    (e) => e instanceof DowabaAssistantError && e.code === 'hosted_assistant_disabled' && e.status === 403,
  );
});

test('ağ hatası network koduna döner', async () => {
  await assert.rejects(
    createTicket({ apiKey: 'k', widgetSecret: 's', userId: '1', fetch: async () => { throw new Error('ECONNRESET'); } }),
    (e) => e.code === 'network',
  );
});

test('eksik ayar ve kimlik reddedilir', async () => {
  await assert.rejects(createTicket({ apiKey: '', widgetSecret: 's', userId: '1' }), (e) => e.code === 'config');
  await assert.rejects(createTicket({ apiKey: 'k', widgetSecret: 's', userId: '' }), (e) => e.code === 'config');
});

test('revokeSessions doğru uca gider', async () => {
  const kayit = [];
  await revokeSessions({ apiKey: 'k', widgetSecret: 's', userId: 'u-1', fetch: sahteFetch(200, { success: true }, kayit) });
  assert.equal(kayit[0].url, 'https://dowaba.com/api/assistant/tickets/revoke');
  assert.equal(kayit[0].init.body, '{"user_id":"u-1"}');
});
