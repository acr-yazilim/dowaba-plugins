# DoWaba App AI — Node.js Sunucu SDK

Sifir bagimlilikli Node 18+ (ESM) istemcisi ve TypeScript tip tanimlari.

```js
import { AppAiClient } from './index.js';

const client = new AppAiClient({
  appId: process.env.DOWABA_APP_ID,
  secret: process.env.DOWABA_APP_SECRET,
});

const user = await client.syncUser('user_42', { name: 'Ayse' });
const hold = await client.holdCredit(user.dowaba_user_id, {
  hold_id: 9001,
  provider: 'gemini',
  max_seconds: 300,
});
const session = await client.mintVoiceSessionToken({
  dowaba_user_id: user.dowaba_user_id,
  provider: 'gemini',
  allow_platform: true,
  hold_id: hold.hold_id,
  transcription: true,
  site_id: 135, // opsiyonel
  system_prompt: 'Bilmedigin bilgiyi uydurma; bilmedigini acikca soyle.',
});
```

## Ornek Sunucu & Test

```bash
npm test
DOWABA_APP_ID=dwa_... DOWABA_APP_SECRET=dwsk_... node example-server.js
```
