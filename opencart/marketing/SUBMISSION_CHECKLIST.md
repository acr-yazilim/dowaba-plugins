# OpenCart Marketplace: yayın öncesi denetim listesi

Eklenti 24.05.2026'dan beri yayında (`extension_id=48534`). Bu liste her yeni sürümde kullanılır. Satıcı panelindeki adımlar
dowaba deposu `magaza-basvuru/opencart.md` içindedir.

## Kod

- [ ] Sürüm `src/oc4/install.json` içinde artırıldı ve `CHANGELOG.md` yazıldı.
- [ ] `bash test/run.sh` yeşil (sözdizimi, OC3/OC4 eşliği, dil anahtarları, mağaza metni).
- [ ] `bash test/e2e.sh` yeşil (dört sürüm sırayla; API, yönetim ve gerçek tarayıcı). OpenCart'ın güncel kararlı sürümü listede: <https://github.com/opencart/opencart/releases>
- [ ] `bash build.sh` iki zip'i üretti. Marketplace'e giden dosya `dist/dowaba_ai.ocmod.zip`.

## Metin ve görsel

- [ ] Metin yalnız bugün çalışan özellikleri anlatıyor. TikTok mesajlaşması, ödeme bağlantısı, uydurma yorum ve sayı yok.
- [ ] Metinde emoji ve Markdown yok (`test/run.sh` denetler). Sayfa ilk emojide kesilir.
- [ ] "Tested with" satırı ile işaretlenen sürüm kutuları aynı.
- [ ] Ekran görüntüleri yeni ekrandan: `marketing/SCREENSHOTS.md`.
- [ ] DoWaba'nın adresi değiştiyse: `DOWABA_IPS` (iki denetleyici dosyası) ve `README.md`.

## Yayından sonra

- [ ] Sayfa gizli pencerede açıldı; açıklama sonuna kadar görünüyor.
- [ ] Arama, sürüm süzgeciyle (ör. 4.1.0.4) denendi; DoWaba listede.
- [ ] Yorumlar okundu ve yanıtlandı (haftada bir).
