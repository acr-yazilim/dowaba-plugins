'use strict';

/**
 * Dowaba Mobil Entegrasyon Kiti — sunucu kitaplığı (Node 18+, bağımlılık yok).
 *
 * Mobil uygulamanız asistanı açacağı zaman sunucunuz Dowaba'dan tek kullanımlık bir açılış
 * adresi alır ve uygulamaya verir. Widget Secret yalnız imza için kullanılır; ağdan geçmez.
 * Sözleşme: https://dowaba.com/uygulama-ici-asistan
 *
 *   const { createTicket } = require('@dowaba/assistant-server');
 *   const { url } = await createTicket({
 *     apiKey: 'dsk_...',
 *     widgetSecret: process.env.DOWABA_WIDGET_SECRET,
 *     userId: req.user.id,
 *     name: req.user.name,
 *     locale: 'tr',
 *     codeChallenge: req.body.code_challenge, // Dowaba mobil paketi gönderir
 *   });
 *   res.json({ url });
 */

const crypto = require('node:crypto');

class DowabaAssistantError extends Error {
  constructor(code, status, message) {
    super(message);
    this.name = 'DowabaAssistantError';
    this.code = code;
    this.status = status;
  }
}

/** hex(HMAC-SHA256("<timestamp>.<gövde>", widgetSecret)) */
function sign(timestamp, body, secret) {
  return crypto.createHmac('sha256', secret).update(`${timestamp}.${body}`, 'utf8').digest('hex');
}

function userIdValue(userId) {
  return typeof userId === 'number' && Number.isInteger(userId) ? userId : String(userId);
}

async function post(opts, path, payload) {
  const { apiKey, widgetSecret, baseUrl = 'https://dowaba.com', fetch: f = globalThis.fetch, now = Date.now } = opts;
  if (!apiKey || !widgetSecret) {
    throw new DowabaAssistantError('config', 0, 'Dowaba: apiKey ve widgetSecret gerekli.');
  }
  if (typeof f !== 'function') {
    throw new DowabaAssistantError('config', 0, 'Dowaba: fetch bulunamadı (Node 18+ gerekir).');
  }

  const body = JSON.stringify(payload);
  const ts = Math.floor(now() / 1000);
  let res;
  try {
    res = await f(baseUrl.replace(/\/+$/, '') + path, {
      method: 'POST',
      redirect: 'manual',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Api-Key': apiKey,
        'X-Dowaba-Timestamp': String(ts),
        'X-Dowaba-Signature': sign(ts, body, widgetSecret),
      },
      body,
    });
  } catch (e) {
    throw new DowabaAssistantError('network', 0, `Dowaba bağlantı hatası: ${e && e.message}`);
  }

  let data = {};
  try { data = await res.json(); } catch (e) { data = {}; }
  if (!res.ok) {
    const code = (data && typeof data.error === 'string') ? data.error : `http_${res.status}`;
    throw new DowabaAssistantError(code, res.status, `Dowaba isteği başarısız: ${code}`);
  }
  return data || {};
}

/**
 * Kullanıcı için açılış bileti üretir.
 * @returns {Promise<{url: string, expires_in: number}>}
 */
async function createTicket(opts) {
  if (opts.userId === undefined || opts.userId === null || opts.userId === '') {
    throw new DowabaAssistantError('config', 0, 'Dowaba: userId gerekli.');
  }
  const payload = { user_id: userIdValue(opts.userId) };
  for (const [key, field] of [['name', 'name'], ['email', 'email'], ['locale', 'locale'], ['codeChallenge', 'code_challenge']]) {
    if (opts[key] !== undefined && opts[key] !== null && opts[key] !== '') payload[field] = String(opts[key]);
  }
  const data = await post(opts, '/api/assistant/tickets', payload);
  if (typeof data.url !== 'string') {
    throw new DowabaAssistantError('invalid_response', 0, 'Dowaba: beklenmeyen yanıt.');
  }
  return { url: data.url, expires_in: Number(data.expires_in) || 0 };
}

/** Kullanıcının bütün açık asistan oturumlarını kapatır (çıkış, hesap silme, yetki kaldırma). */
async function revokeSessions(opts) {
  await post(opts, '/api/assistant/tickets/revoke', { user_id: userIdValue(opts.userId) });
}

module.exports = { createTicket, revokeSessions, sign, DowabaAssistantError };
