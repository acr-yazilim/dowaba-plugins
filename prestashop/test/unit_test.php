<?php
/**
 * Fast tests without PrestaShop:  php test/unit_test.php
 */
define('_PS_VERSION_', 'test');
$classes = dirname(__DIR__) . '/src/dowaba_ai/classes';
foreach (['ApiException', 'Phone', 'StoreUrl', 'Auth', 'AuditLogger', 'OrderReader', 'Registration', 'Client', 'Screen', 'ScreenTexts'] as $class) {
    require "$classes/$class.php";
}

$failed = 0;
$passed = 0;
function check(string $name, $actual, $expected): void
{
    global $failed, $passed;
    if ($actual === $expected) {
        ++$passed;

        return;
    }
    ++$failed;
    echo "FAIL $name: " . var_export($actual, true) . ' instead of ' . var_export($expected, true) . "\n";
}

// The WhatsApp number of a person must be the stored number, in every usual way of writing it.
foreach ([
    ['33612345678', '06 12 34 56 78', 33, true],
    ['33612345678', '+33 6 12 34 56 78', 33, true],
    ['33612345678', '0033612345678', 33, true],
    ['33612345678', '+33 (0)6 12 34 56 78', 33, true],
    ['393331234567', '333 1234567', 39, true],
    ['905551234567', '0555 123 45 67', 90, true],
    ['905551234567', '5551234567', 90, true],
    ['33612345678', '0612345679', 33, false],
    ['34612345678', '0612345678', 33, false], // same digits, other country
    ['33612345678', '12345678', 33, false],   // only the end is equal
    ['33612345678', '', 33, false],
    ['', '0612345678', 33, false],
    ['5678', '5678', 33, false],
    ['905321234567', '0532 123 45 67', 90, true],
    ['905321234567', '532-123-45-67', 90, true],
    ['905321234567', '905321234567', 90, true],
    ['905321234567', '+90 (532) 123 45 67', 90, true],
    ['905321234567', '(+90) 532 123 45 67', 90, true],
    ['905321234567', '0090 532 123 45 67', 90, true],
    ['905321234567', '+90 532 123 45 67', 49, true],
    ['+90 532 123 45 67', '0532 123 45 67', 90, true],
    ['447911123456', '+44 (0)7911 123456', 44, true],
    ['390612345678', '06 12345678', 39, true],
    ['393311234567', '331 1234567', 39, true],
    ['393931234567', '393 1234567', 39, true],
    ['393311234567', '393311234567', 39, true],
    ['3903311234567', '+39 (0)331 1234567', 90, true],
    ['2250712345678', '07 12 34 56 78', 225, true],
    ['2250712345678', '+225 (0)7 12 34 56 78', 225, true],
    ['225712345678', '+225 (0)7 12 34 56 78', 225, false],
    ['2290197123456', '01 97 12 34 56', 229, true],
    ['3780549881234', '0549 881234', 378, true],
    ['242061234567', '06 123 4567', 242, true],
    ['43151234', '01 51234', 43, true], // the shortest numbers
    ['43151234', '+43 1 51234', 43, true],
    // The landline 0331 1234567 and the mobile phone 331 1234567 belong to two people.
    ['393311234567', '0331 1234567', 39, false],
    ['393311234567', '(0)331 1234567', 39, false],
    ['393311234567', '+39 (0)331 1234567', 39, false],
    ['393311234567', '0039 (0)331 1234567', 90, false],
    ['393311234567', '00 39 (0)331 1234567', 49, false],
    ['393906123456', '39 06 123456', 39, false],
    ['225712345678', '07 12 34 56 78', 225, false],
    ['24261234567', '06 123 4567', 242, false],
    // Two meanings: Düsseldorf with the country code, or Emden (04921) without its zero.
    ['494921123456', '04921 123456', 49, true],
    ['4921123456', '4921 123456', 49, false],
    ['49211234567', '4921 1234567', 49, false],
    ['4949211234567', '49 211 234567', 49, false],
    ['491701234567', '491 701234567', 49, false],
    ['491701234567', '+491701234567', 49, true],
    ['46468123456', '46 8 123456', 46, false],
    ['436641234567', '0664 1234567', 43, true],
    ['434352234567', '43 5223 4567', 43, false],
    ['6262212345678', '62 21 2345678', 62, false],
    ['358358223456', '358 2 23456', 358, false],
    ['358401234567', '040 1234567', 358, true],
    ['35235223456', '352 23456', 352, false],
    ['95951234567', '95 1 234567', 95, false],
    // 001 and 009 are exit codes: after them comes Singapore (65).
    ['16592345678', '001 65 9234 5678', 65, false],
    ['96597123456', '009 65 9712 3456', 234, false],
    ['12498912345', '0012 49 89 12345', 591, false],
    ['116592345678', '0011 65 9234 5678', 61, false],
    ['6592345678', '9234 5678', 65, true],
    // An extension is not a part of the number.
    ['48664123456', '48 664 12 34 wew. 56', 48, false],
    ['48664123456', '48 664 12 34 #56', 48, false],
    ['48664123456', "48 664 12 34 \u{FF03}56", 48, false],
    ['48664123456', '48 664 12 34 / 56', 48, false],
    ['48664123456', '48 664 12 34 (56)', 48, false],
    ['48664123456', '48 664 12 34 - 56', 48, false],
    ['48664123456', "48 664 12 34\n56", 48, false],
    ['905321234567', '0532 - 123 45 67', 90, true],
    ['905321234567', '0532 123 - 45 67', 90, true],
    ['15551234567', '(555) 123 - 4567', 1, true],
    ['905321234567', '0532 - 123 - 45 - 67', 90, true],
    ['34612345678', '+34 612 - 345 - 678', 34, true],
    ['905321234567', "0532 123 45 67\n", 90, true],
    ['905321234567', '0090 (0)532 123 45 67', 49, true],
    ['905321234567', '0532 1(0)2 34 567', 90, false], // this zero is a dialled digit
    ['5321234567', 'WhatsApp+ 532 123 45 67', 90, false],
    ['15123456789', 'Tel + SMS: 1512 3456789', 49, false],
    ['5351234567', 'SMS + WhatsApp: 535 123 45 67', 90, false],
    ['442079460958', '+44 (0)20 7946 0958', 39, true],
    ['442079460958', '00 44 (0)20 7946 0958', 44, true],
    ['494921123456', '(0)4921 123456', 49, true],
    ['905321234567', 'Tel: +90 532 123 45 67', 49, true],
    // Digits of other scripts: without them another number would remain.
    ['79111234567', "\u{FF0B}\u{FF14}\u{FF14} 7911 1234567", 44, false],
    ['79111234567', "+\u{0664}\u{0664} 7911 1234567", 44, false],
    ['393311234567', "\u{FF10}331 1234567", 39, false],
    ['905321234567', "0532 1\u{FF15}23 45 67", 90, false],
    ['48664123456', '48 664 12 34: 56', 48, false],
    ['49211234567', '0211/234567', 49, true],
    ['905321234567', "0532\u{00A0}123\u{2013}45.67", 90, true],
    ['48664123456', 'Tel: 664 123 456', 48, true],
    ['85268251234', "\u{FF0B}682 51234", 852, false],
    ['905321234567', "\u{FF0B}90 532 123 45 67", 49, true],
    ['33612345678', '33612345678', 33, true],
    ['33612345678', '06 12 34 56 78', 33, true],
    ['13055550123', '1 305 555 0123', 1, true],
    ['13055550123', '(305) 555-0123', 1, true],
    ['905321234567', "\u{200E}+90 532 123 45 67", 49, true], // copied from a phone
    ['905352345678', "\u{200E}+53 5 234 5678", 90, false],
    ['905321234567', '0533 123 45 67', 90, false],
    ['905321234567', '0532 123 45 67', 49, false], // the same digits in another country
    ['905321234567', '0532 123 45 67', 0, false], // unknown country: nothing is guessed
    ['905321234567', '0090 532 123 45 67', 0, false], // 00 is an exit code only in some countries
    ['905321234567', '1234567', 90, false], // only the last digits are the same
    // Some shops have the area code in the calling code of the country.
    ['18095551234', '809 555 1234', 1809, true],
    ['441481234567', '01481 234567', 441481, true],
    ['358181234567', '018 1234567', 35818, true],
    ['905321234567', '1234567', 90532, false],
    ['905321234567', '+1 905 321 23 45 67', 90, false],
    ['1234567', '1234567', 90, false], // too short for a proof
    ['1234567', '+1234567', 90, false],
    ['905321234567', '', 90, false],
    ['', '', 90, false],
] as $case) {
    check("phone {$case[0]} / {$case[1]}", DowabaPhone::matches($case[0], $case[1], $case[2]), $case[3]);
}

