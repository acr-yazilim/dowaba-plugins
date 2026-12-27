// Minimal zero-dependency example server for DoWaba App AI.
// Run:
//   DOWABA_APP_ID=dwa_... DOWABA_APP_SECRET=dwsk_... DOWABA_SITE_ID=135 node example-server.js
import http from 'node:http';
import { AppAiClient, AppAiError } from './index.js';

const client = new AppAiClient({
  appId: process.env.DOWABA_APP_ID || '',
  secret: process.env.DOWABA_APP_SECRET || '',
  baseUrl: process.env.DOWABA_BASE_URL || 'https://dowaba.com',
});

const defaultSiteId = process.env.DOWABA_SITE_ID ? Number(process.env.DOWABA_SITE_ID) : undefined;
let holdSeq = Date.now();

function readJson(req) {
  return new Promise((resolve, reject) => {
    let raw = '';
    req.on('data', (chunk) => { raw += chunk; });
    req.on('end', () => {
      try { resolve(raw ? JSON.parse(raw) : {}); } catch (e) { reject(e); }
    });
    req.on('error', reject);
  });
}

function sendJson(res, status, data) {
  res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
  res.end(JSON.stringify(data));
}

const server = http.createServer(async (req, res) => {
  try {
    if (req.method === 'POST' && req.url === '/api/voice/session') {
      const body = await readJson(req);
      const user = await client.syncUser(String(body.user_id || 'demo_user'), { name: body.name });
      const dowabaUserId = Number(user.dowaba_user_id);

      // Replace with your own DB-backed unique integer hold ID in production.
      const holdId = ++holdSeq;
      const hold = await client.holdCredit(dowabaUserId, {
        hold_id: holdId,
        provider: 'gemini',
        max_seconds: Number(body.max_seconds || 180),
      });

      const session = await client.mintVoiceSessionToken({
        dowaba_user_id: dowabaUserId,
        provider: 'gemini',
        allow_platform: true,
        hold_id: holdId,
        transcription: true,
        ...(defaultSiteId ? { site_id: defaultSiteId } : {}),
        system_prompt: 'Bilmedigin bir bilgi hakkinda tahmin yurutme; bilmedigini acikca soyle.',
      });

      return sendJson(res, 200, {
        ...session,
        dowaba_user_id: dowabaUserId,
        hold_id: holdId,
        max_duration_seconds: hold.max_duration_seconds,
      });
    }

    if (req.method === 'POST' && req.url === '/api/voice/settle') {
      const body = await readJson(req);
      const result = await client.settleCredit(Number(body.dowaba_user_id), {
        hold_id: Number(body.hold_id),
        billable_seconds: Number(body.billable_seconds || 0),
        provider: 'gemini',
      });
      return sendJson(res, 200, result);
    }

    sendJson(res, 404, { ok: false, error: 'not_found' });
  } catch (err) {
    if (err instanceof AppAiError) {
      return sendJson(res, err.statusCode || 502, { ok: false, error: err.errorCode, message: err.message });
    }
    sendJson(res, 500, { ok: false, error: 'server_error' });
  }
});

const port = Number(process.env.PORT || 8787);
server.listen(port, () => {
  console.log(`DoWaba App AI example server listening on http://127.0.0.1:${port}`);
});
