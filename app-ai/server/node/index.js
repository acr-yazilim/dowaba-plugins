import crypto from 'node:crypto';

const WRITE_METHODS = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

export class AppAiError extends Error {
  /**
   * @param {string} errorCode
   * @param {number} statusCode
   * @param {string} message
   * @param {Record<string, unknown>} [response]
   */
  constructor(errorCode, statusCode, message, response = {}) {
    super(message);
    this.name = 'AppAiError';
    this.errorCode = errorCode;
    this.statusCode = statusCode;
    this.response = response;
  }
}

/**
 * RFC3986 percent-encoding matching PHP http_build_query(..., PHP_QUERY_RFC3986).
 * @param {string} value
 * @returns {string}
 */
function encodeRfc3986(value) {
  return encodeURIComponent(value).replace(/[!'()*]/g, (ch) =>
    `%${ch.charCodeAt(0).toString(16).toUpperCase()}`
  );
}

/**
 * Flattens nested objects/arrays into PHP-compatible sorted query pairs.
 * @param {Record<string, unknown> | null | undefined} params
 * @returns {string}
 */
export function canonicalQuery(params) {
  if (!params || typeof params !== 'object') return '';
  const pairs = [];

  const append = (prefix, value) => {
    if (value === undefined || value === null) return;
    if (Array.isArray(value)) {
      value.forEach((item, idx) => append(`${prefix}[${idx}]`, item));
      return;
    }
    if (typeof value === 'object') {
      Object.keys(value)
        .sort()
        .forEach((k) => append(`${prefix}[${k}]`, value[k]));
      return;
    }
    const strVal = typeof value === 'boolean' ? (value ? '1' : '0') : String(value);
    pairs.push(`${encodeRfc3986(prefix)}=${encodeRfc3986(strVal)}`);
  };

  Object.keys(params)
    .sort()
    .forEach((key) => append(key, params[key]));

  return pairs.join('&');
}

/**
 * DoWaba App AI v1 — zero-dependency Node.js server client (Node 18+).
 * Keep dwsk_... strictly on your server; never ship it in mobile/browser code.
 */
export class AppAiClient {
  /**
   * @param {{ appId: string, secret: string, baseUrl?: string, timeoutMs?: number, fetchImpl?: typeof fetch }} options
   */
  constructor({ appId, secret, baseUrl = 'https://dowaba.com', timeoutMs = 15000, fetchImpl = globalThis.fetch }) {
    if (!appId || !String(appId).trim() || !secret || !String(secret).trim()) {
      throw new Error('DoWaba App AI: appId and secret are required.');
    }
    if (typeof fetchImpl !== 'function') {
      throw new Error('DoWaba App AI: fetch implementation is required (Node 18+).');
    }
    this.appId = String(appId).trim();
    this.secret = String(secret).trim();
    this.baseUrl = String(baseUrl).replace(/\/+$/, '');
    this.timeoutMs = timeoutMs;
    this.fetchImpl = fetchImpl;
  }

  /**
   * @param {string} method
   * @param {string} path
   * @param {string} [rawBody]
   * @param {Record<string, unknown>} [query]
   * @param {string} [timestamp]
   * @param {string} [nonce]
   * @returns {Record<string, string>}
   */
  signHeaders(method, path, rawBody = '', query = {}, timestamp = undefined, nonce = undefined) {
    const upperMethod = String(method).toUpperCase();
    const cleanPath = String(path).replace(/^\/+/, '');
    const ts = timestamp !== undefined ? String(timestamp) : String(Math.floor(Date.now() / 1000));
    const reqNonce = nonce !== undefined ? String(nonce) : crypto.randomBytes(16).toString('hex');
    const cq = canonicalQuery(query);
    const bodyHash = crypto.createHash('sha256').update(rawBody, 'utf8').digest('hex');

    const canonical = ['v1', upperMethod, cleanPath, cq, ts, reqNonce, bodyHash].join('\n');
    const signature = crypto.createHmac('sha256', this.secret).update(canonical, 'utf8').digest('hex');

    /** @type {Record<string, string>} */
    const headers = {
      Accept: 'application/json',
      'X-Dowaba-App-Id': this.appId,
      'X-Dowaba-Timestamp': ts,
      'X-Dowaba-Nonce': reqNonce,
      'X-Dowaba-Signature': signature,
    };

    if (rawBody !== '' || WRITE_METHODS.has(upperMethod)) {
      headers['Content-Type'] = 'application/json';
    }

    return headers;
  }

  /**
   * @param {string} externalUserId
   * @param {{ email?: string | null, name?: string | null }} [options]
   */
  syncUser(externalUserId, options = {}) {
    const payload = { external_user_id: String(externalUserId) };
    if (options.email) payload.email = String(options.email);
    if (options.name) payload.name = String(options.name);
    return this.request('POST', 'api/v1/app-ai/users/sync', payload);
  }

  /**
   * Permanently deletes an end user and their data. This cannot be undone.
   *
   * Unused credit blocks the deletion (409 `end_user_balance_exists`). Pass `true` as forfeitCredit only when that
   * credit may be burned: it is returned to nobody. On a retry, 404 `not_found` means the user is already deleted.
   * @param {number} dowabaUserId
   * @param {boolean} [forfeitCredit]
   */
  async deleteUser(dowabaUserId, forfeitCredit = false) {
    // The API answers an unknown id with the same 404 as a deleted user, so a bad id must not be sent.
    // 15 digits stay below Number.MAX_SAFE_INTEGER: a rounded number would point to someone else.
    if (!['number', 'string'].includes(typeof dowabaUserId) || !/^[1-9]\d{0,14}$/.test(String(dowabaUserId))) {
      throw new TypeError('DoWaba App AI: dowabaUserId must be a positive integer.');
    }
    return this.request(
      'DELETE',
      `api/v1/app-ai/users/${dowabaUserId}`,
      // Only a literal true burns credit; "false" or 1 must not.
      forfeitCredit === true ? { forfeit_credit: true } : null
    );
  }

  /** @param {number} dowabaUserId */
  getKeys(dowabaUserId) {
    return this.request('GET', `api/v1/app-ai/users/${dowabaUserId}/keys`);
  }

  /**
   * @param {number} dowabaUserId
   * @param {'gemini' | 'openai' | 'elevenlabs'} provider
   * @param {string | null} apiKey
   * @param {boolean} [byoKeyDeclarationAccepted]
   */
  updateKey(dowabaUserId, provider, apiKey, byoKeyDeclarationAccepted = false) {
    return this.request('PUT', `api/v1/app-ai/users/${dowabaUserId}/keys`, {
      provider,
      api_key: apiKey,
      byo_key_declaration_accepted: Boolean(byoKeyDeclarationAccepted),
    });
  }

  getVoiceCatalog() {
    return this.request('GET', 'api/v1/app-ai/voice/catalog');
  }

  /** @param {Record<string, unknown>} payload */
  mintVoiceSessionToken(payload) {
    return this.request('POST', 'api/v1/app-ai/voice/session-token', payload);
  }

  /** @param {{ release_token?: string, hold_id?: number }} options */
  releaseConcurrency(options) {
    const payload = {};
    if (options?.release_token) payload.release_token = String(options.release_token);
    if (options?.hold_id !== undefined && options?.hold_id !== null) payload.hold_id = Number(options.hold_id);
    return this.request('POST', 'api/v1/app-ai/voice/release-concurrency', payload);
  }

  /** @param {number} dowabaUserId */
  getCreditSummary(dowabaUserId) {
    return this.request('GET', `api/v1/app-ai/users/${dowabaUserId}/credit/summary`);
  }

  /**
   * @param {number} dowabaUserId
   * @param {{ reference: string, amount_try: number, source?: string, external_price_try?: number }} options
   */
  topupCredit(dowabaUserId, options) {
    const payload = {
      source: options.source ?? 'owner_wallet',
      reference: options.reference,
      amount_try: options.amount_try,
    };
    if (options.external_price_try !== undefined && options.external_price_try !== null) {
      payload.external_price_try = options.external_price_try;
    }
    return this.request('POST', `api/v1/app-ai/users/${dowabaUserId}/credit/topup`, payload);
  }

  /** @param {Record<string, unknown>} options */
  revokeCredit(options) {
    const payload = {};
    for (const key of ['source', 'store', 'reference', 'transaction_key', 'reason', 'dowaba_user_id']) {
      if (options[key] !== undefined && options[key] !== null && options[key] !== '') {
        payload[key] = options[key];
      }
    }
    return this.request('POST', 'api/v1/app-ai/credit/revoke', payload);
  }

  /**
   * @param {number} dowabaUserId
   * @param {{ hold_id: number, provider: string, model?: string, max_seconds?: number, min_seconds?: number }} options
   */
  holdCredit(dowabaUserId, options) {
    const payload = {
      hold_id: Number(options.hold_id),
      provider: options.provider,
    };
    if (options.model) payload.model = options.model;
    if (options.max_seconds !== undefined) payload.max_seconds = Number(options.max_seconds);
    if (options.min_seconds !== undefined) payload.min_seconds = Number(options.min_seconds);
    return this.request('POST', `api/v1/app-ai/users/${dowabaUserId}/credit/hold`, payload);
  }

  /**
   * @param {number} dowabaUserId
   * @param {{ hold_id: number, billable_seconds: number, provider?: string, model?: string }} options
   */
  settleCredit(dowabaUserId, options) {
    const payload = {
      hold_id: Number(options.hold_id),
      billable_seconds: Number(options.billable_seconds),
    };
    if (options.provider) payload.provider = options.provider;
    if (options.model) payload.model = options.model;
    return this.request('POST', `api/v1/app-ai/users/${dowabaUserId}/credit/settle`, payload);
  }

  /**
   * @param {number} dowabaUserId
   * @param {number} holdId
   */
  releaseCredit(dowabaUserId, holdId) {
    return this.request('POST', `api/v1/app-ai/users/${dowabaUserId}/credit/release`, {
      hold_id: Number(holdId),
    });
  }

  /**
   * @param {string} method
   * @param {string} path
   * @param {Record<string, unknown> | null} [payload]
   * @param {Record<string, unknown>} [query]
   */
  async request(method, path, payload = null, query = {}) {
    const upperMethod = String(method).toUpperCase();
    const cleanPath = String(path).replace(/^\/+/, '');
    const cq = canonicalQuery(query);

    if (cq !== '' && WRITE_METHODS.has(upperMethod)) {
      throw new Error('DoWaba App AI: query string is forbidden on write requests.');
    }

    const rawBody = payload !== null ? JSON.stringify(payload) : '';
    const url = `${this.baseUrl}/${cleanPath}${cq ? `?${cq}` : ''}`;
    const headers = this.signHeaders(upperMethod, cleanPath, rawBody, query);

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), this.timeoutMs);

    let res;
    let text;
    try {
      res = await this.fetchImpl(url, {
        method: upperMethod,
        headers,
        body: WRITE_METHODS.has(upperMethod) ? rawBody : undefined,
        redirect: 'manual',
        signal: controller.signal,
      });
      text = await res.text();
    } catch (err) {
      throw new AppAiError('transport_error', 0, `DoWaba App AI connection failed: ${err?.message || err}`);
    } finally {
      clearTimeout(timer);
    }

    let decoded = null;
    if (text) {
      try {
        decoded = JSON.parse(text);
      } catch {
        decoded = null;
      }
    }

    const data = decoded && typeof decoded === 'object' ? decoded : {};
    if (!res.ok) {
      const code = String(data.error || data.code || 'http_error');
      const message = String(data.message || `DoWaba App AI request failed (HTTP ${res.status}).`);
      throw new AppAiError(code, res.status, message, data);
    }

    if (decoded === null || typeof decoded !== 'object') {
      throw new AppAiError('invalid_response', res.status, 'DoWaba App AI returned non-JSON response.');
    }

    return decoded;
  }
}
