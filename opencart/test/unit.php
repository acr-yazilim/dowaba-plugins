<?php
/**
 * Mağaza gerektirmeyen birim testleri. Çalıştırma: bash test/run.sh
 */
error_reporting(E_ALL);
set_error_handler(function ($no, $message, $file, $line) {
    throw new ErrorException($message, 0, $no, $file, $line);
});

$root = dirname(__DIR__);
$failed = 0;

function check(string $label, bool $ok, string $detail = '') {
    global $failed;
    echo '  ', $ok ? 'geçti  ' : 'KALDI  ', $label, $ok || $detail === '' ? '' : ' | ' . $detail, "\n";
    if (!$ok) $failed++;
}

function language(string $file): array {
    $_ = [];
    require $file;
    return $_;
}

define('DIR_SYSTEM', $root . '/src/oc3/upload/system/');
require_once DIR_SYSTEM . 'library/dowaba_ai/screen.php';

// ---- dil dosyaları
$en = language($root . '/src/oc4/upload/admin/language/en-gb/module/dowaba.php');
$tr = language($root . '/src/oc4/upload/admin/language/tr-tr/module/dowaba.php');
check('İngilizce ve Türkçe aynı anahtarları taşır', array_keys($en) === array_keys($tr), implode(', ', array_merge(array_diff_key($en, $tr), array_diff_key($tr, $en))));
$placeholders = array_filter(array_keys($en), function ($key) use ($en, $tr) {
    return substr_count($en[$key], '%s') !== substr_count($tr[$key], '%s');
});
check('%s sayısı iki dilde aynı', !$placeholders, implode(', ', $placeholders));
check('Türkçe metinde şapkalı harf yok', !preg_match('/[âîûÂÎÛ]/u', implode(' ', $tr)));

// ---- ekran şablonu: kullanılan her metin dil dosyasında, dil dosyasındaki her metin kullanılıyor
foreach (['oc4/upload/admin/view/template/module/dowaba.twig' => 'oc4/upload/admin/controller/module/dowaba.php',
          'oc3/upload/admin/view/template/extension/module/dowaba.twig' => 'oc3/upload/admin/controller/extension/module/dowaba.php'] as $twig => $controller) {
    $twigSource = file_get_contents("$root/src/$twig");
    $code = file_get_contents("$root/src/$controller");
    preg_match_all('/\b(?:heading|text|entry|help|button|error|link|column|warning)_[a-z_]+\b/', $twigSource, $used);
    $known = array_merge(array_keys($en), ['text_home', 'error_warning', 'warning_ip', 'column_left', 'error_message']);  // OpenCart'ın kendi metni ve denetleyicinin verdiği değerler
    $missing = array_diff(array_unique($used[0]), $known);
    check("$twig: eksik metin yok", !$missing, implode(', ', $missing));
    $screenKeys = array_merge(
        array_map(function ($key) { return 'text_' . $key; }, DowabaScreenTexts::LABELS),
        array_map(function ($key) { return 'error_screen_' . $key; }, DowabaScreenTexts::ERRORS)
    );
    check("$twig: ekran metinleri eksiksiz", !array_diff($screenKeys, array_keys($en)));
    $unused = array_filter(array_diff(array_keys($en), $screenKeys), function ($key) use ($twigSource, $code) {
        return strpos($twigSource, $key) === false && strpos($code, "'$key'") === false;
    });
    check("$twig: kullanılmayan metin yok", !$unused, implode(', ', $unused));
    check("$twig: menü ile içerik bitişik", strpos($twigSource, "{{ column_left }}\n<div id=\"content\">") !== false, 'araya öğe girerse menü ana düğmeyi örter');
    check("$twig: sabit Türkçe metin yok", !preg_match('/[çğıöşüÇĞİÖŞÜ]/u', preg_replace(['/\{#.*?#\}/su', '#^\s*//.*$#mu'], '', $twigSource)));
}

