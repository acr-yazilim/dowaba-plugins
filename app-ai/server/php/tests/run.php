<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/AppAiException.php';
require_once __DIR__ . '/../src/AppAiClient.php';

use Dowaba\AppAi\AppAiClient;
use Dowaba\AppAi\AppAiException;

$assertions = 0;

function assertSameValue(mixed $expected, mixed $actual, string $label): void
{
    global $assertions;
    $assertions++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$vectorFile = __DIR__ . '/../../../test-vector.json';
$vectors = json_decode((string) file_get_contents($vectorFile), true, 512, JSON_THROW_ON_ERROR);

foreach ($vectors['vectors'] as $v) {
    $client = new AppAiClient('dwa_test', (string) $v['secret']);
    $cq = AppAiClient::canonicalQuery((array) $v['query']);
    assertSameValue((string) $v['canonical_query'], $cq, "canonicalQuery {$v['name']}");

    $headers = $client->signHeaders(
        (string) $v['method'],
        (string) $v['path'],
        (string) $v['body'],
        (array) $v['query'],
        (string) $v['timestamp'],
        (string) $v['nonce'],
    );
    assertSameValue((string) $v['expected_signature'], $headers['X-Dowaba-Signature'], "signature {$v['name']}");
    assertSameValue('dwa_test', $headers['X-Dowaba-App-Id'], "app_id header {$v['name']}");
    assertSameValue((string) $v['timestamp'], $headers['X-Dowaba-Timestamp'], "ts header {$v['name']}");
    assertSameValue((string) $v['nonce'], $headers['X-Dowaba-Nonce'], "nonce header {$v['name']}");
}

$captured = [];
$mockTransport = static function (string $method, string $url, array $headers, string $body) use (&$captured): array {
    $captured[] = compact('method', 'url', 'headers', 'body');
    if ($method === 'GET' && str_ends_with($url, '/error-case')) {
        return ['status' => 402, 'body' => '{"ok":false,"error":"credit_insufficient","message":"Yetersiz bakiye"}'];
    }
    return ['status' => 200, 'body' => '{"ok":true,"dowaba_user_id":42}'];
};

$client = new AppAiClient('dwa_demo', 'dwsk_demo_secret', 'https://dowaba.com/', $mockTransport);

$client->syncUser('u_42', ['name' => 'Ayse']);
assertSameValue('POST', $captured[0]['method'], 'syncUser method');
assertSameValue('https://dowaba.com/api/v1/app-ai/users/sync', $captured[0]['url'], 'syncUser url');
assertSameValue('{"external_user_id":"u_42","name":"Ayse"}', $captured[0]['body'], 'syncUser body');

$client->getKeys(42);
assertSameValue('GET', $captured[1]['method'], 'getKeys method');
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/keys', $captured[1]['url'], 'getKeys url');

$client->updateKey(42, 'gemini', 'AIza_example', true);
assertSameValue('PUT', $captured[2]['method'], 'updateKey method');
assertSameValue('{"provider":"gemini","api_key":"AIza_example","byo_key_declaration_accepted":true}', $captured[2]['body'], 'updateKey body');

$client->getVoiceCatalog();
assertSameValue('https://dowaba.com/api/v1/app-ai/voice/catalog', $captured[3]['url'], 'voiceCatalog url');

$client->mintVoiceSessionToken([
    'dowaba_user_id' => 42,
    'provider' => 'gemini',
    'allow_platform' => true,
    'hold_id' => 1001,
    'transcription' => true,
    'site_id' => 135,
]);
assertSameValue('https://dowaba.com/api/v1/app-ai/voice/session-token', $captured[4]['url'], 'session-token url');
assertSameValue(true, str_contains($captured[4]['body'], '"site_id":135'), 'session-token site_id');

$client->releaseConcurrency(['release_token' => 'rel_1']);
assertSameValue('https://dowaba.com/api/v1/app-ai/voice/release-concurrency', $captured[5]['url'], 'releaseConcurrency url');

$client->getCreditSummary(42);
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/credit/summary', $captured[6]['url'], 'creditSummary url');

$client->topupCredit(42, ['reference' => 'ord_1', 'amount_try' => 250]);
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/credit/topup', $captured[7]['url'], 'topupCredit url');

$client->revokeCredit(['store' => 'apple', 'transaction_key' => 'tx_1', 'reason' => 'refund']);
assertSameValue('https://dowaba.com/api/v1/app-ai/credit/revoke', $captured[8]['url'], 'revokeCredit url');

$client->holdCredit(42, ['hold_id' => 1001, 'provider' => 'gemini', 'max_seconds' => 300]);
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/credit/hold', $captured[9]['url'], 'holdCredit url');

$client->settleCredit(42, ['hold_id' => 1001, 'billable_seconds' => 120, 'provider' => 'gemini']);
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/credit/settle', $captured[10]['url'], 'settleCredit url');

$client->releaseCredit(42, 1001);
assertSameValue('https://dowaba.com/api/v1/app-ai/users/42/credit/release', $captured[11]['url'], 'releaseCredit url');

// Error propagation without leaking secret
$errClient = new AppAiClient('dwa_demo', 'dwsk_never_leak', 'https://dowaba.com', static fn () => [
    'status' => 402,
    'body' => '{"ok":false,"error":"credit_insufficient","message":"Yetersiz bakiye"}',
]);
$caught = null;
try {
    $errClient->holdCredit(42, ['hold_id' => 9, 'provider' => 'gemini']);
} catch (AppAiException $e) {
    $caught = $e;
}
assertSameValue(true, $caught instanceof AppAiException, 'throws AppAiException');
assertSameValue('credit_insufficient', $caught?->errorCode, 'exception errorCode');
assertSameValue(402, $caught?->statusCode, 'exception statusCode');
assertSameValue(false, str_contains((string) $caught?->getMessage(), 'dwsk_never_leak'), 'secret never leaked');

echo "OK ({$assertions} assertions)\n";
