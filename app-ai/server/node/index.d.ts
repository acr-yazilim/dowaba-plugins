export class AppAiError extends Error {
  errorCode: string;
  statusCode: number;
  response: Record<string, unknown>;
  constructor(errorCode: string, statusCode: number, message: string, response?: Record<string, unknown>);
}

export function canonicalQuery(params?: Record<string, unknown> | null): string;

export interface AppAiClientOptions {
  appId: string;
  secret: string;
  baseUrl?: string;
  timeoutMs?: number;
  fetchImpl?: typeof fetch;
}

export class AppAiClient {
  constructor(options: AppAiClientOptions);
  signHeaders(
    method: string,
    path: string,
    rawBody?: string,
    query?: Record<string, unknown>,
    timestamp?: string,
    nonce?: string
  ): Record<string, string>;
  syncUser(externalUserId: string, options?: { email?: string | null; name?: string | null }): Promise<Record<string, any>>;
  /** Permanent. A user with unused credit is refused with 409 unless `forfeitCredit` is true, which burns that credit. */
  deleteUser(dowabaUserId: number, forfeitCredit?: boolean): Promise<Record<string, any>>;
  getKeys(dowabaUserId: number): Promise<Record<string, any>>;
  updateKey(
    dowabaUserId: number,
    provider: 'gemini' | 'openai' | 'elevenlabs',
    apiKey: string | null,
    byoKeyDeclarationAccepted?: boolean
  ): Promise<Record<string, any>>;
  getVoiceCatalog(): Promise<Record<string, any>>;
  mintVoiceSessionToken(payload: Record<string, unknown>): Promise<Record<string, any>>;
  releaseConcurrency(options: { release_token?: string; hold_id?: number }): Promise<Record<string, any>>;
  getCreditSummary(dowabaUserId: number): Promise<Record<string, any>>;
  topupCredit(
    dowabaUserId: number,
    options: { reference: string; amount_try: number; source?: string; external_price_try?: number }
  ): Promise<Record<string, any>>;
  revokeCredit(options: {
    source?: string;
    store?: string;
    reference?: string;
    transaction_key?: string;
    reason?: string;
    dowaba_user_id?: number;
  }): Promise<Record<string, any>>;
  holdCredit(
    dowabaUserId: number,
    options: { hold_id: number; provider: string; model?: string; max_seconds?: number; min_seconds?: number }
  ): Promise<Record<string, any>>;
  settleCredit(
    dowabaUserId: number,
    options: { hold_id: number; billable_seconds: number; provider?: string; model?: string }
  ): Promise<Record<string, any>>;
  releaseCredit(dowabaUserId: number, holdId: number): Promise<Record<string, any>>;
  request(
    method: string,
    path: string,
    payload?: Record<string, unknown> | null,
    query?: Record<string, unknown>
  ): Promise<Record<string, any>>;
}
