# DoWaba App AI Uygulama Standardi (Yapay Zeka Ajan Rehberi)

Bu metni Cursor, Claude, Codex veya Antigravity'ye oldugu gibi yapistirip kendi projenize DoWaba App AI sesli asistan entegrasyonunu hatasiz kurdurabilirsiniz.

## 1. Temel Mimari (Bozma)

1. `dwsk_...` gizli anahtari **yalniz sunucunuzda** durur. Mobil uygulamaya veya tarayiciya konmaz.
2. Sunucunuz `/api/v1/app-ai/*` uclarini **HMAC-SHA256 v1** ile imzalar.
3. Telefon aldigi `ws_url` ve `token` ile sesli baglanti kurar. Adreste `access_token=<token>` sorgu parametresi olarak eklenir.
4. `business.tools` listesindeki cagrilar telefon tarafindan dogrudan `POST https://dowaba.com/api/v1/app-ai-voice/tool` ucuna `Authorization: Bearer <business.tool_token>` ile gider (HMAC istemez).
5. `business.tools` disindaki cagrilar uygulamanizin kendi islemleridir (`tools`); bunlari DoWaba'ya gondermeyin, istemcide calistirin.

## 2. HMAC-SHA256 v1 Imzalama Kurali

Her `/api/v1/app-ai/*` istegi 4 baslik tasir:

- `X-Dowaba-App-Id`: `dwa_...`
- `X-Dowaba-Timestamp`: Unix saniye (en cok 300 sn eski, 30 sn ileri)
- `X-Dowaba-Nonce`: Her istekte yeni rastgele metin, 16-64 karakter `[A-Za-z0-9_-]`
- `X-Dowaba-Signature`: Kucuk harf 64 haneli hex HMAC-SHA256

Imza metni tam 7 satirdir (`\n` ile birlesir, sonda bos satir yoktur):

```text
v1
<METHOD buyuk harf>
<yol, basta / olmadan: api/v1/app-ai/...>
<RFC3986 sirali query string; yoksa bos satir>
<X-Dowaba-Timestamp>
<X-Dowaba-Nonce>
<ham istek govdesinin kucuk harf SHA-256 ozeti>
```

Kurallar:
- Imzaladiginiz ham govde ile gonderdiginiz govde **bayt bayt ayni** olmalidir.
- Yazma isteklerinde (`POST`, `PUT`, `PATCH`, `DELETE`) URL'ye query string eklemeyin (`400 query_string_forbidden`) ve `Content-Type: application/json` gonderin (`415`).
- Govdesiz istekte (`GET`, govdesiz `DELETE`) son satir bos metnin ozetidir: `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855`.
- Ayni nonce ikinci kez kabul edilmez. Yeniden denemede yeni zaman, yeni nonce ve yeni imza uretin.
- Hata durumunda (`401 unauthorized`) nedeni guvenlik geregi yanitta yazmaz.

Dogrulama vektoru (`dwsk_ornek_anahtar`):
- `POST api/v1/app-ai/users/sync`, query bos, timestamp `1700000000`, nonce `ornek_nonce_0001`, govde `{"external_user_id":"user_123"}`
- Beklenen imza: `f890b47869a7c366bac1411c2a74fe69f0dde6489cbe9b36a81bc1294109e2f1`
- Oteki vektorler (sorgulu `GET`, govdesiz ve govdeli `DELETE`): `app-ai/test-vector.json`

## 3. Sunucu Yasam Dongusu

