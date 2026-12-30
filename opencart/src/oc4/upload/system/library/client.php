<?php
namespace Opencart\System\Library\Extension\DowabaAi;

final class Client {
    const SERVER = 'https://dowaba.com';
    const MAX_BYTES = 524288;

    public static function post(string $action, array $body, array $registration = [], int $seconds = 20): array {
        $server = defined('DOWABA_AI_SERVER') ? DOWABA_AI_SERVER : self::SERVER;
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'Expect:'];
        if ($registration) {
            $headers[] = 'Authorization: Bearer ' . $registration['secret'];
            $headers[] = 'X-Dowaba-Install: ' . $registration['install'];
        }

        $json = json_encode($body, JSON_UNESCAPED_SLASHES);
        if ($json === false || !function_exists('curl_init')) return ['error' => 'unavailable'];
        $text = '';
        $curl = curl_init($server . '/api/store-screen/v1/' . $action);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'DoWaba-OpenCart',
            CURLOPT_CONNECTTIMEOUT => min(5, $seconds),
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($curl, string $part) use (&$text): int {
                if (strlen($text) + strlen($part) > self::MAX_BYTES) return 0;
                $text .= $part;
                return strlen($part);
            },
        ]);
        $received = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        return $received ? self::read($status, $text) : ['error' => 'unavailable'];
    }

    public static function read(int $status, string $text): array {
        $data = json_decode($text, true);
        if (is_array($data) && isset($data['error']) && is_string($data['error']) && preg_match('/^[a-z_]{1,40}$/D', $data['error'])) {
            // Some errors carry a fresh state or a delay before retrying.
            return array_intersect_key($data, ['error' => true, 'state' => true, 'retry_after' => true]);
        }
        if ($status === 404) return ['error' => 'not_available'];
        return $status >= 200 && $status < 300 && is_array($data) && $data && !isset($data['error'])
            ? $data : ['error' => 'unavailable'];
    }
}