// The phone number of an address counts only when the address is in the name of the customer.
foreach ([
    ['MariaRossi', 'MariaRossi', true],
    ['MARIA Rossi', 'maria  rossi ', true],
    ['Zoé Müller', 'ZOÉ MÜLLER', true],
    ['İsmail Işık', 'ISMAIL IŞIK', true], // Turkish capital letters
    ['MariaRossi', 'LucaRossi', false],
    ['Maria', 'MariaRossi', false],
    ['', '', false],
    ['--', '--', false], // placeholder of an import
    ['.', '.', false],
    ["\u{200B}", "\u{200B}", false], // invisible character
] as $case) {
    check("same name {$case[0]} / {$case[1]}", DowabaOrderReader::isSameName($case[0], $case[1]), $case[2]);
}

foreach ([
    '' => '',
    'https://shop.example.com' => 'https://shop.example.com',
    ' https://shop.example.com/ ' => 'https://shop.example.com',
    'https://example.com/shop/' => 'https://example.com/shop',
    'shop.example.com' => null,
    'ftp://example.com' => null,
    'javascript:alert(1)' => null,
    'https://user:pass@example.com' => null,
    'https://example.com/?a=1' => null,
] as $input => $expected) {
    check("address $input", DowabaStoreUrl::cleanOverride((string) $input), $expected);
}
foreach ([
    'https://shop.example.com/index.php' => true,
    'http://localhost:8091/index.php' => false,
    'http://127.0.0.1/' => false,
    'http://192.168.1.5/' => false,
    'http://10.0.0.8/' => false,
    'http://shop.local/' => false,
    'http://shop.test/' => false,
    'http://shop/' => false,
] as $url => $expected) {
    check("public $url", DowabaStoreUrl::isPublic($url), $expected);
}