// ---- ekran şablonu: OpenCart şablonda kendiliğinden kaçış yapmaz
foreach (['oc4/upload/admin/view/template/module/dowaba.twig', 'oc3/upload/admin/view/template/extension/module/dowaba.twig'] as $twig) {
    $markup = strstr(file_get_contents("$root/src/$twig"), '<script>', true);
    preg_match_all('/\w[\w-]*="[^"]*\{\{[^"]*"/', $markup, $attributes);
    $raw = array_filter($attributes[0], function ($attribute) { return !preg_match("/\|escape(?:\('html_attr'\))? }}$/", rtrim($attribute, '"')); });
    check("$twig: nitelik çıktıları kaçışlı", count($attributes[0]) >= 12 && !$raw, implode(', ', $raw));
    preg_match_all('/<a [^>]*target="_blank"[^>]*>/', $markup, $links);
    check("$twig: dış bağlantılar noreferrer", count($links[0]) === 3 && !array_filter($links[0], function ($link) { return strpos($link, 'rel="noopener noreferrer"') === false; }));
    check("$twig: kayıt bağlantısı kaynağı taşır", strpos($markup, 'https://dowaba.com/admin/login?signup=1&amp;src=opencart&amp;') !== false);
}

// ---- yönetim denetleyicisi: açık adres denetimi (OC4 dosyası, çekirdek sınıf yerine boş sınıfla)
eval('namespace Opencart\System\Engine; class Controller {}');
require $root . '/src/oc4/upload/admin/controller/module/dowaba.php';
$cases = [
    'magaza.com' => true, 'shop.example.co.uk' => true, '116.202.235.124' => true, '2a01:4f8:2b02:2d5::2' => true, 'MAGAZA.COM' => true,
    'localhost' => false, '' => false, 'magaza.test' => false, 'shop.local' => false, '127.0.0.1' => false, '192.168.1.10' => false,
    '10.0.0.5' => false, '[::1]' => false, 'dev.localhost' => false, 'magaza' => false,
];
$wrong = array_filter(array_keys($cases), function ($host) use ($cases) {
    return \Opencart\Admin\Controller\Extension\DowabaAi\Module\Dowaba::isPublicHost((string)$host) !== $cases[$host];
});
check('isPublicHost', !$wrong, implode(', ', $wrong));

// ---- fonksiyon tanımları
require_once $root . '/src/oc3/upload/system/library/dowaba_ai/manifest_functions.php';
$english = DowabaManifestFunctions::all(false);
$turkish = DowabaManifestFunctions::all(true);
check('10 fonksiyon, benzersiz ad', count(array_unique(array_column($english, 'slug'))) === 10);
check('İngilizce tanımda Türkçe harf yok', !preg_match('/[çğıöşüÇĞİÖŞÜ]/u', json_encode($english, JSON_UNESCAPED_UNICODE)));
check('dil yalnız ad ve açıklamayı değiştirir', array_map(function ($f) { unset($f['name'], $f['description']); return $f; }, $english)
    === array_map(function ($f) { unset($f['name'], $f['description']); return $f; }, $turkish));
$badSchema = [];
$walk = function (array $schema, string $path) use (&$walk, &$badSchema) {
    // Gemini kuralı: array → items, object → properties zorunlu; yoksa bütün liste reddedilir.
    if ($schema['type'] === 'array' && empty($schema['items'])) $badSchema[] = $path;
    if ($schema['type'] === 'object' && empty($schema['properties'])) $badSchema[] = $path;
    foreach ($schema['properties'] ?? [] as $name => $child) $walk($child, "$path.$name");
    if (!empty($schema['items'])) $walk($schema["items"], $path . "[]");
};
foreach ($english as $function) $walk($function['parameters'], $function['slug']);
check('parametre şemaları Gemini kuralına uygun', !$badSchema, implode(', ', $badSchema));
$api = file_get_contents($root . '/src/oc4/upload/catalog/controller/api.php');
$unknownActions = array_filter(array_column(array_column(array_column($english, 'http_config'), 'query_template'), 'action'), function ($action) use ($api) {
    return strpos($api, "'$action'") === false;
});
check('her fonksiyonun API karşılığı var', !$unknownActions, implode(', ', $unknownActions));

