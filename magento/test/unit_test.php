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
foreach (['Phone', 'CustomerIdentity', 'Manifest'] as $class) {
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
    ['393311234567', '0331 1234567', 'IT', false],    // landline of another person
    ['393311234567', '+39 (0)331 1234567', 'IT', false],
    ['393311234567', '0039 (0)331 1234567', 'TR', false],
    ['393311234567', '(0)331 1234567', 'IT', false],
    ['3903311234567', '+39 (0)331 1234567', 'TR', true],
    ['4921123456', '4921 123456', 'DE', false],       // Emden without its zero, not Düsseldorf
    ['49211234567', '4921 1234567', 'DE', false],
    ['494921123456', '4921 123456', 'DE', true],
    ['4366412345678', '4366412345678', 'AT', true],
    ['13055550123', '1 305 555 0123', 'US', true],
    ['491701234567', '491701234567', 'DE', true],
    ['33612345678', '33612345678', 'FR', true],
    ['13055550123', '(305) 555-0123', 'US', true],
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
$version = json_decode(file_get_contents("$module/composer.json"), true)['version'];
check('one version everywhere', $manifest['plugin_version'] === $version
    && str_contains(file_get_contents("$module/etc/module.xml"), "setup_version=\"$version\""));

echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