| Sira | Uç | Ne Yapar |
|---|---|---|
| 1 | `POST /api/v1/app-ai/users/sync` | `{ external_user_id, email?, name? }` -> `dowaba_user_id` ve `keys` durumunu doner |
| 2 (istege bagli) | `GET/PUT /api/v1/app-ai/users/{id}/keys` | Kullanicinin BYO anahtarini (`gemini`, `openai`, `elevenlabs`) okur/kaydeder |
| 3 (istege bagli) | `GET /api/v1/app-ai/users/{id}/credit/summary` | Bakiye, dakika fiyatlari ve paketler |
| 4 (istege bagli) | `POST /api/v1/app-ai/users/{id}/credit/topup` | `{ reference, amount_try, source? }` ile bakiye yukler (`owner_wallet` / `direct_iap`) |
| 5 (kredili oturum) | `POST /api/v1/app-ai/users/{id}/credit/hold` | `{ hold_id, provider, max_seconds, min_seconds? }` -> `max_duration_seconds` |
| 6 | `POST /api/v1/app-ai/voice/session-token` | `{ external_user_id \| dowaba_user_id, provider, allow_platform?, hold_id?, system_prompt?, voice_id?, model?, max_duration_seconds?, transcription?, tools?, site_id?, site_user_id? }` |
| 7a (token alinmadan iptal) | `POST /api/v1/app-ai/users/{id}/credit/release` | `{ hold_id }` -> ayrilan krediyi iade eder |
| 7b (oturum biter) | `POST /api/v1/app-ai/users/{id}/credit/settle` | `{ hold_id, billable_seconds, provider?, model? }` |
| 7c (ElevenLabs) | `POST /api/v1/app-ai/voice/release-concurrency` | `{ release_token }` veya `{ hold_id }` |
| 8 (hesap kapaninca) | `DELETE /api/v1/app-ai/users/{id}` | `{ forfeit_credit? }` -> kisiyi ve verisini kalici olarak siler |

**Odeme kurallari:**
- BYOK oturumunda `hold_id` gonderilmez; DoWaba kredisi dusmez.
- `allow_platform: true` + `hold_id` ile son kullanicinin DoWaba kredisi kullanilir.
- `allow_platform: true` ve `hold_id` yok ise bedeli **uygulama sahibinin** cuzdani oder (yalniz izin aciksa; degilse `403 platform_key_not_allowed`).
- Dogrudan baglantili oturumda `credit/hold` icindeki `max_duration_seconds` suresinin tamami tahsil edilir. Ses gecidi (`transport: "gateway"`) acik oldugunda gercek kullanim dusulur, kalan iade edilir; telefon hala bagliyken `credit/settle` `{ settled: false, pending: true }` donebilir.

**Kisi silme kurallari** (`deleteUser` / `delete_user`):

Kullanici verisinin silinmesini isterse ya da uygulamanizdaki hesabini kapatirsa bu ucu cagirin. Islem geri alinamaz.

- Once `forfeit_credit` olmadan cagirin. `true` yalniz kullanici kalan kredisinin yanacagini kabul ettiyse gonderilir; yanan kredi kimseye geri donmez.
- Silinen kisi icin `users/sync` cagrisini durdurun (yeniden cagri yeni ve bos hesap acar) ve `dowaba_user_id` degerini kendi veritabaninizdan silin.
- `dowaba_user_id` degerini kendi veritabaninizdan okuyun; telefondan gelen numarayla silmeyin.
- Baglanti koparsa sonuc belli degildir; ayni istegi yeni nonce ile yeniden gonderin. Kisi silinmisse `404 not_found` doner.
- Uygulamayi silmek kisileri silmez. Once kisileri, sonra uygulamayi silin.

| Yanit | Ne Yapmali |
|---|---|
| `200` | Silindi. `forfeited_credit` yanan krediyi, `outstanding_debt` kapanmayan borcu, `financial_records_kept` kalan kredi kaydini gosterir |
| `404 not_found` | Kisi bu uygulamada yok ya da zaten silinmis; tekrar edilen istekte basari sayin. Karari HTTP koduyla degil `not_found` hata koduyla verin |
| `409 end_user_balance_exists` | Kullanilmamis kredi var (`balance`, `currency`). Kullanici kabul ederse `forfeit_credit: true` ile yeniden gonderin |
| `409 open_holds_exist` | Acik konusma ya da suren gorsel istegi var. `credit/settle` veya `credit/release` ile kapatin ya da `retry_after` saniye sonra yeniden deneyin |
| `409 account_not_managed_by_app` | Hesap artik bir DoWaba hesabi; uygulama silemez. DoWaba destegine yazin |

## 4. Gemini Live Oturum Kurallari (Cok Kritik)