// ---- anahtar adrese yazılmaz, her fonksiyonda X-Dowaba-Key başlığında gider
$bySlug = array_column($english, null, 'slug');
$leaks = array_filter($bySlug, function ($f) {
    $http = $f['http_config'];
    return strpos(json_encode([$http['url_template'], $http['query_template'], $http['body_template'] ?? []]), 'credentials') !== false
        || $http['headers'] !== ['X-Dowaba-Key' => '{{connection.credentials.token}}'];
});
check('anahtar yalnız başlıkta', !$leaks, implode(', ', array_keys($leaks)));

// ---- kişisel veri adrese yazılmaz
$personal = array_filter($bySlug, function ($f) {
    return preg_match('/email|phone|customer|identity/', json_encode($f['http_config']['query_template'])) && $f['slug'] !== 'opc_customer_lookup';
});
$lookup = $bySlug['opc_customer_lookup'];
check('kişisel veri taşıyan fonksiyonlar POST', !$personal && !array_filter(['opc_order_status', 'opc_customer_lookup', 'opc_cart_recover', 'opc_order_preview', 'opc_order_confirm'], function ($slug) use ($bySlug) {
    return $bySlug[$slug]['http_config']['method'] !== 'POST' || empty($bySlug[$slug]['http_config']['body_template']);
}) && array_keys($lookup['http_config']['query_template']) === ['route', 'action'], implode(', ', array_keys($personal)));

// ---- müşteri sorgusu: kimlik sunucudan gelir, yapay zeka telefon ya da e-posta veremez
$identity = $lookup['http_config']['body_template'];
check('müşteri sorgusu kimliği sunucudan alır', $identity === ['identity_channel' => '{{user.channel}}', 'identity_phone' => '{{user.phone}}']);
check('müşteri sorgusunda yapay zekanın yazdığı değer yok', strpos(json_encode($lookup['http_config']), '{{arg.') === false
    && !array_intersect(['phone', 'email'], array_keys($lookup['parameters']['properties'])));

