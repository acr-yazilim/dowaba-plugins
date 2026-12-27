'use strict';
/**
 * Örnek sunucu — Flutter örnek uygulamasının bilet aldığı uç (yalnız deneme için).
 *
 *   DOWABA_API_KEY=dsk_... DOWABA_WIDGET_SECRET=... DEMO_USER_ID=42 node example-server.js
 *   → POST http://localhost:8787/dowaba-ticket  { "code_challenge": "..." }  →  { "url": "..." }
 *
 * ⚠️ Gerçek sunucunuzda kullanıcı kimliğini KENDİ oturumunuzdan alın (DEMO_USER_ID yalnız örnek).
 * Uç yalnız oturum açmış kullanıcıya bilet vermeli; yanıt önbelleğe alınmamalı.
 */
const http = require('node:http');
const { createTicket, DowabaAssistantError } = require('./index');

const PORT = Number(process.env.PORT || 8787);

const server = http.createServer((req, res) => {
  if (req.method !== 'POST' || req.url !== '/dowaba-ticket') {
    res.writeHead(404).end();
    return;
  }
  let raw = '';
  req.on('data', (chunk) => {
    raw += chunk;
    if (raw.length > 4096) req.destroy();
  });
  req.on('end', async () => {
    let body = {};
    try { body = JSON.parse(raw || '{}'); } catch (e) { body = {}; }
    try {
      const ticket = await createTicket({
        apiKey: process.env.DOWABA_API_KEY,
        widgetSecret: process.env.DOWABA_WIDGET_SECRET,
        baseUrl: process.env.DOWABA_BASE_URL || 'https://dowaba.com',
        userId: process.env.DEMO_USER_ID || 'demo-1',
        name: 'Demo Kullanıcı',
        locale: 'tr',
        codeChallenge: typeof body.code_challenge === 'string' ? body.code_challenge : undefined,
      });
      res.writeHead(200, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
      res.end(JSON.stringify({ url: ticket.url }));
    } catch (e) {
      const code = e instanceof DowabaAssistantError ? e.code : 'internal';
      res.writeHead(502, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({ error: code }));
    }
  });
});

server.listen(PORT, () => console.log(`Örnek bilet ucu: http://localhost:${PORT}/dowaba-ticket`));
