<?php
/**
 * Tests that need no Magento: php -n test/unit_test.php
 */
declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(function ($no, $message, $file, $line) {
    throw new ErrorException($message, 0, $no, $file, $line);
});
$module = dirname(__DIR__) . '/src/Dowaba/AiConnector';
foreach (['Phone', 'CustomerIdentity', 'Manifest', 'Auth', 'MissingEmail', 'ConnectPage'] as $class) {
    require "$module/Model/$class.php";
}

$passed = 0;
$failed = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    $condition ? $passed++ : $failed++;
    if (!$condition) {
        echo "  FAIL $name $detail\n";
    }
}

// ---------------------------------------------------------------- phone numbers
$phone = new Dowaba\AiConnector\Model\Phone();
$cases = [
    // WhatsApp number, number in the shop, country of the address, same person?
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
    // The landline 0331 1234567 and the mobile phone 331 1234567 belong to two people.
    ['393311234567', '0331 1234567', 'IT', false],
    ['393311234567', '(0)331 1234567', 'IT', false],
    ['393311234567', '+39 (0)331 1234567', 'IT', false],
    ['393311234567', '0039 (0)331 1234567', 'TR', false],
    ['393311234567', '00 39 (0)331 1234567', 'DE', false],
    ['393906123456', '39 06 123456', 'IT', false],
    // Two meanings: Düsseldorf with the country code, or Emden (04921) without its zero.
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
    // 001 and 009 are exit codes: after them comes Singapore (65).
    ['16592345678', '001 65 9234 5678', 'SG', false],
    ['96597123456', '009 65 9712 3456', 'NG', false],
    ['12498912345', '0012 49 89 12345', 'BO', false],
    ['6592345678', '9234 5678', 'SG', true],
    // An extension is not a part of the number.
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
    ['905321234567', '0532 1(0)2 34 567', 'TR', false], // this zero is a dialled digit
    ['5321234567', 'WhatsApp+ 532 123 45 67', 'TR', false],
    ['15123456789', 'Tel + SMS: 1512 3456789', 'DE', false],
    ['5351234567', 'SMS + WhatsApp: 535 123 45 67', 'TR', false],
    ['442079460958', '+44 (0)20 7946 0958', 'IT', true],
    ['442079460958', '00 44 (0)20 7946 0958', 'GB', true],
    ['494921123456', '(0)4921 123456', 'DE', true],
    ['905321234567', 'Tel: +90 532 123 45 67', 'DE', true],
    // Digits of other scripts: without them another number would remain.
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
    ['905321234567', "\u{200E}+90 532 123 45 67", 'DE', true],  // copied from a phone
    ['905352345678', "\u{200E}+53 5 234 5678", 'TR', false],
    ['905321234567', '0533 123 45 67', 'TR', false],
    ['905321234567', '0532 123 45 67', 'DE', false],   // the same digits in another country
    ['905321234567', '0532 123 45 67', '', false],     // unknown country: nothing is guessed
    ['905321234567', '0532 123 45 67', 'XX', false],
    ['905321234567', '1234567', 'TR', false],          // only the last digits are the same
    ['905321234567', '+1 905 321 23 45 67', 'TR', false],
    ['1234567', '1234567', 'TR', false],               // too short for a proof
    ['905321234567', '', 'TR', false],
    ['', '', 'TR', false],
];
foreach ($cases as [$verified, $stored, $country, $expected]) {
    check("phone $verified / $stored / $country", $phone->matches($verified, $stored, $country) === $expected);
}