$ips = DowabaAuth::parseIps("116.202.235.124,2a01:4f8:2b02:2d5::2\n 300.1.1.1;abc");
check('valid IPs', $ips['valid'], ['116.202.235.124', '2a01:4f8:2b02:2d5::2']);
check('invalid IPs', $ips['invalid'], ['300.1.1.1', 'abc']);
check('IPv4 in list', DowabaAuth::ipInList('116.202.235.124', $ips['valid']), true);
check('IPv6 written in full', DowabaAuth::ipInList('2a01:04f8:2b02:02d5:0000:0000:0000:0002', $ips['valid']), true);
check('other IP', DowabaAuth::ipInList('116.202.235.125', $ips['valid']), false);
check('broken IP', DowabaAuth::ipInList('', $ips['valid']), false);

// The IP restriction of the module page. Only an empty field means "everybody".
class Configuration
{
    public static $values = [];

    public static function get($name)
    {
        return self::$values[$name] ?? false;
    }

    public static function updateValue($name, $value)
    {
        self::$values[$name] = $value;
    }
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . DowabaAuth::generateKey();
Configuration::updateValue('DOWABA_AI_STATUS', 1);
foreach ([
    '' => 'open',
    ' ' => 'open',
    '192.0.2.7' => 'open',
    'abc, 192.0.2.7' => 'open',
    '192.0.2.8' => 'ip_not_allowed',
    'abc' => 'ip_not_allowed',
    '300.1.1.1' => 'ip_not_allowed',
    ' , ' => 'ip_not_allowed',
] as $list => $expected) {
    Configuration::updateValue('DOWABA_AI_IP_WHITELIST', $list);
    try {
        DowabaAuth::check();
        $answer = 'open';
    } catch (DowabaApiException $e) {
        $answer = $e->getMessage();
    }
    check("IP restriction '$list'", $answer, $expected);
}

$error = new DowabaApiException(409, 'total_changed', 'Ask again.', ['new_total' => 5.5]);
check('error answer', $error->getPayload(), ['error' => 'total_changed', 'note' => 'Ask again.', 'new_total' => 5.5]);
check('error status', $error->getCode(), 409);

// The request log: a small stand-in for the database, the real one is used in shop_test.py.
define('_DB_PREFIX_', 'ps_');
function pSQL($text)
{
    return addslashes($text);
}
class Tools
{
    public static function substr($text, $start, $length)
    {
        return substr($text, $start, $length);
    }
}
class Db
{
    public static $refusedLines = 0;
    public static $counted = 0;
    public static $written = 0;