// ---- telefon eşleştirme
require $root . '/src/oc3/upload/system/library/dowaba_ai/phone.php';
$cases = [  // [WhatsApp numarası, mağazadaki yazım, ülke, eşleşmeli mi]
    ['905321112233', '0532 111 22 33', 'TR', true],
    ['905321112233', '532-111-22-33', 'TR', true],
    ['905321112233', '+90 (532) 111 22 33', 'TR', true],
    ['905321112233', '0090 532 111 22 33', 'TR', true],
    ['905321112233', '905321112233', 'TR', true],
    ['+90 532 111 22 33', '05321112233', 'tr', true],
    ['33612345678', '+33 (0)6 12 34 56 78', 'FR', true],
    ['33612345678', '06.12.34.56.78', 'FR', true],
    ['390612345678', '06 1234 5678', 'IT', true],
    ['12025550123', '(202) 555-0123', 'US', true],
    ['905321112233', '+90 0532 111 22 33', 'TR', false], // ülke kodlu yazımda tek biçim: fazladan 0 atılmaz
    ['905321112233', '0090 0532 111 22 33', 'TR', false],
    ['905321112233', '+5321112233', 'TR', false],        // + ile yazılana ülke kodu eklenmez
    ['905321112233', '+90 532 111 22 33', '', true],     // ülke bilinmese de ülke kodlu yazım eşleşir
    ['905321112233', '0532 111 22 33', '', false],       // ülke bilinmiyorsa yerel yazım tahmin edilmez
    ['905321112233', '0532 111 22 33', 'FR', false],     // aynı haneler, başka ülke
    ['15321112233', '0532 111 22 33', 'TR', false],
    ['905321112233', '0532 111 22 34', 'TR', false],
    ['905321112233', '111 22 33', 'TR', false],          // yalnız son haneler
    ['905321112233', '', 'TR', false],
    ['905321112233', 'yok', 'TR', false],
    ['1112233', '1112233', 'TR', false],                 // kimlik için çok kısa
    ['905321234567', '0532 123 45 67', 'TR', true],
    ['905321234567', '532-123-45-67', 'TR', true],
    ['905321234567', '905321234567', 'TR', true],
    ['905321234567', '+90 (532) 123 45 67', 'TR', true],
    ['905321234567', '(+90) 532 123 45 67', 'TR', true],
    ['905321234567', '0090 532 123 45 67', 'TR', true],
    ['905321234567', '+90 532 123 45 67', 'DE', true],
    ['+90 532 123 45 67', '0532 123 45 67', 'tr', true],
    ['447911123456', '+44 (0)7911 123456', 'GB', true],
    ['390612345678', '06 12345678', 'IT', true],
    ['393311234567', '331 1234567', 'IT', true],
    ['393931234567', '393 1234567', 'IT', true],
    ['393311234567', '393311234567', 'IT', true],
    ['3903311234567', '+39 (0)331 1234567', 'TR', true],
    ['2250712345678', '07 12 34 56 78', 'CI', true],
    ['2250712345678', '+225 (0)7 12 34 56 78', 'CI', true],
    ['225712345678', '+225 (0)7 12 34 56 78', 'CI', false],
    ['2290197123456', '01 97 12 34 56', 'BJ', true],
    ['3780549881234', '0549 881234', 'SM', true],
    ['242061234567', '06 123 4567', 'CG', true],
    ['43151234', '01 51234', 'AT', true], // en kısa numaralar
    ['43151234', '+43 1 51234', 'AT', true],
    // Sabit hat 0331 1234567 ile cep telefonu 331 1234567 iki ayrı kişinindir.
    ['393311234567', '0331 1234567', 'IT', false],
    ['393311234567', '(0)331 1234567', 'IT', false],
    ['393311234567', '+39 (0)331 1234567', 'IT', false],
    ['393311234567', '0039 (0)331 1234567', 'TR', false],
    ['393311234567', '00 39 (0)331 1234567', 'DE', false],
    ['393906123456', '39 06 123456', 'IT', false],
    ['225712345678', '07 12 34 56 78', 'CI', false],
    ['24261234567', '06 123 4567', 'CG', false],
    // İki anlam: ülke koduyla Düsseldorf ya da sıfırsız Emden (04921).
    ['494921123456', '04921 123456', 'DE', true],
    ['4921123456', '4921 123456', 'DE', false],
    ['49211234567', '4921 1234567', 'DE', false],
    ['4949211234567', '49 211 234567', 'DE', false],
    ['491701234567', '491 701234567', 'DE', false],
    ['491701234567', '+491701234567', 'DE', true],
    ['46468123456', '46 8 123456', 'SE', false],
    ['436641234567', '0664 1234567', 'AT', true],
    ['434352234567', '43 5223 4567', 'AT', false],
    ['6262212345678', '62 21 2345678', 'ID', false],
    ['358358223456', '358 2 23456', 'FI', false],
    ['358401234567', '040 1234567', 'FI', true],
    ['35235223456', '352 23456', 'LU', false],
    ['95951234567', '95 1 234567', 'MM', false],
    // 001 ve 009 çıkış kodudur: arkalarından Singapur (65) gelir.
    ['16592345678', '001 65 9234 5678', 'SG', false],
    ['96597123456', '009 65 9712 3456', 'NG', false],
    ['12498912345', '0012 49 89 12345', 'BO', false],
    ['116592345678', '0011 65 9234 5678', 'AU', false],
    ['6592345678', '9234 5678', 'SG', true],
    // Dahili numara, numaranın parçası değildir.
    ['48664123456', '48 664 12 34 wew. 56', 'PL', false],
    ['48664123456', '48 664 12 34 #56', 'PL', false],
    ['48664123456', "48 664 12 34 \u{FF03}56", 'PL', false],
    ['48664123456', '48 664 12 34 / 56', 'PL', false],
    ['48664123456', '48 664 12 34 (56)', 'PL', false],
    ['48664123456', '48 664 12 34 - 56', 'PL', false],
    ['48664123456', "48 664 12 34\n56", 'PL', false],
    ['905321234567', '0532 - 123 45 67', 'TR', true],
    ['905321234567', '0532 123 - 45 67', 'TR', true],
    ['15551234567', '(555) 123 - 4567', 'US', true],
    ['905321234567', '0532 - 123 - 45 - 67', 'TR', true],
    ['34612345678', '+34 612 - 345 - 678', 'ES', true],
    ['905321234567', "0532 123 45 67\n", 'TR', true],
    ['905321234567', '0090 (0)532 123 45 67', 'DE', true],
    ['905321234567', '0532 1(0)2 34 567', 'TR', false], // bu sıfır çevrilen bir rakamdır
    ['5321234567', 'WhatsApp+ 532 123 45 67', 'TR', false],
    ['15123456789', 'Tel + SMS: 1512 3456789', 'DE', false],
    ['5351234567', 'SMS + WhatsApp: 535 123 45 67', 'TR', false],
    ['442079460958', '+44 (0)20 7946 0958', 'IT', true],
    ['442079460958', '00 44 (0)20 7946 0958', 'GB', true],
    ['494921123456', '(0)4921 123456', 'DE', true],
    ['905321234567', 'Tel: +90 532 123 45 67', 'DE', true],
    // Başka yazıların rakamları: atılsalar geriye başka bir numara kalırdı.
    ['79111234567', "\u{FF0B}\u{FF14}\u{FF14} 7911 1234567", 'GB', false],
    ['79111234567', "+\u{0664}\u{0664} 7911 1234567", 'GB', false],
    ['393311234567', "\u{FF10}331 1234567", 'IT', false],
    ['905321234567', "0532 1\u{FF15}23 45 67", 'TR', false],
    ['48664123456', '48 664 12 34: 56', 'PL', false],
    ['49211234567', '0211/234567', 'DE', true],
    ['905321234567', "0532\u{00A0}123\u{2013}45.67", 'TR', true],
    ['48664123456', 'Tel: 664 123 456', 'PL', true],
    ['85268251234', "\u{FF0B}682 51234", 'HK', false],
    ['905321234567', "\u{FF0B}90 532 123 45 67", 'DE', true],
    ['33612345678', '33612345678', 'FR', true],
    ['33612345678', '06 12 34 56 78', 'FR', true],
    ['13055550123', '1 305 555 0123', 'US', true],
    ['13055550123', '(305) 555-0123', 'US', true],
    ['905321234567', "\u{200E}+90 532 123 45 67", 'DE', true], // telefondan kopyalanmış
    ['905352345678', "\u{200E}+53 5 234 5678", 'TR', false],
    ['905321234567', '0533 123 45 67', 'TR', false],
    ['905321234567', '0532 123 45 67', 'DE', false], // aynı haneler, başka ülke
    ['905321234567', '0532 123 45 67', '', false], // ülke bilinmiyorsa tahmin yok
    ['905321234567', '0090 532 123 45 67', '', false], // 00 her ülkede çıkış kodu değildir
    ['905321234567', '0532 123 45 67', 'XX', false],
    ['905321234567', '1234567', 'TR', false], // yalnız son haneler aynı
    ['905321234567', '+1 905 321 23 45 67', 'TR', false],
    ['1234567', '1234567', 'TR', false], // kimlik için çok kısa
    ['1234567', '+1234567', 'TR', false],
    ['905321234567', '', 'TR', false],
    ['', '', 'TR', false],
];
$wrong = array_filter($cases, function ($case) {
    return DowabaPhone::matches($case[0], $case[1], DowabaPhone::callPrefix($case[2])) !== $case[3];
});
check('telefon eşleştirme', !$wrong, json_encode(array_values($wrong), JSON_UNESCAPED_UNICODE));

