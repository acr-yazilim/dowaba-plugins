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

## Kisiyi silme

Geri alinamaz. `dowaba_user_id` degerini kendi veritabaninizdan okuyun; telefondan gelen numarayla silmeyin.

```js
try {
  await client.deleteUser(user.dowaba_user_id);
} catch (err) {
  if (err.errorCode !== 'not_found') throw err; // not_found: kisi daha once silinmis
}
// Kisi silindi: dowaba_user_id degerini kendi veritabaninizdan da silin.
```

Su yanitlarda kisi **silinmemistir**:

- `end_user_balance_exists`: kullanilmamis kredi var. `err.response.balance` ve `err.response.currency` degerini kullaniciya gosterin. Kullanici kredisinin yanmasini kabul ederse `client.deleteUser(user.dowaba_user_id, true)` cagirin; yanan kredi kimseye geri donmez.
- `open_holds_exist`: acik konusma var. `err.response.retry_after` saniye sonra yeniden deneyin.
- `account_not_managed_by_app`: hesap artik bir DoWaba hesabi; DoWaba destegine yazin.

Baglanti koparsa (`transport_error`) sonuc belli degildir. Ayni cagriyi yeniden gonderin; kisi silinmisse `not_found` doner.

## Ornek Sunucu & Test

```bash
npm test
DOWABA_APP_ID=dwa_... DOWABA_APP_SECRET=dwsk_... node example-server.js
```
