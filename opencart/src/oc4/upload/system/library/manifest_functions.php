<?php
namespace Opencart\System\Library\Extension\DowabaAi;

/**
 * DoWaba'nın mağazada çağırabileceği 10 fonksiyonun tanımı.
 *
 * Yapay zeka hangi fonksiyonu ne zaman çağıracağını ad ve açıklamadan anlar. Metin mağazanın dilindedir:
 * mağaza Türkçe ise Türkçe, değilse İngilizce.
 *
 * NOT: OC3 ve OC4 kopyaları sınıf adı dışında birebir aynıdır (test/run.sh denetler).
 */
final class ManifestFunctions {

    const PLUGIN_VERSION = '0.3.0';

    public static function manifest(string $base, $config, string $platform = 'opencart'): array {
        $storeName = html_entity_decode((string)($config->get('config_name') ?: 'OpenCart'), ENT_QUOTES, 'UTF-8');

        return [
            'schema_version' => '1.0',
            'name'           => ($platform === 'opencart3' ? 'OpenCart 3 — ' : 'OpenCart — ') . $storeName,
            'plugin_version' => self::PLUGIN_VERSION,
            'platform'       => $platform,
            'connection'     => [
                'type'          => 'http_api',
                // DoWaba adresteki sorgu bölümünü kendi şablonuyla değiştirir; route bu yüzden query_template içindedir.
                'base_url'      => $base . '/index.php',
                'auth_type'     => 'bearer',
                'allowed_hosts' => array_values(array_filter([parse_url($base, PHP_URL_HOST)])),
            ],
            'functions'      => self::all(strpos((string)$config->get('config_language'), 'tr') === 0),
        ];
    }

