<?php
// Eksik kalmış kurulum (ör. yarıda kesilen yükleme) boş bir 500 yerine ne yapılacağını söyleyen bir yanıt verir.
$__dowabaMissing = [];
foreach (['auth.php', 'scope_guard.php', 'audit_logger.php', 'order_preview.php', 'phone.php'] as $__dowabaFile) {
    if (is_file(DIR_SYSTEM . 'library/dowaba_ai/' . $__dowabaFile)) {
        require_once DIR_SYSTEM . 'library/dowaba_ai/' . $__dowabaFile;
    } else {
        $__dowabaMissing[] = $__dowabaFile;
    }
}
if ($__dowabaMissing) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode([
        'error'         => 'plugin_install_incomplete',
        'message'       => 'Some files of the DoWaba AI extension are missing. Uninstall the extension and install it again.',
        'missing_files' => $__dowabaMissing,
    ]);
    exit;
}
unset($__dowabaMissing, $__dowabaFile);

/**
 * DoWaba'nın mağazada çağırdığı fonksiyonlar (manifest_functions.php'deki 10 tanım).
 *
 * Her fonksiyon önce guard() çağırır: anahtar ve adres (DowabaAuth), sonra okuma ya da yazma izni (DowabaScopeGuard).
 * Her yanıt respond() ile çıkar; istek kaydını da o yazar.
 */
class ControllerExtensionDowabaAiApi extends Controller {

    /** İstekteki `action` => bu sınıftaki metot. Listede olmayan hiçbir şey çağrılamaz. */
    const ACTIONS = [
        'products'        => 'products',
        'product'         => 'product',
        'compare'         => 'compare',
        'stock'           => 'stock',
        'categories'      => 'categories',
        'order'           => 'order',
        'customer_lookup' => 'customerLookup',
        'cart_recover'    => 'cartRecover',
        'order_preview'   => 'orderPreview',
        'order_confirm'   => 'orderConfirm',
    ];

    /** Son haneleri aynı bundan çok kayıt varsa arama bırakılır, kimse seçilmez. */
    private const MAX_CANDIDATES = 200;

    private $startTime;
    private $currentSlug = '';
    private $clientIp = '';
    private $writeLog = false;  // guard() karar verir: kapalı eklenti kayda yazmaz

    public function __construct($registry) {
        parent::__construct($registry);
        $this->startTime = microtime(true);
    }

