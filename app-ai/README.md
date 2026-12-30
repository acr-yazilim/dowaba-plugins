# DoWaba App AI — SDK ve Ornek Kodlar

Kendi mobil ya da web uygulamaniza **gercek zamanli sesli yapay zeka** (Gemini Live, OpenAI Realtime, ElevenLabs Realtime), **BYO anahtar saklama**, **kullandikca ode kredi defteri** ve **DoWaba isletme baglantisi (SSS + yan etkisiz islemler)** eklemek icin resmi sifir bagimlilikli SDK koleksiyonu.

- Panel (uygulama ac, `app_id` ve `secret` al): https://dowaba.com/admin/app-ai
- Detayli API ve gelistirici rehberi: https://dowaba.com/gelistirici-rehberi
- Hazir WebView yazili sohbet kiti (ayri paket): [`../mobile-assistant/`](../mobile-assistant/)

## Klasor Yapisi

| Parca | Yol | Aciklama |
|---|---|---|
| Yapay Zeka Ajan Standardi | [`AI_AGENT_GUIDE.md`](./AI_AGENT_GUIDE.md) | Cursor, Claude, Codex veya Antigravity'ye yapistirilip tek seferde dogru entegrasyon ureten rehber |
| Ortak HMAC Test Vektoru | [`test-vector.json`](./test-vector.json) | PHP, Node ve Python kitapliklarinin ayni imzayi urettigini dogrulayan ortak vektorler |
| PHP Sunucu SDK | [`server/php/`](./server/php/) | PHP 8.1+, sifir bagimlilik (`Dowaba\AppAi\AppAiClient`) |
| Node.js Sunucu SDK | [`server/node/`](./server/node/) | Node 18+, ESM, TypeScript tip tanimli (`@dowaba/app-ai-server`) + calisan ornek sunucu |
| Python Sunucu SDK | [`server/python/`](./server/python/) | Python 3.10+, yalniz standart kutuphane (`dowaba_app_ai`) |
| Flutter Sesli Istemci SDK | [`flutter/dowaba_app_ai/`](./flutter/dowaba_app_ai/) | Gemini Live WebSocket aktarimi, `toolCall` yonlendirme, `app-ai-voice/tool` istemcisi, gecit kapanis kodlari + ornek |

## Hizli Akis

```
Mobil / Web Istemci                 Sizin Sunucunuz                     DoWaba App AI API
1. Konusma baslat istegi -------->  2. users/sync (HMAC v1) --------->  dowaba_user_id doner
                                    3. credit/hold (kredili ise) ---->  hold_id + max_duration_seconds
                                    4. voice/session-token ---------->  token, ws_url, business?
   <-- token, ws_url, business ---
5. WebSocket baglantisi (?access_token=<token>) --> Gemini Live (veya DoWaba Ses Gecidi)
6. business.tools icindeki cagri -----------------> POST https://dowaba.com/api/v1/app-ai-voice/tool
7. Yerel tools icindeki cagri -> uygulama icinde calisir -> toolResponse ile modele doner
8. Konusma biter ---------------->  9. credit/settle (veya release) ->  kesinlesen tutar / iade
```

> **Guvenlik kurali:** `dwsk_...` gizli anahtari yalniz sizin sunucunuzda durur; mobil uygulamaya veya tarayiciya asla konmaz. Telefon yalniz kisa omurlu `token` ve (varsa) `business.tool_token` degerlerini gorur.

## Kisiyi Silme

Kullaniciniz verisinin silinmesini isterse ya da hesabini kapatirsa sunucunuzdan tek cagri yeterlidir. Islem geri alinamaz.

| Dil | Cagri | Kalan krediyi yakma onayiyla |
|---|---|---|
| PHP | `$client->deleteUser($id)` | `$client->deleteUser($id, true)` |
| Node.js | `await client.deleteUser(id)` | `await client.deleteUser(id, true)` |
| Python | `client.delete_user(id)` | `client.delete_user(id, True)` |

Kullanilmamis kredisi olan kisi onay olmadan silinmez; paket `409 end_user_balance_exists` hatasi verir. Yanitlarin tam listesi: [`AI_AGENT_GUIDE.md`](./AI_AGENT_GUIDE.md) bolum 3. Surum notlari: [`server/CHANGELOG.md`](./server/CHANGELOG.md).

## Testleri Calistirma

```bash
php app-ai/server/php/tests/run.php
(cd app-ai/server/node && npm test)
(cd app-ai/server/python && python3 -m unittest -v)
(cd app-ai/flutter/dowaba_app_ai && flutter test)
```

## Lisans

[MIT](../opencart/LICENSE) — ACR Yapay Zeka (DoWaba)
