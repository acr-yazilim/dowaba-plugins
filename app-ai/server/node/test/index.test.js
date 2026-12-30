import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { AppAiClient, AppAiError, canonicalQuery } from '../index.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const vectorsPath = path.resolve(__dirname, '../../../test-vector.json');
const { vectors } = JSON.parse(fs.readFileSync(vectorsPath, 'utf8'));

test('shared HMAC v1 test vectors match byte-for-byte', () => {
  for (const v of vectors) {
    assert.equal(canonicalQuery(v.query), v.canonical_query, `canonicalQuery ${v.name}`);
    const client = new AppAiClient({ appId: 'dwa_test', secret: v.secret });
    const headers = client.signHeaders(v.method, v.path, v.body, v.query, v.timestamp, v.nonce);
    assert.equal(headers['X-Dowaba-Signature'], v.expected_signature, `signature ${v.name}`);
    assert.equal(headers['X-Dowaba-App-Id'], 'dwa_test');
    assert.equal(headers['X-Dowaba-Timestamp'], v.timestamp);
    assert.equal(headers['X-Dowaba-Nonce'], v.nonce);
  }
});

test('all App AI v1 methods hit expected endpoints and payloads', async () => {
  const calls = [];
  const fetchImpl = async (url, init) => {
    calls.push({ url, init });
    return new Response(JSON.stringify({ ok: true, dowaba_user_id: 42 }), { status: 200 });
  };

  const client = new AppAiClient({
    appId: 'dwa_demo',
    secret: 'dwsk_secret',
    baseUrl: 'https://dowaba.com/',
    fetchImpl,
  });

  await client.syncUser('u_42', { name: 'Ayse' });
  await client.getKeys(42);
  await client.updateKey(42, 'gemini', 'AIza_example', true);
  await client.getVoiceCatalog();
  await client.mintVoiceSessionToken({ dowaba_user_id: 42, provider: 'gemini', site_id: 135, transcription: true });
  await client.releaseConcurrency({ release_token: 'rel_1' });
  await client.getCreditSummary(42);
  await client.topupCredit(42, { reference: 'ord_1', amount_try: 250 });
  await client.revokeCredit({ store: 'apple', transaction_key: 'tx_1', reason: 'refund' });
  await client.holdCredit(42, { hold_id: 1001, provider: 'gemini', max_seconds: 300 });
  await client.settleCredit(42, { hold_id: 1001, billable_seconds: 90, provider: 'gemini' });
  await client.releaseCredit(42, 1001);

  assert.equal(calls.length, 12);
  assert.equal(calls[0].url, 'https://dowaba.com/api/v1/app-ai/users/sync');
  assert.equal(calls[0].init.method, 'POST');
  assert.equal(calls[0].init.redirect, 'manual');
  assert.equal(calls[0].init.body, '{"external_user_id":"u_42","name":"Ayse"}');
  assert.equal(calls[4].url, 'https://dowaba.com/api/v1/app-ai/voice/session-token');
  assert.match(calls[4].init.body, /"site_id":135/);
  assert.equal(calls[11].url, 'https://dowaba.com/api/v1/app-ai/users/42/credit/release');
});

test('non-2xx response throws AppAiError without leaking secret', async () => {
  const client = new AppAiClient({
    appId: 'dwa_demo',
    secret: 'dwsk_never_leak',
    fetchImpl: async () => new Response(
      JSON.stringify({ ok: false, error: 'credit_insufficient', message: 'Yetersiz bakiye' }),
      { status: 402 }
    ),
  });

  await assert.rejects(
    () => client.holdCredit(42, { hold_id: 5, provider: 'gemini' }),
    (err) => {
      assert.ok(err instanceof AppAiError);
      assert.equal(err.errorCode, 'credit_insufficient');
      assert.equal(err.statusCode, 402);
      assert.equal(err.message.includes('dwsk_never_leak'), false);
      return true;
    }
  );
});

const deleteCases = [
  ['delete_user_without_body', (client) => client.deleteUser(4512)],
  ['delete_user_forfeit_credit', (client) => client.deleteUser(4512, true)],
];

function recordingClient(options = {}) {
  const calls = [];
  const client = new AppAiClient({
    appId: 'dwa_test',
    secret: 'dwsk_secret',
    fetchImpl: async (url, init) => {
      calls.push({ url, init });
      return new Response('{"ok":true,"deleted":true}', { status: 200 });
    },
    ...options,
  });
  return { client, calls };
}