    public static function getInstance()
    {
        return new self();
    }

    public function getValue($sql)
    {
        ++self::$counted;

        return self::$refusedLines;
    }

    public function execute($sql)
    {
        self::$written += (int) (0 === strpos($sql, 'INSERT INTO `ps_dowaba_audit`'));

        return true;
    }
}
DowabaAuditLogger::write('psm_stock_check', '192.0.2.1', 200, 5);
check('normal request is logged without counting', [Db::$written, Db::$counted], [1, 0]);
Db::$refusedLines = 29;
DowabaAuditLogger::write(DowabaAuditLogger::REFUSED, '192.0.2.1', 401, 5, 'invalid_api_key');
check('refused request 30 is logged', [Db::$written, Db::$counted], [2, 1]);
Db::$refusedLines = 30;
DowabaAuditLogger::write(DowabaAuditLogger::REFUSED, '192.0.2.1', 401, 5, 'invalid_api_key');
check('refused request 31 is not logged', [Db::$written, Db::$counted], [2, 2]);
DowabaAuditLogger::write('psm_stock_check', '192.0.2.1', 200, 5);
check('normal requests are logged during an attack', Db::$written, 3);

// The log of the shop gets the kind of an error and its place. The message can contain customer data.
class PrestaShopLogger
{
    public static $lines = [];
    public static $broken = false;

    public static function addLog($message, $severity, $code = null, $objectType = null, $objectId = null)
    {
        if (self::$broken) {
            throw new RuntimeException('no database');
        }
        self::$lines[] = [$message, $severity, $objectType, $objectId];
    }
}
$error = new InvalidArgumentException('Mail to zoe@example.com failed');
DowabaAuditLogger::shopError('psm_order_status', $error);
DowabaAuditLogger::shopError('order', $error, 12);
$place = 'InvalidArgumentException (unit_test.php:' . $error->getLine() . ')';
check('shop log', PrestaShopLogger::$lines, [["DoWaba AI psm_order_status: $place", 3, null, null], ["DoWaba AI order: $place", 3, 'Cart', 12]]);
PrestaShopLogger::$broken = true;
DowabaAuditLogger::shopError('manifest', $error);
check('a broken log stops nothing', count(PrestaShopLogger::$lines), 2);

// The upgrade scripts can run while the classes of an older version are in memory (real test: upgrade_test.py).
foreach (['0.2.10' => ['DowabaSchema'], '0.3.0' => ['DowabaMenuEntry']] as $version => $newClasses) {
    preg_match_all('/\b(Dowaba\w*)::/', file_get_contents(dirname($classes) . "/upgrade/upgrade-$version.php"), $used);
    check("upgrade script $version uses no old class", array_values(array_unique($used[1])), $newClasses);
}

// Old servers must be able to read the main file: it tells them which PHP version is needed.
$main = file_get_contents(dirname($classes) . '/dowaba_ai.php');
check('main file has nothing newer than PHP 5.6', preg_match('/(public|private|protected) const|\?\?|\): \??\w+\s*\{|declare\(/', preg_replace('#/\*.*?\*/#s', '', $main)), 0);

// ---------------------------------------------------------------- screen of the module page

// The real class of PrestaShop encrypts. This one only shows that the key of the shop is needed;
// screen_test.py looks at the real value in the database.
class PhpEncryption
{
    public static $changed = '';
    private $key;