    public static function all(bool $turkish) {
        $t = function (string $english, string $tr) use ($turkish) {
            return $turkish ? $tr : $english;
        };
        $integer = ['type' => 'integer'];
        $string = ['type' => 'string'];

        return [
            self::define('opc_product_search', 'read', 'GET', 'products', 5000,
                $t('Search products', 'Ürün ara'),
                $t('Search the store for products by name, keyword or product code. Use it when the customer asks which products you have or what something costs. Prices are the prices shown in the store.',
                   'Mağazada ad, anahtar kelime ya da ürün koduyla ürün arar. Müşteri hangi ürünlerin olduğunu ya da bir şeyin fiyatını sorunca kullan. Fiyatlar mağazada görünen fiyatlardır.'),
                ['query' => $string, 'limit' => ['type' => 'integer', 'default' => 10, 'maximum' => 50]], ['query'],
                ['q' => '{{arg.query}}', 'limit' => '{{arg.limit}}'],
                ['data_path' => 'data', 'fields' => ['product_id', 'name', 'price', 'original_price', 'currency', 'stock', 'sku', 'url', 'thumb']]
            ),
            self::define('opc_product_detail', 'read', 'GET', 'product', 5000,
                $t('Product details', 'Ürün detayı'),
                $t('Full details of one product: price, stock, description, attributes and images. Take product_id from the search result.',
                   'Bir ürünün tam bilgisi: fiyat, stok, açıklama, özellikler ve görseller. product_id değerini arama sonucundan al.'),
                ['product_id' => $integer], ['product_id'],
                ['id' => '{{arg.product_id}}']
            ),
            self::define('opc_product_compare', 'read', 'GET', 'compare', 8000,
                $t('Compare products', 'Ürün karşılaştır'),
                $t('Compare 2 or 3 products side by side: price, stock, shared and different attributes.',
                   '2 ya da 3 ürünü yan yana karşılaştırır: fiyat, stok, ortak ve farklı özellikler.'),
                ['product_ids' => ['type' => 'array', 'items' => $integer, 'minItems' => 2, 'maxItems' => 3]], ['product_ids'],
                ['ids' => '{{arg.product_ids}}']
            ),
            self::define('opc_stock_check', 'read', 'GET', 'stock', 3000,
                $t('Check stock', 'Stok kontrolü'),
                $t('How many units of one product are in stock. Give product_id or sku.',
                   'Bir üründen stokta kaç adet var. product_id ya da sku ver.'),
                ['product_id' => $integer, 'sku' => $string], [],
                ['product_id' => '{{arg.product_id}}', 'sku' => '{{arg.sku}}']
            ),
            self::define('opc_category_list', 'read', 'GET', 'categories', 5000,
                $t('List categories', 'Kategori listele'),
                $t('Categories of the store. parent_id 0 returns the main categories; give a category id to get its subcategories.',
                   'Mağazanın kategorileri. parent_id 0 ana kategorileri döner; alt kategoriler için kategori numarasını ver.'),
                ['parent_id' => ['type' => 'integer', 'default' => 0]], [],
                ['parent_id' => '{{arg.parent_id}}']
            ),
            // Kişisel veri taşıyan alanlar adrese değil gövdeye yazılır: adresler sunucu günlüklerinde saklanır.
            self::define('opc_order_status', 'read', 'POST', 'order', 5000,
                $t('Order status', 'Sipariş durumu'),
                $t('Status of an order. Needs the order number and the e-mail address used for that order. Ask the customer for both.',
                   'Siparişin durumu. Sipariş numarası ve o siparişte kullanılan e-posta adresi gerekir. İkisini de müşteriden iste.'),
                ['order_id' => $integer, 'email' => $string], ['order_id', 'email'], [], [],
                ['id' => '{{arg.order_id}}', 'email' => '{{arg.email}}']
            ),
            self::define('opc_customer_lookup', 'read', 'POST', 'customer_lookup', 5000,
                $t('Recognize the customer', 'Müşteriyi tanı'),
                $t('Name and last 5 orders of the person who is writing now. Works only on WhatsApp, with the proven number of the sender. Do not ask for a phone number or e-mail for it. On other channels use opc_order_status.',
                   'Şu anda yazan kişinin adı ve son 5 siparişi. Yalnız WhatsApp\'ta, gönderenin kanıtlanmış numarasıyla çalışır. Bunun için telefon ya da e-posta isteme. Öbür kanallarda opc_order_status kullan.'),
                // Boş parametre listesi Gemini'de reddedilir; reason yalnız bunun içindir, mağazaya gönderilmez.
                ['reason' => $string], [], [], [],
                // Kimliği DoWaba imzalı mesajdan doldurur; {{arg.*}} değildir, yani yapay zeka değiştiremez.
                ['identity_channel' => '{{user.channel}}', 'identity_phone' => '{{user.phone}}']
            ),
            self::define('opc_cart_recover', 'read', 'POST', 'cart_recover', 5000,
                $t('Link to the saved cart', 'Kayıtlı sepet bağlantısı'),
                $t('Sign-in page of the store. A registered customer who signs in sees the cart saved earlier. The link does not sign the customer in.',
                   'Mağazanın giriş sayfası. Kayıtlı müşteri giriş yapınca önceden sakladığı sepeti görür. Bağlantı müşteriyi kendiliğinden içeri almaz.'),
                ['email' => $string, 'customer_id' => $integer], [], [], [],
                ['email' => '{{arg.email}}', 'customer_id' => '{{arg.customer_id}}']
            ),
            self::define('opc_order_preview', 'write', 'POST', 'order_preview', 8000,
                $t('Order summary (before confirmation)', 'Sipariş özeti (onaydan önce)'),
                $t('CRITICAL: always call this BEFORE creating an order. Returns items, shipping, tax, total and a preview_id. Nothing is saved in the store. Show the summary and ask the customer to confirm.',
                   'KRİTİK: sipariş oluşturmadan ÖNCE her zaman bunu çağır. Ürünleri, kargoyu, vergiyi, toplamı ve preview_id değerini döner. Mağazaya bir şey yazılmaz. Özeti göster ve müşteriden onay iste.'),
                // Gemini şeması: array için items, object için properties zorunludur; yoksa bütün fonksiyon listesi reddedilir.
                [
                    'items' => ['type' => 'array', 'items' => [
                        'type'       => 'object',
                        'properties' => ['product_id' => $integer, 'quantity' => ['type' => 'integer', 'default' => 1]],
                        'required'   => ['product_id'],
                    ]],
                    'customer' => ['type' => 'object', 'properties' => [
                        'phone' => $string, 'email' => $string, 'name' => $string, 'address' => $string, 'city' => $string,
                    ]],
                ], ['items', 'customer'], [], [],
                ['items' => '{{arg.items}}', 'customer' => '{{arg.customer}}']
            ),
            self::define('opc_order_confirm', 'write', 'POST', 'order_confirm', 10000,
                $t('Create the order (after confirmation)', 'Siparişi oluştur (onaydan sonra)'),
                $t('CRITICAL: call this ONLY after the customer saw the summary and clearly said yes. Creates a cash on delivery order. preview_id expires after 5 minutes. If there is no answer, call it again with the same preview_id: a second order is never created. If the price or stock changed, no order is created: show the new total and ask again.',
                   'KRİTİK: YALNIZ müşteri özeti görüp açıkça evet dedikten sonra çağır. Kapıda ödemeli sipariş oluşturur. preview_id 5 dakika sonra geçersiz olur. Yanıt gelmezse aynı preview_id ile yeniden çağır: ikinci sipariş oluşmaz. Fiyat ya da stok değiştiyse sipariş açılmaz: yeni toplamı göster ve yeniden onay iste.'),
                ['preview_id' => $string, 'confirmed' => ['type' => 'boolean', 'default' => true]], ['preview_id'], [], [],
                ['preview_id' => '{{arg.preview_id}}', 'confirmed' => '{{arg.confirmed}}']
            ),
        ];
    }

    private static function define(string $slug, string $scope, string $method, string $action, int $timeoutMs, string $name, string $description, array $properties, array $required, array $query, array $response = [], array $body = []) {
        $parameters = ['type' => 'object', 'properties' => $properties];
        if ($required) $parameters['required'] = $required;

        $http = [
            'method'         => $method,
            'url_template'   => '{{connection.base_url}}',
            'query_template' => ['route' => 'extension/dowaba_ai/api', 'action' => $action] + $query,
            // DoWaba anahtarı Authorization başlığında kendisi gönderir. Bazı sunucular o başlığı PHP'ye geçirmez;
            // bu başlık her sunucuda gelir. Anahtar adrese yazılmaz: adresler sunucu günlüklerinde saklanır.
            'headers'        => ['X-Dowaba-Key' => '{{connection.credentials.token}}'],
            'timeout_ms'     => $timeoutMs,
        ];
        if ($response) $http['response'] = $response;
        if ($body) $http['body_template'] = $body;

        return [
            'slug'          => $slug,
            'name'          => $name,
            'description'   => $description,
            'auto_activate' => true,
            'scope'         => $scope,
            'parameters'    => $parameters,
            'http_config'   => $http,
        ];
    }
}