// ---------------------------------------------------------------- who writes now?
$identity = (new ReflectionClass(Dowaba\AiConnector\Model\CustomerIdentity::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($identity, 'phone'))->setValue($identity, $phone);
$cases = [
    [['identity_channel' => 'whatsapp', 'identity_phone' => '905321234567'], '905321234567'],
    [['identity_channel' => 'whatsapp', 'identity_phone' => '+90 532 123 45 67'], '905321234567'],
    [['identity_channel' => 'whatsapp', 'identity_phone' => 905321234567], '905321234567'],
    [['identity_channel' => 'whatsapp', 'identity_phone' => '1234567'], ''],
    [['identity_channel' => 'whatsapp'], ''],
    [['identity_channel' => 'voice', 'identity_phone' => '905321234567'], ''],
    [['identity_channel' => true, 'identity_phone' => '905321234567'], ''],
    [['identity_channel' => 'whatsapp', 'identity_phone' => ['905321234567']], ''],
    [['phone' => '905321234567', 'email' => 'a@example.com'], ''],
    [[], ''],
];
foreach ($cases as [$body, $expected]) {
    check('verifiedPhone ' . json_encode($body), $identity->verifiedPhone($body) === $expected);
}
$cases = [
    ['AyşeYılmaz', 'AYŞE YILMAZ', true], ['İpekIşık', 'ipek ışık', true], ['ANNA SMITH', 'Anna Smith', true],
    ['Ali Veli', 'Fatma Kaya', false], ['Ali', 'Ali Veli', false], ['--', '--', false], ['', '', false],
];
foreach ($cases as [$a, $b, $expected]) {
    check("isSameName $a / $b", $identity->isSameName($a, $b) === $expected);
}

// ---------------------------------------------------------------- manifest
$manifest = (new Dowaba\AiConnector\Model\Manifest())->build('https://shop.example/', 'Test');
$functions = array_column($manifest['functions'], null, 'slug');
$http = array_column($manifest['functions'], 'http_config', 'slug');
check('10 functions', count($functions) === 10);

$schemaErrors = [];
$walk = function (array $schema, string $path) use (&$walk, &$schemaErrors) {
    // One array without items or one object without properties makes Gemini refuse the whole function list.
    if (($schema['type'] === 'array' && empty($schema['items'])) || ($schema['type'] === 'object' && empty($schema['properties']))) {
        $schemaErrors[] = $path;
    }
    foreach ($schema['properties'] ?? [] as $name => $child) {
        $walk($child, "$path.$name");
    }
    if (!empty($schema['items'])) {
        $walk($schema['items'], $path . '[]');
    }
};
$actions = file_get_contents("$module/Controller/Api/Index.php");
foreach ($functions as $slug => $function) {
    $walk($function['parameters'], $slug);
    $config = $http[$slug];
    check("$slug: key only in the header", $config['headers'] === ['X-Dowaba-Key' => '{{connection.credentials.token}}']
        && !str_contains(json_encode([$config['url_template'], $config['query_template'], $config['body_template'] ?? []]), 'credentials'));
    check("$slug: nothing personal in the address", !preg_match('/email|phone|customer_id|identity|user\.|arg\.order_id/', json_encode([$config['url_template'], $config['query_template']])));
    check("$slug: action exists", str_contains($actions, "'{$config['query_template']['action']}'"));
}
check('schemas', !$schemaErrors, implode(', ', $schemaErrors));

$identityFields = ['identity_channel' => '{{user.channel}}', 'identity_phone' => '{{user.phone}}'];
foreach (['mgm_customer_lookup', 'mgm_cart_recover'] as $slug) {
    check("$slug: identity comes from DoWaba", $http[$slug]['method'] === 'POST' && $http[$slug]['body_template'] === $identityFields);
    check("$slug: the AI cannot send a phone number or an e-mail address", array_keys($functions[$slug]['parameters']['properties']) === ['reason']);
}
check('order status needs number and e-mail', $http['mgm_order_status']['method'] === 'POST'
    && $http['mgm_order_status']['body_template'] === ['id' => '{{arg.order_id}}', 'email' => '{{arg.email}}']
    && $functions['mgm_order_status']['parameters']['required'] === ['order_id', 'email']);
foreach (['order', 'customer_lookup', 'cart_recover', 'order_preview'] as $action) {
    check("$action reads a person only from the body", preg_match("/^        '$action' .*'personal' => true\],$/m", $actions) === 1);
}
// ---------------------------------------------------------------- list of allowed addresses
$list = '116.202.235.124, 2a01:4f8:2b02:2d5::2 ,, text';
foreach ([
    '116.202.235.124' => true, '::ffff:116.202.235.124' => true, '::FFFF:74CA:EB7C' => true,
    '2a01:4f8:2b02:2d5::2' => true, '2A01:04F8:2B02:02D5:0:0:0:2' => true,
    '116.202.235.12' => false, '2a01:4f8:2b02:2d5::22' => false, '::116.202.235.124' => false, 'text' => false, '' => false,
] as $ip => $expected) {
    check("allowed address $ip", Dowaba\AiConnector\Model\Auth::isInList((string) $ip, $list) === $expected);
}
check('mapped address in the list', Dowaba\AiConnector\Model\Auth::isInList('10.0.0.1', '::ffff:10.0.0.1'));
check('list without an address', !Dowaba\AiConnector\Model\Auth::isInList('', ' , '));

// ---------------------------------------------------------------- customers without an e-mail address
$first = Dowaba\AiConnector\Model\MissingEmail::create();
check('two placeholders are different', $first !== Dowaba\AiConnector\Model\MissingEmail::create());
foreach ([
    $first => true, strtoupper($first) => true, 'guest@dowaba.local' => true, 'Guest@Dowaba.Local' => true,
    'ayse@example.com' => false, "$first.example.com" => false, 'no-email.invalid@example.com' => false, 'ayse@dowaba.local' => false, '' => false,
] as $email => $expected) {
    check("placeholder $email", Dowaba\AiConnector\Model\MissingEmail::is((string) $email) === $expected);
}

// ---------------------------------------------------------------- orders
$confirmFields = array_keys($functions['mgm_order_confirm']['parameters']['properties']);
check('order confirm: every argument is sent', !array_diff($confirmFields, array_keys($http['mgm_order_confirm']['body_template'])));
preg_match('/foreach \(\[(.+)\] as \$field\)/', file_get_contents("$module/Model/OrderBuilder.php"), $fields);
$customerFields = array_keys($functions['mgm_order_preview']['parameters']['properties']['customer']['properties']);
check('order preview: the module reads the fields of the manifest', $fields[1] === "'" . implode("', '", $customerFields) . "'", $fields[1]);

// ---------------------------------------------------------------- settings page
foreach (['shop.com' => true, 'www.shop.com.tr' => true, 'SHOP.COM.' => true, '8.8.8.8' => true, '[2a01:4f8::2]' => true, 'mylocal.com' => true,
    'xn--maaza-m1a.com' => true, 'mağaza.рф' => true, '127.1' => false, '0177.0.0.1' => false, 'localhost.localdomain' => false, 'shop.home.arpa' => false,
    'localhost' => false, 'shop' => false, 'shop.local' => false, 'SHOP.LOCAL.' => false, 'shop.test' => false, 'shop.localhost' => false,
    '127.0.0.1' => false, '192.168.1.5' => false, '10.0.0.4' => false, '[::1]' => false, '[fd00::1]' => false, '' => false] as $host => $expected) {
    check("public address $host", Dowaba\AiConnector\Model\ConnectPage::isPublic((string) $host) === $expected);
}
$turkish = [];
foreach (file("$module/i18n/tr_TR.csv", FILE_IGNORE_NEW_LINES) as $line) {
    [$english, $turkish[$english]] = str_getcsv($line, ',', '"', '');
}
$screen = ['view/adminhtml/templates/settings.phtml', 'Model/StoreUrl.php', 'Model/ConnectPage.php', ...array_map(
    fn(string $file): string => substr($file, strlen("$module/")),
    glob("$module/Controller/Adminhtml/Settings/*.php")
)];
foreach ($screen as $file) {
    preg_match_all("/__\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents("$module/$file"), $texts);
    foreach ($texts[1] as $english) {
        check('Turkish text for: ' . $english, ($turkish[stripslashes($english)] ?? '') !== '');
    }
}

$version = json_decode(file_get_contents("$module/composer.json"), true)['version'];
check('one version everywhere', $manifest['plugin_version'] === $version
    && str_contains(file_get_contents("$module/etc/module.xml"), "setup_version=\"$version\""));

echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