// ---- adres hesap sahibinin kendisine mi ait? (hediye adresinin ülkesi sayılmaz)
$wrong = array_filter([
    ['AyşeYılmaz', 'AYŞE YILMAZ', true],
    ['Işıl İnci', 'ışıl inci', true],
    ['MariaRossi', 'LucaBianchi', false],
    ['-', '-', false],
    ['', '', false],
], function ($case) {
    return DowabaPhone::isSameName($case[0], $case[1]) !== $case[2];
});
check('adresteki ad hesap sahibinin adı mı', !$wrong, json_encode(array_values($wrong), JSON_UNESCAPED_UNICODE));
check('arama kodları', array_map(['DowabaPhone', 'callPrefix'], ['TR', 'GB', 'CA', 'KZ', 'XX', '']) === [90, 44, 1, 7, 0, 0]);
$listed = explode(' ', implode(' ', DowabaPhone::COUNTRIES));
check('her ülke bir kez', count($listed) === count(array_unique($listed)));

// ---- anahtar ve adres denetimi (sahte veritabanı ve ayarlarla)
if (!defined('DB_PREFIX')) define('DB_PREFIX', 'oc_');
require $root . '/src/oc3/upload/system/library/dowaba_ai/auth.php';

/** OpenCart'ın kullandığımız nesnelerinin yerine geçer. */
class FakeStore {
    public $server = ['REMOTE_ADDR' => '203.0.113.5'];
    public $get = [];
    public $settings = [];
    public $queries = [];
    public $num_rows = 1;
    public function __construct(array $settings, array $server = [], array $get = []) {
        $this->settings = $settings;
        $this->server = $server + $this->server;
        $this->get = $get;
    }
    public function get($name) { return in_array($name, ['config', 'request', 'db'], true) ? ($name === 'config' ? new FakeConfig($this->settings) : $this) : null; }
    public function query($sql) { $this->queries[] = $sql; return $this; }
    public function escape($value) { return addslashes($value); }
}
class FakeConfig {
    private $settings;
    public function __construct(array $settings) { $this->settings = $settings; }
    public function get($key) { return $this->settings[$key] ?? null; }
}

