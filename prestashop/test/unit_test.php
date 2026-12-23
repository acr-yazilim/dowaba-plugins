<?php
/**
 * Fast tests without PrestaShop:  php test/unit_test.php
 */
define('_PS_VERSION_', 'test');
$classes = dirname(__DIR__) . '/src/dowaba_ai/classes';
foreach (['ApiException', 'Phone', 'StoreUrl', 'Auth', 'AuditLogger', 'OrderReader'] as $class) {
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
    ['', '', 33, false],
    ['', '0612345678', 33, false],
    ['5678', '5678', 33, false],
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

    public static function addLog($message, $severity, $code, $objectType, $objectId)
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

// The upgrade script can run while the classes of version 0.2.9 are in memory (real test: upgrade_test.py).
preg_match_all('/\b(Dowaba\w*)::/', file_get_contents(dirname($classes) . '/upgrade/upgrade-0.2.10.php'), $used);
check('upgrade script uses no old class', array_values(array_unique($used[1])), ['DowabaSchema']);

echo "unit: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
