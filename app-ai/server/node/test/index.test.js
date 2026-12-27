import assert from 'node:assert/strict';
import fs from 'node:fs';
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