$key = 'opc_' . str_repeat('ab', 32);
$on = ['module_dowaba_ai_status' => 1, 'module_dowaba_ai_api_key_hash' => hash('sha256', $key)];
$status = function (array $server, array $get = [], array $settings = []) use ($on) {
    return DowabaAuth::verify(new FakeStore($settings + $on, $server, $get))['status'];
};
$wrong = 'opc_' . str_repeat('00', 32);
check('anahtar Authorization başlığında', $status(['HTTP_AUTHORIZATION' => 'Bearer ' . $key]) === 200);
check('anahtar X-Dowaba-Key başlığında', $status(['HTTP_X_DOWABA_KEY' => $key]) === 200);
check('Bearer olmayan Authorization varken X-Dowaba-Key okunur', $status(['HTTP_AUTHORIZATION' => 'Basic YTpi', 'HTTP_X_DOWABA_KEY' => $key]) === 200);
check('önce Authorization okunur', $status(['HTTP_AUTHORIZATION' => 'Bearer ' . $wrong, 'HTTP_X_DOWABA_KEY' => $key]) === 401);
check('eski manifestin adresteki anahtarı', $status([], ['token' => $key]) === 200 && $status(['HTTP_X_DOWABA_KEY' => $wrong], ['token' => $key]) === 401);
check('anahtarsız, dizi ve yanlış anahtar 401', $status([]) === 401 && $status([], ['token' => [$key]]) === 401 && $status([], ['api_key' => $key]) === 401 && $status([], ['token' => $wrong]) === 401);
$closed = [['module_dowaba_ai_status' => 0], ['module_dowaba_ai_api_key_hash' => '']];
check('kapalı ya da anahtarsız eklenti: 503 ve kayıt yok', !array_filter($closed, function ($settings) use ($on, $key) {
    $result = DowabaAuth::verify(new FakeStore($settings + $on, ['HTTP_X_DOWABA_KEY' => $key]));
    return $result['status'] !== 503 || $result['log'];
}));

