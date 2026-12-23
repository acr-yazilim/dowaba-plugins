<?php
// NOT: OC3 ve OC4 dil dosyaları birebir aynıdır; birini değiştirince ötekine kopyala (test/run.sh denetler).

// Başlık
$_['heading_title']            = 'DoWaba AI';

// Metin
$_['text_extension']           = 'Eklentiler';
$_['text_success']             = 'Ayarlar kaydedildi.';

// Bağlama kartı (mağaza sahibinin ilk gördüğü yer)
$_['text_connect_title']       = 'Mağazanı DoWaba\'ya bağla';
$_['text_connect_desc']        = 'DoWaba; WhatsApp, Instagram, Messenger, Telegram, e-posta ve site sohbetinde müşterilerine cevap veren yapay zeka asistanıdır. Bağlantı kurulunca bu mağazanın ürün, fiyat ve stok bilgisiyle cevap verir.';
$_['button_connect']           = 'DoWaba\'ya bağlan';
$_['text_connect_how']         = 'Tek tıklama özel bir anahtar üretir, modülü açar ve DoWaba\'yı yeni sekmede formu doldurulmuş olarak açar. Orada işletmeni seç ve "Bağla ve İçe Aktar" düğmesine bas.';
$_['text_no_account']          = 'DoWaba hesabın yok mu?';
$_['text_no_account_desc']     = 'Önce ücretsiz hesap aç ve işletmeni ekle. Sonra buraya dön ve düğmeye bas.';
$_['button_register']          = 'Ücretsiz hesap aç';
$_['link_pricing']             = 'Fiyatlar';
$_['text_connect_scope']       = 'DoWaba ürünleri, stokları, kategorileri, siparişleri ve müşteri kayıtlarını okuyabilir. Ayarlar bölümünde izin vermezsen sipariş oluşturamaz.';

// Bağlantı durumu
$_['text_state_on']            = 'Modül açık ve anahtar hazır.';
$_['text_state_off']           = 'Henüz bağlı değil.';
$_['text_last_request']        = 'DoWaba\'nın son isteği: %s';
$_['text_no_request']          = 'DoWaba henüz istek göndermedi. DoWaba\'daki adımı tamamlamadıysan düğmeye yeniden bas.';
$_['text_confirm_reconnect']   = 'Yeni bir anahtar üretilecek ve şimdiki anahtar hemen geçersiz olacak. DoWaba\'da "Bağla ve İçe Aktar" düğmesinden önce "Mevcut bağlantıyı değiştir" kutusunu işaretle. Devam edilsin mi?';
$_['text_connect_opened']      = 'DoWaba yeni sekmede açıldı. Orada işletmeni seç ve "Bağla ve İçe Aktar" düğmesine bas.';
$_['text_connect_blocked']     = 'Tarayıcı yeni sekmeyi engelledi. DoWaba\'yı bu bağlantıyla aç:';
$_['link_open_dowaba']         = 'DoWaba\'yı aç';

// Bağlantı denetimi
$_['button_test']              = 'Bağlantıyı denetle';
$_['text_check_ok']            = 'Mağazan hazır: DoWaba %s fonksiyonu kullanabilir.';
$_['error_check_disabled']     = 'Modül kapalı. "DoWaba\'ya bağlan" düğmesine bas ya da Ayarlar bölümünde Durum\'u Açık yap.';
$_['error_check_no_key']       = 'Henüz anahtar yok. "DoWaba\'ya bağlan" düğmesine bas.';
$_['error_check_unreachable']  = 'Mağaza kendi adresini açamadı: %s (%s). Mağaza adresini ve SSL sertifikasını denetle.';
$_['error_check_http']         = '%s adresi HTTP %s cevabı verdi. Bakım kipi, parola ya da güvenlik duvarı engelliyor olabilir.';
$_['error_check_content']      = '%s adresi bağlantı dosyasını döndürmedi. Bakım kipi açıksa kapat ve yeniden dene.';
$_['error_check_local']        = 'Bu mağaza yerel bir adreste çalışıyor (%s). DoWaba yalnız internete açık mağazaya bağlanabilir.';

// Ayarlar (kapalı gelir)
$_['text_settings']            = 'Ayarlar';
$_['entry_status']             = 'Durum';
$_['text_enabled']             = 'Açık';
$_['text_disabled']            = 'Kapalı';
$_['entry_scope_read']         = 'DoWaba ürün, stok, kategori, sipariş ve müşteri kayıtlarını okuyabilir';
$_['entry_scope_write']        = 'DoWaba sipariş oluşturabilir';
$_['help_scope_write']         = 'Kapalı gelir. Açıkken asistan önce sipariş özetini müşteriye gösterir, siparişi yalnız müşteri onaylayınca oluşturur. Siparişler kapıda ödemeli misafir siparişi olarak, "Beklemede" durumuyla gelir.';
$_['entry_ip_whitelist']       = 'İzinli IP adresleri';
$_['help_ip_whitelist']        = 'Gerekmiyorsa boş bırak. Kullanacaksan DoWaba şu adreslerden bağlanır: %s';
$_['warning_ip_whitelist']     = 'İzinli IP listesinde DoWaba\'nın güncel adresi yok; DoWaba\'nın istekleri reddediliyor. Listeyi boşalt ya da Ayarlar bölümünde yazan adresleri ekle.';
$_['entry_audit_retention']    = 'İstek kaydını sakla (gün)';
$_['button_save']              = 'Kaydet';
$_['button_cancel']            = 'İptal';

// Elle bağlama (kapalı gelir)
$_['text_manual']              = 'Elle bağla';
$_['text_manual_desc']         = 'Bunu yalnız yukarıdaki düğme çalışmazsa kullan. DoWaba\'da "Mağazanı bağla" sayfasını aç ve bu iki değeri yapıştır.';
$_['entry_manifest_url']       = 'Manifest URL';
$_['entry_api_key_prefix']     = 'API anahtarı';
$_['text_key_none']            = 'Henüz anahtar yok';
$_['text_key_hidden']          = '... (anahtarın tamamı saklanmaz)';
$_['button_regenerate']        = 'Yeni anahtar üret';
$_['text_confirm_regenerate']  = 'Şimdiki anahtar hemen geçersiz olacak. Devam edilsin mi?';
$_['help_api_key']             = 'Bu anahtarı şimdi kopyala. Yalnız bir kez gösterilir.';
$_['button_copy']              = 'Kopyala';
$_['text_copied']              = 'Kopyalandı';

// İstek kaydı (kapalı gelir)
$_['text_audit_log_title']     = 'İstek kaydı';
$_['text_audit_log_desc']      = 'DoWaba\'nın son istekleri.';
$_['text_all_functions']       = 'Bütün fonksiyonlar';
$_['text_all_statuses']        = 'Bütün sonuçlar';
$_['column_when']              = 'Zaman';
$_['column_function']          = 'Fonksiyon';
$_['column_ip']                = 'IP adresi';
$_['column_status']            = 'Sonuç';
$_['column_duration']          = 'ms';
$_['column_error']             = 'Hata';
$_['text_no_audit_rows']       = 'Henüz istek yok.';
$_['button_refresh']           = 'Yenile';

// Hatalar
$_['error_permission']         = 'DoWaba AI modülünü değiştirme iznin yok.';
$_['error_invalid_ip']         = 'Geçersiz IP adresi: %s';
$_['error_request']            = 'İstek başarısız oldu. Sayfayı yenile ve yeniden dene.';