    /**
     * Dışarıdan çağrılabilen tek metot. Hangi fonksiyonun istendiği adresteki `action` alanından okunur:
     *   ?route=extension/dowaba_ai/api&action=products&q=iphone&limit=3
     */
    public function index() {
        // OpenCart PHP uyarısını yanıtın içine basabilir (dosya yolu ve SQL metni görünür), 4.0 sürümü isteği yarıda bitirir.
        // Bu istekte uyarı yalnız mağazanın günlüğüne yazılır.
        set_error_handler(function ($code, $message, $file, $line) {
            if ((error_reporting() & $code) && $this->config->get('config_error_log')) {
                $this->log->write('DoWaba AI: ' . $message . ' in ' . $file . ' on line ' . $line);
            }
            return true;
        });

        try {
            $action = $this->text($this->request->get, 'action');

            if (isset(self::ACTIONS[$action])) {
                $this->{self::ACTIONS[$action]}();
                return;
            }

            $this->currentSlug = 'unknown';
            if ($this->guard('read')) {
                $this->respond(400, ['error' => 'Invalid or missing action parameter', 'valid_actions' => array_keys(self::ACTIONS)]);
            }
        } catch (\Throwable $e) {
            // Ayrıntı yalnız mağazanın hata günlüğüne yazılır: ileti SQL metni ya da dosya yolu taşıyabilir.
            $this->log->write('DoWaba AI: ' . $this->currentSlug . ' failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
            $this->respond(500, ['error' => 'internal_error', 'note' => 'The store could not answer. Apologize and say that the store will help. Do not guess the answer.']);
        } finally {
            restore_error_handler();
        }
    }

    // ============================================================ READ functions

    private function products() {
        $this->currentSlug = 'opc_product_search';
        if (!$this->guard('read')) return;

        $query = $this->text($this->request->get, 'q');
        $limit = max(1, min(50, (int) ($this->text($this->request->get, 'limit') ?: 10)));

        if ($query === '') {
            $this->respond(400, ['error' => 'q parameter required']);
            return;
        }

        $this->load->model('catalog/product');

        // Arama sözünü OpenCart 3 filter_name, OpenCart 4 filter_search adıyla okur. OpenCart tanımadığı
        // adı sessizce atlar ve ilk N ürünü döner; bu yüzden ikisi birlikte gönderilir.
        $filterData = [
            'filter_name'  => $query,
            'filter_search' => $query,
            'sort'         => 'p.sort_order',
            'order'        => 'ASC',
            'start'        => 0,
            'limit'        => $limit,
        ];
        $products = $this->model_catalog_product->getProducts($filterData);

        $data = [];
        foreach ($products as $p) {
            $data[] = $this->shapeProduct($p);
        }

        $this->respond(200, ['data' => $data, 'count' => count($data), 'query' => $query]);
    }

    private function product() {
        $this->currentSlug = 'opc_product_detail';
        if (!$this->guard('read')) return;

        $productId = (int) $this->text($this->request->get, 'id');
        if ($productId <= 0) {
            $this->respond(400, ['error' => 'id parameter required']);
            return;
        }

        $this->load->model('catalog/product');
        $p = $this->model_catalog_product->getProduct($productId);

        if (!$p) {
            $this->respond(404, ['error' => 'product not found', 'product_id' => $productId]);
            return;
        }

        $attributes = $this->model_catalog_product->getProductAttributes($productId);

        // Galeri (ek ürün görselleri) — oc_product_image tablosu
        $gallery = [];
        $baseUrl = rtrim((string)($this->config->get('config_url') ?: ''), '/');
        // KRİTİK: model bir Proxy (__get bilinmeyen key'de Exception) — method_exists($proxy, ...)
        // DAİMA false döner → eski guard galeriyi SESSİZCE boş bırakıyordu (gallery_count hep 0).
        // Çözüm: doğrudan çağır (OC3 adı getProductImages, OC4 getImages); hepsi try/catch içinde.
        $rawImages = [];
        try {
            $rawImages = $this->model_catalog_product->getProductImages($productId);  // OC3
        } catch (\Throwable $e) {
            try {
                $rawImages = $this->model_catalog_product->getImages($productId);     // OC4 fallback
            } catch (\Throwable $e2) {
                $rawImages = [];
            }
        }
        if (is_array($rawImages) && $rawImages) {
            try {
                $this->load->model('tool/image');
                foreach ($rawImages as $img) {
                    $path = $img['image'] ?? null;
                    if (!$path) continue;
                    try {
                        $gallery[] = [
                            'thumb' => $this->model_tool_image->resize($path, 200, 200),
                            'image' => $this->model_tool_image->resize($path, 600, 600),
                        ];
                    } catch (\Throwable $e) {
                        $gallery[] = [
                            'thumb' => $baseUrl . '/image/' . ltrim($path, '/'),
                            'image' => $baseUrl . '/image/' . ltrim($path, '/'),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Galeri yüklenemese de detail response devam etsin
            }
        }

        $this->respond(200, [
            'data' => array_merge(
                $this->shapeProduct($p),
                [
                    // HTML entity decode + tag strip — AI'a düz metin gitsin
                    // ("&lt;p&gt;blah&lt;/p&gt;" → "blah", entity'siz)
                    'description' => trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) ($p['description'] ?? ''), ENT_QUOTES, 'UTF-8')))),
                    'weight'      => $p['weight']    ?? null,
                    'attributes'  => $this->shapeAttributes($attributes),
                    'gallery'     => $gallery,  // ek görseller (her biri thumb+image full URL)
                    'gallery_count' => count($gallery),
                ]
            ),
        ]);
    }

    private function compare() {
        $this->currentSlug = 'opc_product_compare';
        if (!$this->guard('read')) return;

        $idsRaw = $this->request->get['ids'] ?? '';
        $ids = is_array($idsRaw) ? $idsRaw : explode(',', (string) $idsRaw);
        $ids = array_map('intval', array_filter($ids, 'is_scalar'));
        // 2026-05-29: arrow function (PHP 7.4+) yerine closure — PHP 7.0+ uyumlu
        $ids = array_filter($ids, function($id) { return $id > 0; });
        $ids = array_values(array_unique($ids));

        if (count($ids) < 2 || count($ids) > 3) {
            $this->respond(400, ['error' => 'ids must contain 2 or 3 unique product IDs', 'received' => $ids]);
            return;
        }

        $this->load->model('catalog/product');

        $products = [];
        $allAttributes = [];

        foreach ($ids as $pid) {
            $p = $this->model_catalog_product->getProduct($pid);
            if (!$p) continue;
            $shapedAttrs = $this->shapeAttributes($this->model_catalog_product->getProductAttributes($pid));

            $products[] = array_merge(
                $this->shapeProduct($p),
                ['attributes' => $shapedAttrs]
            );

            foreach ($shapedAttrs as $name => $val) {
                // 2026-05-29: ??= (PHP 7.4+) yerine geleneksel ?? — PHP 7.0+ uyumlu
                $allAttributes[$name] = $allAttributes[$name] ?? [];
                $allAttributes[$name][$pid] = $val;
            }
        }

        if (count($products) < 2) {
            $this->respond(404, ['error' => 'not enough valid products found', 'received_ids' => $ids]);
            return;
        }

        // Common attributes (all products have same value) vs unique differences
        $common = [];
        $differences = [];
        foreach ($allAttributes as $name => $values) {
            if (count($values) === count($products) && count(array_unique($values)) === 1) {
                $common[$name] = reset($values);
            } else {
                $differences[$name] = $values;
            }
        }

        $this->respond(200, [
            'data' => [
                'products'           => $products,
                'common_attributes'  => $common,
                'unique_differences' => $differences,
                'price_range' => [
                    'min' => min(array_column($products, 'price')),
                    'max' => max(array_column($products, 'price')),
                ],
            ],
        ]);
    }

    private function stock() {
        $this->currentSlug = 'opc_stock_check';
        if (!$this->guard('read')) return;

        $productId = (int) $this->text($this->request->get, 'product_id');
        $sku = $this->text($this->request->get, 'sku');

        if ($productId <= 0 && $sku === '') {
            $this->respond(400, ['error' => 'product_id or sku required']);
            return;
        }

        $this->load->model('catalog/product');
        $product = null;

        if ($productId > 0) {
            $product = $this->model_catalog_product->getProduct($productId);
        } else {
            $productId = $this->findProductIdByCode($sku);
            $product = $productId ? $this->model_catalog_product->getProduct($productId) : null;
        }

        if (!$product) {
            $this->respond(404, ['error' => 'product not found']);
            return;
        }

        $stock = (int) ($product['quantity'] ?? 0);
        $this->respond(200, [
            'data' => [
                'product_id' => (int) $product['product_id'],
                'name'       => html_entity_decode((string) ($product['name'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'sku'        => $this->productSku($product),
                'stock'      => $stock,
                'in_stock'   => $stock > 0,
                'eta_days'   => $stock > 0 ? 0 : null,
            ],
        ]);
    }

    private function categories() {
        $this->currentSlug = 'opc_category_list';
        if (!$this->guard('read')) return;

        $parentId = max(0, (int) $this->text($this->request->get, 'parent_id'));

        $this->load->model('catalog/category');
        $rows = $this->model_catalog_category->getCategories($parentId);

        $data = [];
        foreach ($rows as $c) {
            $data[] = [
                'category_id' => (int) $c['category_id'],
                'name'        => $c['name'] ?? '',
                'parent_id'   => (int) ($c['parent_id'] ?? 0),
            ];
        }

        $this->respond(200, ['data' => $data, 'count' => count($data), 'parent_id' => $parentId]);
    }

    private function order() {
        $this->currentSlug = 'opc_order_status';
        if (!$this->guard('read')) return;

        $orderId = (int) $this->input('id');
        // OpenCart siparişteki adresi &amp; gibi kodlarla saklar; iki taraf da çözülüp karşılaştırılır.
        $email = $this->plainEmail($this->input('email'));

        if ($orderId <= 0 || $email === '') {
            $this->respond(400, ['error' => 'id and email required']);
            return;
        }

        $order = null;
        if ($this->isRealEmail($email)) {
            $this->load->model('checkout/order');
            $order = $this->model_checkout_order->getOrder($orderId);
        }

        if (!$order || $this->plainEmail((string) ($order['email'] ?? '')) !== $email) {
            // Generic 404 — IDOR koruması: doğru order_id + yanlış email değil "yok" der
            $this->respond(404, ['error' => 'order not found']);
            return;
        }

        $statusName = $order['order_status'] ?? '';
        $this->respond(200, [
            'data' => [
                'order_id'       => (int) $order['order_id'],
                'status'         => $statusName,
                // Veritabanındaki tutar mağazanın ana para birimindedir; müşteri kendi para birimindeki tutarı görür.
                'total'          => round((float) ($order['total'] ?? 0) * ((float) ($order['currency_value'] ?? 1) ?: 1), 2),
                'currency'       => $order['currency_code'] ?? '',
                'created_at'     => $order['date_added']    ?? null,
                'modified_at'    => $order['date_modified'] ?? null,
                'shipping_city'  => $order['shipping_city'] ?? '',
                'shipping_country' => $order['shipping_country'] ?? '',
            ],
        ]);
    }

    /**
     * Şu anda yazan kişinin adı ve son 5 siparişi.
     *
     * Kimlik yalnız kanıtlanmış WhatsApp numarasıdır (verifiedPhone). Sohbette YAZILAN telefon ya da e-posta kimlik
     * değildir: başkasının numarasını yazan biri o kişinin bilgisini almamalıdır. Telefon ve e-posta yanıtta da dönmez.
     */
    private function customerLookup() {
        $this->currentSlug = 'opc_customer_lookup';
        if (!$this->guard('read')) return;

        $phone = $this->verifiedPhone();
        if ($phone === '') {
            $this->respond(403, [
                'error' => 'identity_not_verified',
                'note'  => 'Customer data is available only on WhatsApp, where the phone number is proven. A typed phone number or e-mail is not proof. For an order, ask for the order number and the e-mail of the order and use opc_order_status.',
            ]);
            return;
        }

        $customers = $this->customersWithPhone($phone);
        if (!$customers) {
            $this->respond(404, ['error' => 'customer not found', 'note' => 'No customer has this WhatsApp number. Continue as with a new customer.']);
            return;
        }
        if (count($customers) > 1) {
            // Aynı numara birden çok kayıtta: hangisinin yazdığı bilinmez, kimse seçilmez.
            $this->respond(409, ['error' => 'several customers have this number', 'note' => 'Do not guess. For an order, ask for the order number and the e-mail of the order and use opc_order_status.']);
            return;
        }

        $customer = $customers[0];
        $orders = $this->db->query("SELECT order_id, total, currency_code, currency_value, date_added FROM `" . DB_PREFIX . "order` WHERE customer_id = " . (int) $customer['customer_id'] . " ORDER BY order_id DESC LIMIT 5")->rows;

        $this->respond(200, [
            'data' => [
                'customer_id'   => (int) $customer['customer_id'],
                'name'          => trim($customer['firstname'] . ' ' . $customer['lastname']),
                'created_at'    => $customer['date_added'],
                'recent_orders' => array_map(function ($order) {
                    return [
                        'order_id' => (int) $order['order_id'],
                        'total'    => round((float) $order['total'] * ((float) $order['currency_value'] ?: 1), 2),
                        'currency' => $order['currency_code'] ?? '',
                        'date'     => $order['date_added'] ?? null,
                    ];
                }, $orders),
            ],
        ]);
    }

    private function cartRecover() {
        $this->currentSlug = 'opc_cart_recover';
        if (!$this->guard('read')) return;

        if ($this->input('email') === '' && (int) $this->input('customer_id') <= 0) {
            $this->respond(400, ['error' => 'email or customer_id required']);
            return;
        }

        // OpenCart kayıtlı müşterinin sepetini saklar ve giriş yapınca geri getirir. Bağlantı müşteriyi içeri ALMAZ:
        // e-postayı ve parolayı müşteri kendisi yazar.
        $this->respond(200, [
            'data' => [
                'recover_link' => rtrim((string) $this->config->get('config_url'), '/') . '/index.php?route=account/login',
                'note'         => 'This is the sign-in page of the store. After signing in, a registered customer sees the saved cart. The link does not sign the customer in.',
            ],
        ]);
    }

    // ============================================================ WRITE functions

    /**
     * Sipariş özeti. Mağazaya sipariş yazmaz; müşterinin onayı için hesaplanır ve 5 dakika saklanır.
     */
    private function orderPreview() {
        $this->currentSlug = 'opc_order_preview';
        if (!$this->guard('write')) return;

        $body = $this->readJsonBody();
        $items = is_array($body['items'] ?? null) ? $body['items'] : [];
        $given = is_array($body['customer'] ?? null) ? $body['customer'] : [];

        if (!$items) {
            $this->respond(400, ['error' => 'items array is required and cannot be empty']);
            return;
        }
        if (count($items) > 50) {
            $this->respond(400, ['error' => 'too many items (max 50)']);
            return;
        }

        $customer = [];
        foreach (['phone', 'email', 'name', 'address', 'city'] as $field) {
            $customer[$field] = $this->text($given, $field);
        }
        $customer['email'] = strtolower($customer['email']);
        if ($customer['phone'] === '' && $customer['email'] === '') {
            $this->respond(400, ['error' => 'customer.phone or customer.email is required']);
            return;
        }
        if ($customer['email'] !== '' && !$this->isRealEmail($customer['email'])) {
            $this->respond(400, ['error' => 'customer.email is not a valid e-mail address', 'note' => 'Ask the customer for the correct e-mail. If the customer has none, send only the phone number and leave customer.email out.']);
            return;
        }

        $quote = $this->quote($items);
        if (isset($quote['problem'])) {
            $this->respond($quote['problem']['status'], $quote['problem']['body']);
            return;
        }

        $this->respond(200, [
            'preview_id' => $this->storePreview($quote, $customer),
            'expires_at' => date('c', time() + DowabaOrderPreview::TTL_SECONDS),
            'expires_in_seconds' => DowabaOrderPreview::TTL_SECONDS,
            'summary'    => ['items' => $quote['summary']['items'], 'customer' => $customer] + $quote['summary'],
            'note'       => 'Show this summary to the customer and ask for confirmation. Call opc_order_confirm with this preview_id and confirmed:true only after the customer clearly says yes.'
                . ($quote['shipping_known'] ? '' : ' The shipping cost is not included: tell the customer that the store will confirm it.'),
        ]);
    }

    /**
     * Müşteri onayladı: siparişi oluşturur.
     *
     * Fiyat, stok ve toplam yeniden hesaplanır; müşterinin gördüğü tutar değiştiyse sipariş açılmaz, yeni özet verilir.
     * Aynı onay ikinci kez gelirse (ör. DoWaba ilk yanıtı alamadıysa) ikinci sipariş açılmaz, ilk siparişin bilgisi döner.
     */
    private function orderConfirm() {
        $this->currentSlug = 'opc_order_confirm';
        if (!$this->guard('write')) return;

        $body = $this->readJsonBody();
        $previewId = $this->text($body, 'preview_id');

        if (!DowabaOrderPreview::isValidId($previewId)) {
            $this->respond(400, ['error' => 'invalid preview_id format']);
            return;
        }
        if (!filter_var($this->text($body, 'confirmed'), FILTER_VALIDATE_BOOLEAN)) {
            $this->respond(400, ['error' => 'confirmed must be true: call opc_order_confirm only after the customer clearly confirmed the summary']);
            return;
        }

        $preview = DowabaOrderPreview::claim($this->registry, $previewId);
        if ($preview === null) {
            $this->repeatedConfirm($previewId);
            return;
        }

        // DoWaba beklemeyi bıraksa da sipariş yarım kalmaz: mağazanın e-posta sunucusu yavaş olabilir.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) set_time_limit(120);

        $inTransaction = false;
        try {
            $quote = $this->quote($preview['items']);
            if (isset($quote['problem'])) {
                DowabaOrderPreview::discard($this->registry, $previewId);
                $this->respond($quote['problem']['status'], ['error' => $quote['problem']['body']['error'], 'order_created' => false] + $quote['problem']['body']);
                return;
            }
            if ($this->priceKey($quote) !== $preview['price_key']) {
                DowabaOrderPreview::discard($this->registry, $previewId);
                $this->respond(409, [
                    'error'      => 'total_changed',
                    'note'       => 'No order yet. Tell the customer the new total and ask again. Then call opc_order_confirm with this new preview_id.',
                    'preview_id' => $this->storePreview($quote, $preview['customer']),
                    'new_total'  => $quote['summary']['total'],
                    'shipping'   => $quote['summary']['shipping_cost'],
                    'currency'   => $quote['summary']['currency'],
                    'items'      => $quote['summary']['items'],
                    'expires_in_seconds' => DowabaOrderPreview::TTL_SECONDS,
                ]);
                return;
            }

            // Kısa veritabanı işlemi: sipariş kaydı ve "bu onay kullanıldı" işareti birlikte yazılır.
            // Durum adımı e-posta gönderdiği için işlemin DIŞINDADIR.
            $this->db->query('START TRANSACTION');
            $inTransaction = true;
            $orderId = $this->createOrder($quote, $preview['customer'], $previewId);
            $result = [
                'order_id'       => $orderId,
                'status'         => 'pending',
                'payment_method' => $quote['summary']['payment_method'],
                'payment_url'    => null,  // çevrimiçi ödeme bağlantısı yok: sipariş kapıda ödemelidir
                'total'          => $quote['summary']['total'],
                'currency'       => $quote['summary']['currency'],
            ];
            DowabaOrderPreview::finish($this->registry, $previewId, $result);
            $this->db->query('COMMIT');
        } catch (\Throwable $e) {
            if ($inTransaction) $this->db->query('ROLLBACK');
            DowabaOrderPreview::discard($this->registry, $previewId);

            $this->log->write('DoWaba AI: order could not be created: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
            $this->respond(500, [
                'error' => 'order creation failed',
                'note'  => 'No order was created. Apologize and tell the customer that the store will contact them.',
            ]);
            return;
        }

        $this->activateOrder($orderId, $preview['customer']['email'] !== '');
        $this->respondOrder($result);
    }

    /** Aynı onay yeniden geldi ya da özetin süresi doldu. */
    private function repeatedConfirm(string $previewId) {
        $preview = DowabaOrderPreview::find($this->registry, $previewId);

        if ($preview && $preview['state'] === 'done') {
            $this->respondOrder($preview['payload'] + ['already_created' => true]);
        } elseif ($preview && $preview['state'] === 'processing') {
            $this->respond(409, [
                'error' => 'order_in_progress',
                'note'  => 'The order is being created. Call opc_order_confirm again with the same preview_id in a few seconds. Do not make a new preview.',
            ]);
        } else {
            $this->respond(410, [
                'error' => 'preview_id expired or unknown',
                'note'  => 'Call opc_order_preview again and ask the customer to confirm the new summary.',
            ]);
        }
    }

    private function respondOrder(array $order) {
        $this->respond(200, [
            'data' => $order,
            'note' => 'Tell the customer the order number and that payment is on delivery. There is no online payment link.',
        ]);
    }

    /**
     * Siparişi mağazanın o andaki fiyatı, stoğu, kargo ayarı ve vergi kurallarıyla hesaplar. Özet ve onay aynı hesabı
     * kullanır. Fiyatlar OpenCart'ın kuralıyla yazılır: satır ve ara toplam vergisiz, vergiler ayrı satır.
     *
     * @return array ['problem' => ['status' => HTTP kodu, 'body' => yanıt]]
     *               ya da ['summary' => müşteriye gösterilen, 'order' => sipariş kaydına yazılan, 'shipping_known' => bool]
     */
    private function quote(array $items) {
        $problem = function (int $status, array $body) {
            return ['problem' => ['status' => $status, 'body' => $body]];
        };

        // Aynı ürün iki satırda yazılmış olabilir; stok ve asgari miktar toplam adede göre denetlenir.
        $quantities = [];
        foreach (array_values($items) as $index => $item) {
            $item = is_array($item) ? $item : [];
            $productId = (int) $this->text($item, 'product_id');
            $quantity = max(1, (int) $this->text($item, 'quantity'));

            if ($productId <= 0) return $problem(400, ['error' => 'items[' . $index . '].product_id required']);
            if ($quantity > 1000000) return $problem(400, ['error' => 'items[' . $index . '].quantity is too large']);

            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }

        $this->load->model('catalog/product');
        $summaryItems = [];  // müşteriye gösterilen (vitrindeki fiyatla aynı)
        $orderItems = [];    // sipariş kaydına yazılan (vergisiz fiyat + vergi)
        $taxes = [];         // tax_rate_id => ['title' => ..., 'value' => ...]
        $subtotal = 0.0;
        $needsShipping = false;
        $stockIssues = [];

        foreach ($quantities as $productId => $qty) {
            $product = $this->model_catalog_product->getProduct($productId);
            if (!$product) return $problem(404, ['error' => 'product not found', 'product_id' => $productId]);

            $name = html_entity_decode((string) ($product['name'] ?? ''), ENT_QUOTES, 'UTF-8');

            // Beden, renk gibi zorunlu seçenek bu API ile gönderilemez; seçeneksiz sipariş yanlış sipariştir.
            $required = $this->requiredOptions($productId);
            if ($required) {
                return $problem(422, [
                    'error'            => 'product has options the customer must choose',
                    'product_id'       => $productId,
                    'required_options' => $required,
                    'url'              => $this->productUrl($productId),
                    'note'             => 'Do not create this order. Send the product link so the customer can choose the options and order in the store.',
                ]);
            }

            $minimum = max(1, (int) ($product['minimum'] ?? 1));
            if ($qty < $minimum) {
                return $problem(422, ['error' => 'quantity is below the minimum for this product', 'product_id' => $productId, 'minimum' => $minimum]);
            }

            $stock = (int) ($product['quantity'] ?? 0);
            if ($stock < $qty) {
                $stockIssues[] = [
                    'product_id'      => $productId,
                    'name'            => $name,
                    'requested_qty'   => $qty,
                    'available_stock' => $stock,
                ];
            }

            $netPrice = $this->effectivePrice($product);
            $taxClassId = (int) ($product['tax_class_id'] ?? 0);
            $subtotal += $netPrice * $qty;
            $needsShipping = $needsShipping || $this->requiresShipping($product);
            $this->addTaxes($taxes, $netPrice, $taxClassId, $qty);

            $shownPrice = $this->displayPrice($netPrice, $product);
            $summaryItems[] = [
                'product_id' => $productId,
                'name'       => $name,
                'sku'        => $this->productSku($product),
                'quantity'   => $qty,
                'unit_price' => $shownPrice,
                'line_total' => round($shownPrice * $qty, 2),
                'stock'      => $stock,
            ];
            $orderItems[] = [
                'product_id' => $productId,
                'name'       => (string) ($product['name'] ?? ''),  // OpenCart gibi: veritabanındaki kodlanmış haliyle
                'model'      => (string) ($product['model'] ?? ''),
                'quantity'   => $qty,
                'price'      => $netPrice,
                'tax'        => $this->tax->getTax($netPrice, $taxClassId),
            ];
        }

        if ($stockIssues) {
            return $problem(409, [
                'error'        => 'insufficient stock',
                'stock_issues' => $stockIssues,
                'note'         => 'Tell the customer how many are available and offer a new summary with that quantity.',
            ]);
        }

        $shipping = $this->shippingQuote($subtotal, $needsShipping);
        $this->addTaxes($taxes, $shipping['cost'], $shipping['tax_class_id'], 1);

        // "Order Totals → Taxes" kapalıysa mağazanın kendi ödeme sayfası da vergi eklemez.
        if (!$this->config->get('total_tax_status')) {
            $taxes = [];
        }

        $totals = [['code' => 'sub_total', 'title' => $this->say('Sub-Total', 'Ara Toplam'), 'value' => $subtotal]];
        if ($needsShipping) {
            $totals[] = ['code' => 'shipping', 'title' => $shipping['title'], 'value' => $shipping['cost']];
        }
        foreach ($taxes as $tax) {
            $totals[] = ['code' => 'tax', 'title' => $tax['title'], 'value' => $tax['value']];
        }
        $total = array_sum(array_column($totals, 'value'));
        $totals[] = ['code' => 'total', 'title' => $this->say('Total', 'Toplam'), 'value' => $total];

        return [
            'summary' => [
                'items'           => $summaryItems,
                'totals'          => array_map(function ($line) {
                    return ['title' => $line['title'], 'value' => round($line['value'], 2)];
                }, $totals),
                'subtotal'        => round($subtotal, 2),
                'shipping_cost'   => round($shipping['cost'], 2),
                'shipping_method' => $shipping['title'],
                'total'           => round($total, 2),
                'currency'        => $this->config->get('config_currency') ?: 'TRY',
                'payment_method'  => $this->say('Cash On Delivery', 'Kapıda Ödeme'),
            ],
            'order' => [
                'items'         => $orderItems,
                'totals'        => $totals,
                'total'         => $total,
                'shipping_code' => $shipping['code'],
            ],
            'shipping_known' => $shipping['known'],
        ];
    }

    private function storePreview(array $quote, array $customer) {
        return DowabaOrderPreview::store($this->registry, [
            'items' => array_map(function ($item) {
                return ['product_id' => $item['product_id'], 'quantity' => $item['quantity']];
            }, $quote['summary']['items']),
            'customer'  => $customer,
            'price_key' => $this->priceKey($quote),
        ]);
    }

    /** Müşterinin onayladığı tutarların özeti: birim fiyatlar, kargo, vergiler, toplam ve para birimi. */
    private function priceKey(array $quote) {
        $values = array_merge(array_column($quote['summary']['items'], 'unit_price'), array_column($quote['summary']['totals'], 'value'));

        return implode('|', array_map(function ($value) {
            return number_format($value, 2, '.', '');
        }, $values)) . '|' . $quote['summary']['currency'] . '|' . $quote['order']['shipping_code'];
    }

    /**
     * Siparişi mağaza listesinde görünür yapar ve stoğu düşürür.
     *
     * OpenCart sipariş e-postalarını durumu yazmadan ÖNCE gönderir. E-posta sunucusu hata verirse durum da yazılmaz ve
     * sipariş yönetimde görünmez. Bu yüzden hata alınırsa adım e-postasız yeniden denenir. E-postası olmayan müşteriye
     * hiç gönderilmez.
     */
    private function activateOrder(int $orderId, bool $mailCustomer) {
        $this->load->model('checkout/order');
        $mails = ['mail/order', 'mail/order/alert'];  // müşteriye giden, mağazaya giden

        if (!$mailCustomer) $this->stopMail(array_shift($mails));

        while (true) {
            try {
                $this->model_checkout_order->addOrderHistory(
                    $orderId,
                    (int) ($this->config->get('config_order_status_id') ?: 1),
                    $this->say('Order created through the DoWaba AI assistant.', 'Sipariş DoWaba yapay zeka asistanı ile oluşturuldu.')
                );
                return;
            } catch (\Throwable $e) {
                $this->log->write('DoWaba AI: order ' . $orderId . ' was created but the status step failed: ' . $e->getMessage());

                $written = $this->db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` = " . $orderId)->row;
                if (!$mails || !empty($written['order_status_id'])) return;

                $this->stopMail(array_shift($mails));
            }
        }
    }

    /** Yalnız bu istekte: sipariş e-postasının olayını kaldırır. */
    private function stopMail(string $route) {
        $this->event->unregister('model/checkout/order/addOrderHistory/before', $route);
    }

    /**
     * Onaylanan özetten misafir siparişi oluşturur: kapıda ödeme, mağazanın ülkesi, mağazanın para birimi.
     */
    private function createOrder(array $quote, array $customer, string $previewId) {
        $this->load->model('checkout/order');
        $this->load->model('localisation/country');

        $summary = $quote['summary'];
        $order = $quote['order'];

        // Yönetim ekranı sipariş alanlarını olduğu gibi basar. OpenCart form girdisini bu yüzden kodlayarak saklar; sohbetten
        // gelen metin de aynı biçimde kodlanır (yoksa müşterinin yazdığı <script> yöneticinin tarayıcısında çalışırdı).
        $customer = array_map(function ($value) {
            return htmlspecialchars($value, ENT_COMPAT, 'UTF-8', false);
        }, $customer);

        $nameParts = preg_split('/\s+/', $customer['name'], 2);
        $firstname = $nameParts[0] !== '' ? $nameParts[0] : $this->say('Guest', 'Misafir');
        $lastname = $nameParts[1] ?? '';

        $products = [];
        foreach ($order['items'] as $item) {
            $products[] = [
                'product_id'   => $item['product_id'],
                'master_id'    => 0,
                'name'         => $item['name'],
                'model'        => $item['model'],
                'price'        => $item['price'],
                'total'        => $item['price'] * $item['quantity'],
                'tax'          => $item['tax'],
                'quantity'     => $item['quantity'],
                'option'       => [],
                'download'     => [],
                'subscription' => [],
                'reward'       => 0,
                'subtract'     => 1,
            ];
        }

        $totals = [];
        foreach ($order['totals'] as $i => $line) {
            $totals[] = ['extension' => 'opencart', 'sort_order' => $i + 1] + $line;
        }

        // Müşteri ülke yazmaz: mağazanın ülkesi kullanılır.
        $countryId = (int) $this->config->get('config_country_id');
        $country = $this->model_localisation_country->getCountry($countryId);
        $address = [
            'firstname'      => $firstname,
            'lastname'       => $lastname,
            'company'        => '',
            'address_1'      => $customer['address'] ?: '-',
            'address_2'      => '',
            'city'           => $customer['city'] ?: '-',
            'postcode'       => '',
            'country'        => $country['name'] ?? '',
            'country_id'     => $countryId,
            'zone'           => '',
            'zone_id'        => 0,
            'address_format' => '',
            'custom_field'   => [],
        ];

        $data = [
            'subscription_id' => 0,  // OpenCart 4.1 ve sonrası ister
            'invoice_prefix'  => $this->config->get('config_invoice_prefix') ?: 'DWB-',
            'store_id'        => (int) $this->config->get('config_store_id'),
            'store_name'      => $this->config->get('config_name') ?: 'Store',
            'store_url'       => $this->config->get('config_url'),

            'customer_id'       => 0,  // misafir
            'customer_group_id' => (int) ($this->config->get('config_customer_group_id') ?: 1),
            'firstname'         => $firstname,
            'lastname'          => $lastname,
            'email'             => $customer['email'] ?: 'chat-' . bin2hex(random_bytes(6)) . '@no-email.invalid',  // tahmin edilemez, teslim edilemez
            'telephone'         => $customer['phone'],
            'custom_field'      => [],

            'payment_method'  => $summary['payment_method'],
            'payment_code'    => 'cod',
            'shipping_method' => $summary['shipping_method'],
            'shipping_code'   => $order['shipping_code'],

            'comment'         => $this->say('Created through the DoWaba AI assistant', 'DoWaba yapay zeka asistanı ile oluşturuldu') . ' (' . $previewId . ')',
            'total'           => $order['total'],
            'affiliate_id'    => 0,
            'commission'      => 0,
            'marketing_id'    => 0,
            'tracking'        => '',
            'language_id'     => (int) ($this->config->get('config_language_id') ?: 1),
            'language_code'   => (string) $this->config->get('config_language'),  // OpenCart 4.1 ve sonrası ister
            'currency_id'     => (int) $this->currency->getId($summary['currency']),
            'currency_code'   => $summary['currency'],
            'currency_value'  => 1.0,
            'ip'              => $this->clientIp,
            'forwarded_ip'    => '',
            'user_agent'      => 'DoWaba-OpenCart-Plugin',
            'accept_language' => '',

            'products' => $products,
            'vouchers' => [],
            'totals'   => $totals,
        ];

        foreach ($address as $field => $value) {
            $data['payment_' . $field] = $value;
            $data['shipping_' . $field] = $value;
        }

        return (int) $this->model_checkout_order->addOrder($data);
    }

    /**
     * Etkili fiyat (special > 0 ve < normal → special; aksi normal).
     */
    private function effectivePrice(array $product) {
        $price = (float) ($product['price'] ?? 0);
        $special = (float) ($product['special'] ?? 0);
        return ($special > 0 && $special < $price) ? $special : $price;
    }

    /** Vitrinde görünen fiyat: mağaza fiyatları vergi dahil gösteriyorsa vergi eklenir. */
    private function displayPrice(float $price, array $product) {
        return round((float) $this->tax->calculate($price, (int) ($product['tax_class_id'] ?? 0), (bool) $this->config->get('config_tax')), 2);
    }

    /** Vergi satırlarını oran başına toplar (OpenCart sepetinin yaptığı gibi). */
    private function addTaxes(array &$taxes, float $price, int $taxClassId, int $quantity) {
        foreach ($this->tax->getRates($price, $taxClassId) as $id => $rate) {
            $taxes[$id] = $taxes[$id] ?? ['title' => $rate['name'], 'value' => 0.0];
            $taxes[$id]['value'] += $rate['amount'] * $quantity;
        }
    }

    /** Ürün kargoyla mı gider? OpenCart 3'ün getProduct() sonucu bu alanı içermez; o zaman tablodan okunur. */
    private function requiresShipping(array $product) {
        if (isset($product['shipping'])) return (bool) $product['shipping'];

        return (bool) $this->db->query("SELECT `shipping` FROM `" . DB_PREFIX . "product` WHERE `product_id` = " . (int) $product['product_id'])->row['shipping'];
    }

    /**
     * Kargo ücreti mağazanın kendi ayarından gelir: önce "Free Shipping", sonra "Flat Rate".
     * İkisi de uygun değilse (ör. ağırlığa göre kargo) tutar uydurulmaz: known=false döner, mağaza sonradan bildirir.
     */
    private function shippingQuote(float $subtotal, bool $needed) {
        if (!$needed) {
            return ['code' => '', 'title' => $this->say('No shipping required', 'Kargo gerekmiyor'), 'cost' => 0.0, 'tax_class_id' => 0, 'known' => true];
        }
        if ($this->config->get('shipping_free_status') && $this->zoneCoversStore('shipping_free_geo_zone_id') && $subtotal >= (float) $this->config->get('shipping_free_total')) {
            return ['code' => 'free.free', 'title' => $this->say('Free Shipping', 'Ücretsiz Kargo'), 'cost' => 0.0, 'tax_class_id' => 0, 'known' => true];
        }
        if ($this->config->get('shipping_flat_status') && $this->zoneCoversStore('shipping_flat_geo_zone_id')) {
            return [
                'code'         => 'flat.flat',
                'title'        => $this->say('Flat Shipping Rate', 'Sabit Kargo Ücreti'),
                'cost'         => (float) $this->config->get('shipping_flat_cost'),
                'tax_class_id' => (int) $this->config->get('shipping_flat_tax_class_id'),
                'known'        => true,
            ];
        }

        return ['code' => '', 'title' => $this->say('Shipping cost to be confirmed by the store', 'Kargo ücretini mağaza bildirecek'), 'cost' => 0.0, 'tax_class_id' => 0, 'known' => false];
    }

    /**
     * Sohbetteki kişinin kanıtlanmış WhatsApp numarası (yalnız rakam) ya da boş.
     *
     * Bu iki alanı DoWaba imzalı WhatsApp mesajından doldurur; yapay zeka yazamaz. Öbür kanallarda numara yalnız
     * yazılmış bir metindir (sesli aramada da arayan numara taklit edilebilir), bu yüzden kabul edilmez.
     */
    private function verifiedPhone() {
        $body = $this->readJsonBody();  // yalnız gövde: eski manifest bu alanları hiç göndermez
        if ($this->text($body, 'identity_channel') !== 'whatsapp') return '';

        $digits = DowabaPhone::digits($this->text($body, 'identity_phone'));
        return strlen($digits) >= DowabaPhone::MIN_DIGITS ? $digits : '';
    }

    /** Bu numarayı taşıyan etkin müşteri kayıtları. */
    private function customersWithPhone(string $digits) {
        // Veritabanı adayları son hanelerle daraltır (haneler arasında boşluk ya da tire olabilir), DowabaPhone tam karşılaştırır.
        // Kısa numarada son haneler ülke koduna (en çok 3 hane) taşmamalıdır; yoksa aynı numaralı ikinci kayıt bulunmaz.
        $ending = implode('[^0-9]*', str_split(substr($digits, -min(7, strlen($digits) - 3)))) . '[^0-9]*$';
        $rows = $this->db->query("SELECT customer_id, firstname, lastname, telephone, date_added FROM `" . DB_PREFIX . "customer` WHERE status = 1 AND telephone REGEXP '" . $ending . "' ORDER BY customer_id DESC LIMIT " . (self::MAX_CANDIDATES + 1))->rows;
        if (count($rows) > self::MAX_CANDIDATES) return [];

        return array_values(array_filter($rows, function ($row) use ($digits) {
            return DowabaPhone::matches($digits, (string) $row['telephone'], $this->customerCallPrefix($row));
        }));
    }

    /**
     * Müşterinin adres ülkesinin arama kodu. Yalnız kendi adına yazılmış adres sayılır; hediye adresinin ülkesi başkasınındır.
     * Böyle bir adresi yoksa ya da adresleri farklı ülkelerdeyse 0: yerel yazılmış numaranın (0532...) ülkesi tahmin
     * edilmez, yalnız + ile yazılmış numara eşleşir.
     */
    private function customerCallPrefix(array $customer) {
        $addresses = $this->db->query("SELECT DISTINCT a.firstname, a.lastname, c.iso_code_2 FROM `" . DB_PREFIX . "address` a INNER JOIN `" . DB_PREFIX . "country` c ON c.country_id = a.country_id WHERE a.customer_id = " . (int) $customer['customer_id'])->rows;
        $own = array_filter($addresses, function ($row) use ($customer) {
            return DowabaPhone::isSameName($row['firstname'] . $row['lastname'], $customer['firstname'] . $customer['lastname']);
        });
        $prefixes = array_unique(array_map(function ($row) {
            return DowabaPhone::callPrefix((string) $row['iso_code_2']);
        }, $own));

        return count($prefixes) === 1 ? (int) reset($prefixes) : 0;
    }

    /** Kargo yönteminin bölgesi mağazanın ülkesinin tamamını kapsıyor mu? (Bölge seçilmemişse her yer.) */
    private function zoneCoversStore(string $settingKey) {
        $geoZoneId = (int) $this->config->get($settingKey);
        if (!$geoZoneId) return true;

        return (bool) $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = " . $geoZoneId . " AND `country_id` = " . (int) $this->config->get('config_country_id') . " AND `zone_id` = 0 LIMIT 1")->num_rows;
    }

    /** Müşterinin seçmek zorunda olduğu seçeneklerin adları (ör. Beden). */
    private function requiredOptions(int $productId) {
        $names = [];
        foreach ($this->model_catalog_product->getProductOptions($productId) as $option) {
            if (!empty($option['required'])) $names[] = html_entity_decode((string) $option['name'], ENT_QUOTES, 'UTF-8');
        }

        return $names;
    }

    /**
     * Stok kodu. OpenCart 4.1 ürün tablosundaki sku sütununu kaldırdı; kodlar product_code tablosunda durur.
     */
    private function productSku(array $product) {
        if (array_key_exists('sku', $product)) return (string) $product['sku'];

        return (string) ($this->db->query("SELECT `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = " . (int) $product['product_id'] . " AND LOWER(`code`) = 'sku' LIMIT 1")->row['value'] ?? '');
    }

    /** SKU, yoksa "Model" alanı bu koda eşit olan ürün. Bulunamazsa 0. */
    private function findProductIdByCode(string $code) {
        $code = $this->db->escape($code);
        $hasSkuColumn = $this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "product` LIKE 'sku'")->num_rows;

        $query = $hasSkuColumn
            ? $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `sku` = '" . $code . "' ORDER BY `status` DESC LIMIT 1")
            : $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE LOWER(`code`) = 'sku' AND `value` = '" . $code . "' LIMIT 1");

        if (!$query->num_rows) {
            $query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `model` = '" . $code . "' ORDER BY `status` DESC LIMIT 1");
        }

        return (int) ($query->row['product_id'] ?? 0);
    }

    private function productUrl(int $productId) {
        return rtrim((string) $this->config->get('config_url'), '/') . '/index.php?route=product/product&product_id=' . $productId;
    }

    /** Mağaza sahibinin ve müşterinin gördüğü metin: mağazanın dili Türkçe ise Türkçe, değilse İngilizce. */
    private function say(string $english, string $turkish) {
        return strpos((string) $this->config->get('config_language'), 'tr') === 0 ? $turkish : $english;
    }

    // ============================================================ girdi

    /** Tek değer beklenen alan. Dizi ya da nesne gelirse (ör. q[]=x) boş sayılır. */
    private function text(array $source, string $key) {
        $value = $source[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Kişisel veri taşıyan alanlar POST gövdesinden okunur. 0.2.22 ve öncesinin manifesti aynı alanları adreste gönderir;
     * bağlantısını henüz yenilememiş mağaza çalışsın diye gövdede olmayan alan adresten okunur.
     */
    private function input(string $key) {
        $body = $this->readJsonBody();

        return $this->text(isset($body[$key]) ? $body : $this->request->get, $key);
    }

    private function plainEmail(string $email) {
        return strtolower(trim(html_entity_decode($email, ENT_QUOTES, 'UTF-8')));
    }

    /**
     * Sipariş numarası tahmin edilebilir; siparişi gösteren asıl kanıt e-postadır. "yok" gibi bir metin ya da eklentinin
     * e-postasız siparişe yazdığı adres (0.2.22 ve öncesi: guest@dowaba.local, sonrası: chat-...@no-email.invalid) kanıt olamaz.
     */
    private function isRealEmail(string $email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) && !preg_match('/(@dowaba\.local|\.invalid)$/i', $email);
    }

    // ============================================================ helpers

    /**
     * Auth + scope guard.
     *
     * Sırasıyla:
     *   1. DowabaAuth::verify — bearer + IP whitelist + module status
     *   2. DowabaScopeGuard::check — read/write
     *
     * Fail durumunda respond() çağrılır (audit log dahil) ve false döner.
     * Success durumunda $this->clientIp set edilir, true döner.
     *
     * @return bool true if request authorized
     */
    private function guard(string $requiredScope) {
        // 1) Auth (module + bearer + ip whitelist)
        $auth = DowabaAuth::verify($this->registry);
        $this->clientIp = $auth['client_ip'];
        $this->writeLog = $auth['log'];

        if (!$auth['success']) {
            $this->respond($auth['status'], ['error' => $auth['error']]);
            return false;
        }

        // 2) Scope guard
        $scope = DowabaScopeGuard::check($this->registry, $requiredScope);
        if (!$scope['allowed']) {
            $this->respond($scope['status'], ['error' => $scope['error']]);
            return false;
        }

        return true;
    }

    private function readJsonBody() {
        // v0.1.2 fix: Dowaba HttpHandler Laravel Http facade kullanıyor; bazı
        // versiyonlarda content-type application/json değil application/x-www-form-urlencoded
        // gönderiyor → json_decode boş array döner. Fallback: $_POST + raw decode.
        $raw = file_get_contents('php://input') ?: '';

        // 1. Önce JSON dene
        if ($raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data) && !empty($data)) return $data;
        }

        // 2. Form-encoded fallback ($_POST OC4 request'inde de var)
        if (!empty($this->request->post)) return $this->request->post;

        // 3. Raw form-encoded parse fallback
        if ($raw !== '') {
            parse_str($raw, $parsed);
            if (!empty($parsed)) return $parsed;
        }

        return [];
    }

    private function respond(int $status, array $payload) {
        $duration = (int) round((microtime(true) - $this->startTime) * 1000);

        if ($this->writeLog) {
            DowabaAuditLogger::write($this->registry, $this->currentSlug, $this->clientIp, $status, $duration, $status >= 400 ? (string) ($payload['error'] ?? '') : '');
        }

        // v0.1.1 fix: HTTP status code'u 3 mekanizmayla set ediyoruz, OC4'ün
        // headers_sent() guard'ını ve replace timing'ini atlatmak için:
        //   1. http_response_code() — PHP native, headers_sent() check geçer
        //   2. header('HTTP/1.1 X Y', true, $status) — direkt headers'a yaz
        //   3. response->addHeader('HTTP/1.1 X Y') — OC4 buffer'ına da koy (output() sırasında)
        // Sebebi: OC4 framework headers_sent()'ten ÖNCE bazı header'lar gönderiyor,
        // sadece response->addHeader yetersiz kalabiliyor.
        $statusText = self::HTTP_STATUS_TEXTS[$status] ?? 'OK';
        http_response_code($status);
        if (!headers_sent()) {
            header('HTTP/1.1 ' . $status . ' ' . $statusText, true, $status);
        }
        $this->response->addHeader('HTTP/1.1 ' . $status . ' ' . $statusText);
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        $this->response->addHeader('Cache-Control: no-store, private');  // yanıt müşteri bilgisi taşıyabilir
        $this->response->addHeader('X-Dowaba-Duration: ' . $duration);
        $this->response->setOutput(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** HTTP status reason phrases — RFC 7231 + 4 ekstra (410, 422, 501, 503). */
    private const HTTP_STATUS_TEXTS = [
        200 => 'OK',
        201 => 'Created',
        204 => 'No Content',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        409 => 'Conflict',
        410 => 'Gone',
        422 => 'Unprocessable Entity',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        503 => 'Service Unavailable',
    ];

    private function shapeProduct(array $p) {
        $price = (float) ($p['price'] ?? 0);
        $finalPrice = $this->effectivePrice($p);

        // Görsel URL'i resize servisi ile (yoksa fallback olarak storefront catalog path)
        $baseUrl = rtrim((string)($this->config->get('config_url') ?: ''), '/');
        $imagePath = $p['image'] ?? null;
        $thumbUrl = null;
        $imageUrl = null;
        if (!empty($imagePath)) {
            try {
                $this->load->model('tool/image');
                $thumbUrl = $this->model_tool_image->resize($imagePath, 200, 200);
                $imageUrl = $this->model_tool_image->resize($imagePath, 600, 600);
            } catch (\Throwable $e) {
                // Fallback — raw catalog path
                $thumbUrl = $baseUrl . '/image/' . ltrim($imagePath, '/');
                $imageUrl = $thumbUrl;
            }
        }

        return [
            'product_id' => (int) ($p['product_id'] ?? 0),
            // HTML entity decode (&quot;, &amp; vs.) — AI clean string okusun
            'name'       => html_entity_decode((string) ($p['name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'model'      => $p['model']        ?? null,   // OpenCart "Model" alanı — ürün kodu
            'sku'        => $this->productSku($p),
            'price'      => $this->displayPrice($finalPrice, $p),
            'original_price' => $finalPrice < $price ? $this->displayPrice($price, $p) : null,
            'tax_included' => (bool) $this->config->get('config_tax'),
            'currency'   => $this->config->get('config_currency') ?: 'TRY',
            'stock'      => (int) ($p['quantity'] ?? 0),
            'in_stock'   => ((int) ($p['quantity'] ?? 0)) > 0,
            'url'        => $this->productUrl((int) ($p['product_id'] ?? 0)),
            'thumb'      => $thumbUrl,   // 200x200 önizleme
            'image'      => $imageUrl,   // 600x600 büyük görsel
        ];
    }

    private function shapeAttributes(array $attributes) {
        $flat = [];
        foreach ($attributes as $group) {
            $items = $group['attribute'] ?? [];
            foreach ($items as $a) {
                $name = $a['name'] ?? null;
                $text = $a['text'] ?? null;
                if ($name !== null && $text !== null) {
                    $flat[$name] = $text;
                }
            }
        }
        return $flat;
    }
}