test('deleteUser builds exactly the requests signed in the shared vectors', async () => {
  for (const [name, call] of deleteCases) {
    const v = vectors.find((item) => item.name === name);
    const { client, calls } = recordingClient({ secret: v.secret });
    await call(client);
    assert.equal(calls.length, 1, name);
    assert.equal(calls[0].init.method, v.method, name);
    assert.equal(calls[0].url, `https://dowaba.com/${v.path}`, name);
    assert.equal(calls[0].init.body, v.body, name);
  }
});

test('deleteUser burns credit only for a literal true', async () => {
  for (const value of [false, undefined, null, 'false', 'true', 1, {}]) {
    const { client, calls } = recordingClient();
    await client.deleteUser(4512, value);
    assert.equal(calls[0].init.body, '', String(value));
  }
});

// The API answers an unknown id with 404, which callers read as "already deleted": a bad id must never be sent.
test('deleteUser rejects a bad id without sending a request', async () => {
  for (const id of [undefined, null, 0, -5, 4.5, NaN, '', 'user_42', '42/keys', '42\n', '0042', 1e15, 2 ** 53, 1e21, [4512], { id: 4512 }, true]) {
    const { client, calls } = recordingClient();
    await assert.rejects(() => client.deleteUser(id, true), TypeError, String(id));
    assert.equal(calls.length, 0, String(id));
  }
});

test('deleteUser accepts numbers and digit strings up to 15 digits', async () => {
  for (const id of [1, '4512', 999_999_999_999_999]) {
    const { client, calls } = recordingClient();
    await client.deleteUser(id);
    assert.equal(calls[0].url, `https://dowaba.com/api/v1/app-ai/users/${id}`);
  }
});

test('a connection lost while reading the answer is a transport_error', async () => {
  const server = http.createServer((req, res) => {
    res.writeHead(200, { 'Content-Length': '100' });
    res.write('{"ok":', () => res.destroy());
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  try {
    const client = new AppAiClient({
      appId: 'dwa_wire',
      secret: 'dwsk_wire',
      baseUrl: `http://127.0.0.1:${server.address().port}`,
    });
    await assert.rejects(
      () => client.deleteUser(4512),
      (err) => err instanceof AppAiError && err.errorCode === 'transport_error'
    );
  } finally {
    server.closeAllConnections?.();
    server.close();
  }
});

test('deleteUser reports every documented refusal with its details', async () => {
  for (const [status, error, extra] of [
    [404, 'not_found', {}],
    [409, 'end_user_balance_exists', { balance: 84.28, currency: 'TRY' }],
    [409, 'open_holds_exist', { retry_after: 300 }],
    [409, 'account_not_managed_by_app', {}],
  ]) {
    const { client } = recordingClient({
      fetchImpl: async () => new Response(JSON.stringify({ ok: false, error, message: 'x', ...extra }), { status }),
    });
    await assert.rejects(() => client.deleteUser(4512), (err) => {
      assert.ok(err instanceof AppAiError);
      assert.deepEqual([err.statusCode, err.errorCode], [status, error]);
      assert.deepEqual(err.response, { ok: false, error, message: 'x', ...extra });
      return true;
    });
  }
});

test('the DELETE signature covers exactly what fetch puts on the wire', async () => {
  const server = http.createServer(async (req, res) => {
    let body = '';
    for await (const chunk of req) body += chunk;
    res.end(JSON.stringify({ method: req.method, url: req.url, headers: req.headers, body }));
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  try {
    const client = new AppAiClient({
      appId: 'dwa_wire',
      secret: 'dwsk_wire',
      baseUrl: `http://127.0.0.1:${server.address().port}`,
    });
    for (const [forfeit, expectedBody] of [[false, ''], [true, '{"forfeit_credit":true}']]) {
      const sent = await client.deleteUser(4512, forfeit);
      assert.deepEqual([sent.method, sent.url, sent.body], ['DELETE', '/api/v1/app-ai/users/4512', expectedBody]);
      const bodyHash = crypto.createHash('sha256').update(expectedBody).digest('hex');
      const canonical = `v1\nDELETE\napi/v1/app-ai/users/4512\n\n${sent.headers['x-dowaba-timestamp']}\n${sent.headers['x-dowaba-nonce']}\n${bodyHash}`;
      const expected = crypto.createHmac('sha256', 'dwsk_wire').update(canonical).digest('hex');
      assert.equal(sent.headers['x-dowaba-signature'], expected);
      assert.equal(sent.headers['content-type'], 'application/json');
    }
  } finally {
    server.closeAllConnections?.();
    server.close();
  }
});