1. **Kilitli token kurali:** Gemini token'i `system_prompt`, `transcription`, `tools` ve `site_id` ayarlariyla sunucuda kilitlenir. Telefonun `setup` mesajindaki yonerge, islem ve dokum ayarlari **yok sayilir**. Her seyi `voice/session-token` isteginde sunucudan gonderin.
2. **Yalniz Gemini:** `transcription`, `tools`, `site_id`, `site_user_id` alanlari yalniz `provider: "gemini"` ile calisir (baska saglayicida `422 not_supported_for_provider`).
3. **Uzunluk siniri:** `gemini` icin `system_prompt` + `tools` JSON (varsa isletme yonergesi dahil) toplami en cok `100000` harftir (`422 prompt_too_long`). Metin kirpilmaz.
4. **Uydurma engeli:** Isletme bagli degilse (`site_id` verilmediyse) `system_prompt` icine mutlaka su satiri ekleyin: *"Bilmedigin bir fiyat, sure, politika veya kural hakkinda tahmin yurutme; bilmedigini acikca soyle."*
5. **Ses bicimi:** Mikrofondan giden ses `16 kHz PCM16 mono` (`audio/pcm;rate=16000`, base64 `realtimeInput.mediaChunks`), gelen ses `24 kHz PCM16 mono`. WebSocket cerceveleri **ikili (binary UTF-8 JSON)** veya metin gelebilir; istemci ikisini de cozmelidir.
6. **Yerel islemler (`tools`):** En cok 20 islem, JSON toplami en cok `8000` harf, `name` `^[a-z][a-z0-9_]{1,63}$`, `parameters.type == "object"`, en cok 5 duzey.
7. **Isletme islemleri (`site_id`):** Yalniz uygulama sahibinin kendi etkin isletmesine baglanir (`403 site_not_allowed` / `403 site_ai_consent_required`). Yalniz yan etkisiz islemler aciktir. Kisiye ozel `{{user.id}}` islemi ve salt okunur MCP islemi yalniz sunucunun dogruladigi `site_user_id` verildiginde acilir (`external_user_id` kendiliginden kullanilmaz).

## 5. Telefondan Isletme Islemi Cagrisi

```http
POST https://dowaba.com/api/v1/app-ai-voice/tool
Authorization: Bearer <business.tool_token>
Content-Type: application/json

{ "id": "call-1", "name": "sss_ara", "args": { "anahtar_kelime": "uyelik" } }
```

- `response` alanini oldugu gibi `toolResponse.functionResponses[].response` icine koyun.
- `401`, `403`, `429` gibi HTTP hatalarinda model beklemede kalmasin diye `toolResponse` olarak `{ "ok": false }` donun.
- `tool_token` yalniz o konusma icin gecerlidir; uygulama `secret` anahtari yenilenirse aninda kapanir.
- Sinirlar: konusma basina 60 cagri, belirtec basina 30/dk, isletme basina 600/dk.

## 6. WebSocket Kapanis Kodlari (Ses Gecidi Uyumlu)

Istemciniz asagidaki kapanis kodlarini ayri ayri islemelidir:

| Kod | Anlam | Istemci Davranisi |
|---|---|---|
| `1000` | Normal kapanis | Oturumu kapat |
| `4402` | `credit_exhausted` | Kullaniciya kredisinin bittigini goster, otomatik yeniden baglanma |
| `4408` | `max_duration` | Sure sinirina ulasildi mesaji goster; devam icin yeni bilet al |
| `1008` / `1009` | `limit_exceeded` | Mesaj boyutu veya hiz siniri asildi; baglantiyi kapat |
| `1011` | `upstream_error` | Gecici saglayici hatasi; yeni bilet alip tekrar denenebilir |
| `1012` | `shutdown` | Servis yenileniyor; yeni bilet alip yeniden baglan |

## 7. Hazir SDK'lari Kullan

Sifirdan HMAC ve WebSocket kodu yazmak yerine bu repodaki paketleri kullan:
- PHP: `app-ai/server/php/`
- Node.js: `app-ai/server/node/`
- Python: `app-ai/server/python/`
- Flutter: `app-ai/flutter/dowaba_app_ai/`