$cases = [  // [bağlantının adresi, liste, izinli mi]
    ['203.0.113.5', '203.0.113.5', true], ['203.0.113.5', ' 198.51.100.1 , 203.0.113.5 ', true], ['203.0.113.5', '203.0.113.50', false],
    ['2a01:4f8:2b02:2d5::2', '2A01:04F8:2B02:02D5:0000:0000:0000:0002', true], ['2a01:4f8:2b02:2d5::2', '2a01:4f8:2b02:2d5:0:0:0:3', false],
    ['::ffff:203.0.113.5', '203.0.113.5', true], ['203.0.113.5', 'yanlış', false], ['', '203.0.113.5', false],
];
$bad = array_filter($cases, function ($case) use ($status, $key) {
    return $status(['REMOTE_ADDR' => $case[0], 'HTTP_X_DOWABA_KEY' => $key], [], ['module_dowaba_ai_ip_whitelist' => $case[1]]) !== ($case[2] ? 200 : 403);
});
check('izinli adres listesi', !$bad, json_encode(array_values($bad)));

$writes = function ($last) use ($on, $key) {
    $store = new FakeStore([DowabaAuth::LAST_USED => $last] + $on, ['HTTP_X_DOWABA_KEY' => $key]);
    DowabaAuth::verify($store);
    return count(preg_grep('/^UPDATE/', $store->queries));
};
check('son istek zamanı en çok dakikada bir yazılır', $writes('') === 1 && $writes(date('Y-m-d H:i:s', time() - 5)) === 0 && $writes(date('Y-m-d H:i:s', time() - 61)) === 1);

// ---- mağaza sayfası metni: OpenCart ilk 4 baytlık karakterde (emoji) metni keser ve Markdown'ı çevirmez
foreach (['MARKETPLACE_LISTING_EN.md', 'MARKETPLACE_LISTING.md'] as $file) {
    $source = file_get_contents("$root/marketing/$file");
    if (!preg_match_all('/^```text\n(.*?)^```/msu', $source, $blocks)) {
        check("$file: yapıştırılacak metin bölümü var", false);
        continue;
    }
    $text = implode("\n", $blocks[1]);
    check("$file: 4 baytlık karakter yok", !preg_match('/[\x{10000}-\x{10FFFF}]/u', $text));
    check("$file: Markdown işareti yok", !preg_match('/^\s*#|\*\*|^---|^\|/mu', $text));
}

// ---- mağaza ekranı
$store = new class([]) extends FakeStore {
    public function get($name) {
        if (in_array($name, ['config', 'request', 'db'], true)) return $this;
        return $this->settings[$name] ?? null;
    }
    public function set($key, $value) { $this->settings[$key] = $value; }
};
$store->set('config_url', 'http://shop.example/store/');
$store->server += ['HTTP_HOST' => 'other.example', 'HTTP_X_FORWARDED_HOST' => 'other.example', 'HTTP_X_FORWARDED_PROTO' => 'https'];
check('mağaza adresi yalnız ayardan gelir', DowabaStoreUrl::base($store) === 'https://shop.example/store');
$standard = DowabaManifestFunctions::manifest(DowabaStoreUrl::base($store), $store);
$screen = DowabaScreen::manifestForScreen($store);
check('elle bağlantıda bearer, ekranda X-Dowaba-Key', $standard['connection']['auth_type'] === 'bearer'
    && $standard['functions'] === $screen['functions'] && $screen['connection']['auth_type'] === 'api_key'
    && $screen['connection']['auth_header'] === 'X-Dowaba-Key' && $screen['connection']['base_url'] === 'https://shop.example/store/index.php');
