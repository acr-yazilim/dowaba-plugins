<?php

declare(strict_types=1);

namespace Dowaba;

/**
 * Dowaba Mobil Entegrasyon Kiti — sunucu kitaplığı (PHP 8.1+, bağımlılık yok).
 *
 * Mobil uygulamanız asistanı açacağı zaman sunucunuz bu sınıfla Dowaba'dan tek kullanımlık
 * bir açılış adresi alır ve uygulamaya verir. Widget Secret yalnız imza için kullanılır;
 * ağdan geçmez. Sözleşme: https://dowaba.com/uygulama-ici-asistan
 *
 *   $dowaba = new \Dowaba\DowabaAssistant('dsk_...', getenv('DOWABA_WIDGET_SECRET'));
 *   $ticket = $dowaba->createTicket($user->id, [
 *       'name' => $user->name,
 *       'locale' => 'tr',
 *       'code_challenge' => $request->input('code_challenge'), // Dowaba mobil paketi gönderir
 *   ]);
 *   return ['url' => $ticket['url']];
 */
final class DowabaAssistant
{
    /** @var callable(string, array<string,string>, string): array{status:int, body:string} */
    private $transport;

    /**
     * @param callable|null $transport Test için: fn(string $url, array $headers, string $body): array{status:int, body:string}
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $widgetSecret,
        private readonly string $baseUrl = 'https://dowaba.com',
        ?callable $transport = null,
    ) {
        if ($apiKey === '' || $widgetSecret === '') {
            throw new \InvalidArgumentException('Dowaba: API anahtarı ve Widget Secret gerekli.');
        }
        $this->transport = $transport ?? [self::class, 'curlTransport'];
    }

    /**
     * Kullanıcı için açılış bileti üretir.
     *
     * @param array{name?:string, email?:string, locale?:string, code_challenge?:string} $options
     * @return array{url:string, expires_in:int}
     */
    public function createTicket(string|int $userId, array $options = []): array
    {
        $payload = ['user_id' => is_int($userId) ? $userId : (string) $userId];
        foreach (['name', 'email', 'locale', 'code_challenge'] as $key) {
            if (isset($options[$key]) && $options[$key] !== '') {
                $payload[$key] = (string) $options[$key];
            }
        }

        $data = $this->post('/api/assistant/tickets', $payload);
        if (!isset($data['url']) || !is_string($data['url'])) {
            throw new DowabaAssistantException('invalid_response', 0, 'Dowaba: beklenmeyen yanıt.');
        }

        return ['url' => $data['url'], 'expires_in' => (int) ($data['expires_in'] ?? 0)];
    }

    /** Kullanıcının bütün açık asistan oturumlarını kapatır (çıkış, hesap silme, yetki kaldırma). */
    public function revokeSessions(string|int $userId): void
    {
        $this->post('/api/assistant/tickets/revoke', ['user_id' => is_int($userId) ? $userId : (string) $userId]);
    }

    /** hex(HMAC-SHA256("<timestamp>.<gövde>", widget_secret)) */
    public static function sign(int $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function post(string $path, array $payload): array
    {
        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = time();
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Api-Key' => $this->apiKey,
            'X-Dowaba-Timestamp' => (string) $ts,
            'X-Dowaba-Signature' => self::sign($ts, $body, $this->widgetSecret),
        ];

        $response = ($this->transport)(rtrim($this->baseUrl, '/').$path, $headers, $body);
        $status = (int) ($response['status'] ?? 0);
        $data = json_decode((string) ($response['body'] ?? ''), true);
        $data = is_array($data) ? $data : [];

        if ($status < 200 || $status >= 300) {
            $code = is_string($data['error'] ?? null) ? $data['error'] : 'http_'.$status;
            throw new DowabaAssistantException($code, $status, 'Dowaba isteği başarısız: '.$code);
        }

        return $data;
    }

    /**
     * @param array<string,string> $headers
     * @return array{status:int, body:string}
     */
    private static function curlTransport(string $url, array $headers, string $body): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $result = curl_exec($ch);
        if ($result === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new DowabaAssistantException('network', 0, 'Dowaba bağlantı hatası: '.$error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $result];
    }
}

final class DowabaAssistantException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $status, string $message)
    {
        parent::__construct($message, $status);
    }
}
