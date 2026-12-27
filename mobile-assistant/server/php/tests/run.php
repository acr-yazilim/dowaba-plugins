<?php

declare(strict_types=1);

/**
 * sdk/server/php — bağımlılıksız testler. Çalıştırma: php sdk/server/php/tests/run.php
 * Ortak test vektörü: sdk/server/test-vector.json (Node, Python, Flutter ve sunucu aynı sonucu üretir).
 */

require __DIR__.'/../DowabaAssistant.php';

use Dowaba\DowabaAssistant;
use Dowaba\DowabaAssistantException;

$failed = 0;
function test(string $name, callable $fn): void
{
    global $failed;
    try {
        $fn();
        echo "  ✓ {$name}\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "  ✗ {$name}\n      ".$e->getMessage()."\n";
    }
}
function ok(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new \RuntimeException($msg);
    }
}

$vec = json_decode((string) file_get_contents(__DIR__.'/../../test-vector.json'), true);

echo "DowabaAssistant (PHP) testleri\n\n";

test('imza ortak test vektörüyle aynı', function () use ($vec) {
    $s = $vec['signature'];
    ok(DowabaAssistant::sign($s['timestamp'], $s['body'], $s['widget_secret']) === $s['expected'], 'imza farklı');
});

test('createTicket: doğru uç, başlıklar, gövde ve geçerli imza', function () {
    $seen = null;
    $client = new DowabaAssistant('dsk_test', 'gizli', 'https://dowaba.com/', function ($url, $headers, $body) use (&$seen) {
        $seen = compact('url', 'headers', 'body');

        return ['status' => 201, 'body' => '{"url":"https://dowaba.com/asistan-ekrani/abc","expires_in":120}'];
    });
    $t = $client->createTicket('u-42', ['name' => 'Ayşe', 'locale' => 'tr', 'code_challenge' => 'ch', 'email' => '']);

    ok($t === ['url' => 'https://dowaba.com/asistan-ekrani/abc', 'expires_in' => 120], 'dönüş');
    ok($seen['url'] === 'https://dowaba.com/api/assistant/tickets', 'uç: '.$seen['url']);
    ok($seen['headers']['X-Api-Key'] === 'dsk_test', 'anahtar');
    ok($seen['body'] === '{"user_id":"u-42","name":"Ayşe","locale":"tr","code_challenge":"ch"}', 'gövde: '.$seen['body']);
    $ts = (int) $seen['headers']['X-Dowaba-Timestamp'];
    ok(abs($ts - time()) <= 2, 'zaman damgası saniye cinsinden olmalı');
    ok($seen['headers']['X-Dowaba-Signature'] === hash_hmac('sha256', $ts.'.'.$seen['body'], 'gizli'), 'imza gövdeyle eşleşmeli');
    ok(!str_contains(json_encode($seen['headers']), 'gizli'), 'sır başlıklarda olmamalı');
});

test('tam sayı kullanıcı kimliği türünü korur', function () {
    $body = null;
    $client = new DowabaAssistant('k', 's', 'https://dowaba.com', function ($u, $h, $b) use (&$body) {
        $body = $b;

        return ['status' => 201, 'body' => '{"url":"https://dowaba.com/asistan-ekrani/x","expires_in":120}'];
    });
    $client->createTicket(42);
    ok($body === '{"user_id":42}', $body);
});

test('hata yanıtı kodu ve durumu taşır', function () {
    $client = new DowabaAssistant('k', 's', 'https://dowaba.com', fn () => ['status' => 403, 'body' => '{"error":"hosted_assistant_disabled"}']);
    try {
        $client->createTicket('1');
        ok(false, 'istisna bekleniyordu');
    } catch (DowabaAssistantException $e) {
        ok($e->errorCode === 'hosted_assistant_disabled' && $e->status === 403, $e->errorCode.' '.$e->status);
    }
});

test('url içermeyen başarılı yanıt reddedilir', function () {
    $client = new DowabaAssistant('k', 's', 'https://dowaba.com', fn () => ['status' => 201, 'body' => '{}']);
    try {
        $client->createTicket('1');
        ok(false, 'istisna bekleniyordu');
    } catch (DowabaAssistantException $e) {
        ok($e->errorCode === 'invalid_response', $e->errorCode);
    }
});

test('revokeSessions doğru uca gider', function () {
    $url = null;
    (new DowabaAssistant('k', 's', 'https://dowaba.com', function ($u) use (&$url) {
        $url = $u;

        return ['status' => 200, 'body' => '{"success":true}'];
    }))->revokeSessions('u-1');
    ok($url === 'https://dowaba.com/api/assistant/tickets/revoke', (string) $url);
});

test('boş anahtar ya da sır reddedilir', function () {
    foreach ([['', 's'], ['k', '']] as [$k, $s]) {
        try {
            new DowabaAssistant($k, $s);
            ok(false, 'istisna bekleniyordu');
        } catch (\InvalidArgumentException) {
        }
    }
});

echo $failed ? "\n{$failed} test başarısız\n" : "\nhepsi geçti\n";
exit($failed ? 1 : 0);
