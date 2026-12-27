export interface DowabaClientOptions {
  apiKey: string;
  widgetSecret: string;
  baseUrl?: string;
  fetch?: typeof fetch;
  now?: () => number;
}
export interface CreateTicketOptions extends DowabaClientOptions {
  userId: string | number;
  name?: string;
  email?: string;
  locale?: string;
  /** Dowaba mobil paketinin gönderdiği PKCE S256 özeti. */
  codeChallenge?: string;
}
export function createTicket(opts: CreateTicketOptions): Promise<{ url: string; expires_in: number }>;
export function revokeSessions(opts: DowabaClientOptions & { userId: string | number }): Promise<void>;
export function sign(timestamp: number, body: string, secret: string): string;
export class DowabaAssistantError extends Error {
  code: string;
  status: number;
}