DowabaRegistration::init($store);
$secret = DowabaRegistration::begin();
$nonce = bin2hex(random_bytes(32));
$raw = DowabaRegistration::setting();
check('kayıt şifreli', DowabaRegistration::exists() && strpos(base64_decode($raw), $secret) === false && DowabaRegistration::current() === []);
check('kayıt kanıtı', DowabaRegistration::proof($nonce) === hash_hmac('sha256', 'dowaba-store-proof|' . $nonce, $secret));
check('geçersiz soru reddedilir', !array_filter([null, [], 1, str_repeat('x', 64), $nonce . "\n", substr($nonce, 1)], ['DowabaRegistration', 'proof']));
$changed = base64_decode($raw);
$changed[34] = $changed[34] ^ chr(1);
DowabaRegistration::restore(base64_encode($changed));
check('değiştirilmiş kayıt açılmaz', DowabaRegistration::proof($nonce) === null);
DowabaRegistration::restore($raw);
DowabaRegistration::update(['proof_until' => time() - 1]);
check('süresi dolan kayıt kanıtı kapanır', DowabaRegistration::proof($nonce) === null);
DowabaRegistration::restore($raw);
DowabaRegistration::finish('install', 'sent');
check('kayıt bittiğinde kanıt kapanır', DowabaRegistration::proof($nonce) === null && DowabaRegistration::current()['secret'] === $secret);
$store->set('config_ssl', 'https://new.example/');
check('kopya mağaza eski kaydı kullanamaz', DowabaRegistration::otherAddress() === 'https://shop.example/store' && !DowabaRegistration::current());
DowabaRegistration::restore();
check('kayıt temizlenir', !DowabaRegistration::exists());
$private = ['manager_token' => $secret, 'secret' => $secret, 'api_key' => $secret, 'iframe_token' => $secret];
$filtered = DowabaScreen::pick($private + [
    'reply' => $private, 'images' => $private, 'state' => ['account' => $private, 'credit' => $private + ['balance' => 4]],
    'estimators' => ['TRY' => ['models' => [$private + ['replies_per_unit' => 7]]]],
], DowabaScreen::PUBLIC_PARTS);
check('tarayıcıya iç içe bile olsa sır çıkmaz', strpos(json_encode($filtered), $secret) === false
    && $filtered['state']['credit']['balance'] === 4 && $filtered['estimators']['TRY']['models'][0]['replies_per_unit'] === 7);
check('404 ve geçersiz sunucu yanıtı', DowabaClient::read(404, 'Not Found') === ['error' => 'not_available']
    && DowabaClient::read(401, '{"error":"unknown_install","secret":"x"}') === ['error' => 'unknown_install']
    && DowabaClient::read(500, '{"stage":"ready"}') === ['error' => 'unavailable']
    && DowabaClient::read(200, '<html>') === ['error' => 'unavailable']
    && DowabaClient::read(200, '{"stage":"ready"}') === ['stage' => 'ready']);
$pay = ['provider' => 'paytr', 'amount_try' => 100];
check('yalnız sağlayıcıya ait tam tutar', DowabaScreen::cleanInput('credit-checkout', $pay + ['amount_usd' => 10, 'owner' => true, 'buyer_ip' => '1.2.3.4']) === $pay
    && DowabaScreen::cleanInput('credit-checkout', ['provider' => 'stripe', 'amount_usd' => 1.5]) === ['provider' => 'stripe']
    && DowabaScreen::cleanInput('credit-status', ['provider' => 'other', 'order_id' => '../x']) === []);
check('yalnız genel IP adresi', DowabaScreen::publicIp('8.8.8.8') && DowabaScreen::publicIp('2606:4700:4700::1111')
    && !array_filter(['', '127.0.0.1', '10.0.0.1', '100.64.1.1', '192.168.0.2', '203.0.113.5', '::1', '::ffff:127.0.0.1', 'fc00::1', '2001:db8::1'], ['DowabaScreen', 'publicIp']));
foreach ([$en, $tr] as $dictionary) {
    $lang = new FakeConfig($dictionary);
    $texts = DowabaScreenTexts::all($lang);
    check('ekran dili ve ödeme metinleri', $texts['buy_credit'] === $dictionary['text_buy_credit']
        && $texts['errors']['invalid_amount'] === $dictionary['error_screen_invalid_amount']
        && !array_diff(['credit_paid', 'credit_failed', 'credit_amount', 'credit_custom', 'credit_est_replies', 'credit_pay_paytr', 'credit_pay_stripe'], array_keys($texts)));
}
exit($failed ? 1 : 0);