    public function __construct($key)
    {
        $this->key = md5($key . self::$changed);
    }

    public function encrypt($text)
    {
        return $this->key . base64_encode($text);
    }

    public function decrypt($text)
    {
        return 0 === strpos($text, $this->key) ? base64_decode(substr($text, 32)) : false;
    }
}
define('_NEW_COOKIE_KEY_', 'cookie key of the test');

class Shop
{
    public $domain = 'shop.example.com';
    public $domain_ssl = 'shop.example.com';

    public function getBaseURI()
    {
        return '/';
    }
}
class Context
{
    public $shop;

    public static function getContext()
    {
        static $context;
        if (!$context) {
            $context = new self();
            $context->shop = new Shop();
        }

        return $context;
    }
}
Configuration::updateValue('PS_SSL_ENABLED', 1);

// The key of the assistant is replaced without a gap: the old one works until DoWaba uses the new one.
$works = function (string $key): bool {
    Configuration::updateValue('DOWABA_AI_IP_WHITELIST', '');
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $key;
    try {
        DowabaAuth::check();

        return true;
    } catch (DowabaApiException $e) {
        return false;
    }
};
$old = DowabaAuth::generateKey();
$new = DowabaAuth::prepareKey(DowabaAuth::newKey());
check('old key works while a new one is prepared', $works($old), true);
check('prepared key works', $works($new), true);
check('old key stops when the new one was used', $works($old), false);
check('empty key never works', $works(''), false);
DowabaAuth::prepareKey(DowabaAuth::newKey());
DowabaAuth::useNextKey();
check('key stops when DoWaba confirmed the next one', $works($new), false);
$last = DowabaAuth::prepareKey(DowabaAuth::newKey());
$current = Configuration::get('DOWABA_AI_API_KEY_HASH');
Configuration::updateValue('DOWABA_AI_IP_WHITELIST', '203.0.113.9');
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $last;
try {
    DowabaAuth::check();
    check('a prepared key from a wrong address is refused', true, false);
} catch (DowabaApiException $e) {
    check('a refused request does not replace the key', Configuration::get('DOWABA_AI_API_KEY_HASH'), $current);
}
DowabaAuth::removeKeys();
check('no key works after removing them', $works($last), false);

// Address proof: only during the registration, only for a well-formed question.
$nonce = str_repeat('0123456789abcdef', 4);
Configuration::updateValue('DOWABA_AI_MANIFEST_BASE_URL', 'https://shop.example.com');
check('no proof without a registration', DowabaRegistration::proof($nonce), null);
$secret = DowabaRegistration::begin();
check('secret has 64 hexadecimal characters', preg_match('/^[0-9a-f]{64}$/D', $secret), 1);
check('proof', DowabaRegistration::proof($nonce), hash_hmac('sha256', 'dowaba-store-proof|' . $nonce, $secret));
foreach (['', 'abc', strtoupper($nonce), $nonce . "\n", $nonce . '0', [$nonce], null, 5] as $wrong) {
    check('no proof for ' . json_encode($wrong), DowabaRegistration::proof($wrong), null);
}
check('no request before the registration is finished', DowabaRegistration::current(), []);
DowabaRegistration::finish('install-1', 'fingerprint');
check('no proof after the registration', DowabaRegistration::proof($nonce), null);
check('registration', DowabaRegistration::current(), ['install' => 'install-1', 'sent' => 'fingerprint', 'secret' => $secret, 'address' => 'https://shop.example.com', 'own' => 'shop.example.com']);
DowabaRegistration::update(['proof_until' => time() - 1]);
check('no proof when the time is over', DowabaRegistration::proof($nonce), null);
Configuration::updateValue('DOWABA_AI_MANIFEST_BASE_URL', 'https://copy.example.com');
check('a copy of the shop does not speak for the shop', DowabaRegistration::current(), []);
check('a copy of the shop knows the other address', DowabaRegistration::otherAddress(), 'https://shop.example.com');
Configuration::updateValue('DOWABA_AI_MANIFEST_BASE_URL', 'https://shop.example.com');
Context::getContext()->shop->domain_ssl = 'copy.example.com';
check('a copy with the public address of the real shop does not speak for it either', DowabaRegistration::current(), []);
Context::getContext()->shop->domain_ssl = 'shop.example.com';
check('the real shop still does', DowabaRegistration::current()['install'] ?? '', 'install-1');
PhpEncryption::$changed = 'x';
check('a new cookie key ends the registration', [DowabaRegistration::current(), DowabaRegistration::otherAddress()], [[], '']);
PhpEncryption::$changed = '';
DowabaRegistration::forget();
check('forgotten', [DowabaRegistration::exists(), DowabaRegistration::current()], [false, []]);

foreach (['https://shop.example.com' => '', 'http://shop.example.com' => 'http', 'https://localhost' => 'local', 'http://192.168.1.5' => 'local'] as $address => $problem) {
    Configuration::updateValue('DOWABA_AI_MANIFEST_BASE_URL', $address);
    check("address $address", DowabaStoreUrl::problem(), $problem);
}

// Answers of the server.
foreach ([
    [200, '{"stage":"setup"}', ['stage' => 'setup']],
    [422, '{"error":"code_wrong"}', ['error' => 'code_wrong']],
    [429, '{"error":"too_many","retry_after":60}', ['error' => 'too_many', 'retry_after' => 60]],
    [404, '{"error":"not_available"}', ['error' => 'not_available']],
    [404, '<html>Not found</html>', ['error' => 'not_available']],
    [200, '<html>Proxy</html>', ['error' => 'unavailable']],
    [200, '', ['error' => 'unavailable']],
    [200, '"text"', ['error' => 'unavailable']],
    [302, '{"stage":"setup"}', ['error' => 'unavailable']],
    [500, '{"message":"SQL error"}', ['error' => 'unavailable']],
    [400, '{"error":"<b>Bad</b>"}', ['error' => 'unavailable']],
] as list($status, $text, $expected)) {
    check("answer $status $text", DowabaClient::read($status, $text), $expected);
}

// Only known requests and fields leave the browser.
check('steps of the account are only for the main administrator', DowabaScreen::OWNER_ONLY, ['register', 'start', 'verify', 'cancel']);
check('browser cannot sync or disconnect', array_intersect(['sync', 'disconnect'], array_keys(DowabaScreen::ACTIONS)), []);
$input = ['email' => ' a@example.com ', 'terms' => true, 'yurtdisi' => 1, 'ai_data' => 'true', 'owner' => true, 'manager_token' => 'x', 'locale' => 'xx', 'secret' => 's'];
check('fields of start', DowabaScreen::cleanInput('start', $input), ['email' => 'a@example.com', 'terms' => true, 'yurtdisi' => false, 'ai_data' => false, 'privacy_notice' => false]);
check('state has no fields', DowabaScreen::cleanInput('state', $input), []);
check('code with spaces', DowabaScreen::cleanInput('verify', ['code' => ' 123 456 ']), ['code' => '123456']);
check('code as a list', DowabaScreen::cleanInput('verify', ['code' => ['123456']]), []);
check('chat number', DowabaScreen::cleanInput('test', ['message' => str_repeat('a', 3000), 'conversation_id' => 'a1b2c3d4-5']), ['message' => str_repeat('a', 2000), 'conversation_id' => 'a1b2c3d4-5']);
check('wrong chat number', DowabaScreen::cleanInput('test', ['message' => 'Hello', 'conversation_id' => '../x']), ['message' => 'Hello']);
$hash = str_repeat('ab', 32);
check('documents', DowabaScreen::cleanInput('channel-link', ['channel' => 'whatsapp', 'documents' => ['terms-v1' => $hash, 'bad' => 'x', '../a' => $hash, 'list' => [$hash]]]), ['channel' => 'whatsapp', 'documents' => ['terms-v1' => $hash]]);
check('documents as text', DowabaScreen::cleanInput('channel-link', ['documents' => 'x']), ['documents' => []]);

// Only the parts of the screen reach the browser.
$allowed = ['stage' => true, 'code' => ['email' => true], 'documents' => ['*' => ['slug' => true]]];
check('filter', DowabaScreen::pick(['stage' => 'code', 'manager_token' => 'x', 'code' => ['email' => 'a***', 'number' => 1], 'documents' => [['slug' => 'a', 'x' => 1], 'text']], $allowed), ['stage' => 'code', 'code' => ['email' => 'a***'], 'documents' => [['slug' => 'a'], null]]);
check('filter: a list instead of a value', DowabaScreen::pick(['stage' => ['x' => 1], 'code' => 'x'], $allowed), ['stage' => null, 'code' => null]);

check('cookie name: one for each registration and employee', count(array_unique([DowabaScreen::cookieName('a', 1), DowabaScreen::cookieName('a', 2), DowabaScreen::cookieName('b', 1), DowabaScreen::cookieName('a', 11)])), 4);
check('cookie', DowabaScreen::cookie('dowaba_ai_1', 'a+b/c=', '/admin1/', true), 'dowaba_ai_1=a%2Bb%2Fc%3D; Max-Age=15552000; Path=/admin1/; HttpOnly; SameSite=Strict; Secure');

// Every text of the script exists, every text is used, every error code of the server has a text.
class Module
{
    public function l($text, $file)
    {
        return $text;
    }
}
$texts = DowabaScreenTexts::all(new Module());
$script = file_get_contents(dirname($classes) . '/views/js/screen.js');
preg_match_all('/\bt\.([a-z_]+)/', $script, $used);
$used = array_unique($used[1]);
check('texts that are missing', array_values(array_diff($used, array_keys($texts))), []);
check('texts that nobody uses', array_values(array_diff(array_keys($texts), $used)), []);
$codes = ['not_available', 'unknown_install', 'https_required', 'shop_unreachable', 'proof_failed', 'invalid_manifest', 'owner_required', 'manager_required', 'consent_required', 'invalid_email', 'code_sent_recently', 'code_wrong', 'code_expired', 'too_many', 'mail_failed', 'account_disabled', 'account_not_allowed', 'site_limit', 'not_connected', 'manage_in_panel', 'ai_consent_required', 'invalid_message', 'test_daily_limit', 'test_too_fast', 'assistant_no_credit', 'assistant_no_answer', 'documents_required', 'documents_changed', 'busy', 'unavailable'];
check('error codes without a text', array_values(array_diff($codes, array_keys($texts['errors']))), []);
check('script writes no HTML and loads nothing from outside', preg_match('/innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\(|dowaba\.com\/(?!w)/', $script), 0);

echo "unit: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
