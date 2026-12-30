<?php

declare(strict_types=1);

namespace Dowaba\AppAi;

/**
 * DoWaba App AI v1 — zero-dependency PHP server client (PHP 8.1+).
 *
 * Signs every request with HMAC-SHA256 v1. Keep your dwsk_... secret strictly
 * on your server; never ship it inside a mobile app or browser bundle.
 */
final class AppAiClient
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    private readonly string $baseUrl;

    /** @var callable(string, string, array<string, string>, string): array{status: int, body: string} */
    private $transport;

    /**
     * @param  callable|null  $transport  Optional test transport: fn(string $method, string $url, array $headers, string $body): array{status:int, body:string}
     */
    public function __construct(
        private readonly string $appId,
        private readonly string $secret,
        string $baseUrl = 'https://dowaba.com',
        ?callable $transport = null,
        private readonly int $timeoutSeconds = 15,
    ) {
        if (trim($appId) === '' || trim($secret) === '') {
            throw new \InvalidArgumentException('DoWaba App AI: appId and secret are required.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport ?? [$this, 'curlTransport'];
    }

    /**
     * Builds canonical sorted RFC3986 query string matching AppAiAuth::canonicalQuery().
     *
     * @param  array<string|int, mixed>  $params
     */
    public static function canonicalQuery(array $params): string
    {
        if ($params === []) {
            return '';
        }

        $sorted = self::recursiveKsort($params);

        return http_build_query($sorted, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Computes HMAC-SHA256 v1 headers for a DoWaba App AI request.
     *
     * @param  array<string|int, mixed>  $query
     * @return array<string, string>
     */
    public function signHeaders(
        string $method,
        string $path,
        string $rawBody = '',
        array $query = [],
        ?string $timestamp = null,
        ?string $nonce = null,
    ): array {
        $upperMethod = strtoupper($method);
        $cleanPath = ltrim($path, '/');
        $ts = $timestamp ?? (string) time();
        $reqNonce = $nonce ?? bin2hex(random_bytes(16));
        $canonicalQuery = self::canonicalQuery($query);
        $bodyHash = hash('sha256', $rawBody);

        $canonical = implode("\n", [
            'v1',
            $upperMethod,
            $cleanPath,
            $canonicalQuery,
            $ts,
            $reqNonce,
            $bodyHash,
        ]);

        $headers = [
            'Accept' => 'application/json',
            'X-Dowaba-App-Id' => $this->appId,
            'X-Dowaba-Timestamp' => $ts,
            'X-Dowaba-Nonce' => $reqNonce,
            'X-Dowaba-Signature' => hash_hmac('sha256', $canonical, $this->secret),
        ];

        if ($rawBody !== '' || in_array($upperMethod, self::WRITE_METHODS, true)) {
            $headers['Content-Type'] = 'application/json';
        }

        return $headers;
    }

    /**
     * @param  array{email?: string|null, name?: string|null}  $options
     * @return array<string, mixed>
     */
    public function syncUser(string $externalUserId, array $options = []): array
    {
        $payload = ['external_user_id' => $externalUserId];
        if (array_key_exists('email', $options) && $options['email'] !== null && $options['email'] !== '') {
            $payload['email'] = $options['email'];
        }
        if (array_key_exists('name', $options) && $options['name'] !== null && $options['name'] !== '') {
            $payload['name'] = $options['name'];
        }

        return $this->request('POST', 'api/v1/app-ai/users/sync', $payload);
    }

    /**
     * Permanently deletes an end user and their data. This cannot be undone.
     *
     * Unused credit blocks the deletion (409 `end_user_balance_exists`). Pass $forfeitCredit = true only when that
     * credit may be burned: it is returned to nobody. On a retry, 404 `not_found` means the user is already deleted.
     *
     * @param  int|string  $dowabaUserId  Positive integer (or its digits, as many database drivers return it)
     * @param  bool  $forfeitCredit
     * @return array<string, mixed>
     */
    public function deleteUser(mixed $dowabaUserId, mixed $forfeitCredit = false): array
    {
        // `mixed` on purpose: with int/bool, PHP would silently turn 4.5 into 4 and "false" into true.
        // The API answers an unknown id with the same 404 as a deleted user, so a bad id must not be sent.
        if (!(is_int($dowabaUserId) || is_string($dowabaUserId)) || !preg_match('/^[1-9][0-9]{0,14}$/D', (string) $dowabaUserId)) {
            throw new \InvalidArgumentException('DoWaba App AI: dowabaUserId must be a positive integer.');
        }

        return $this->request(
            'DELETE',
            "api/v1/app-ai/users/{$dowabaUserId}",
            // Only a literal true burns credit; "false" or 1 must not.
            $forfeitCredit === true ? ['forfeit_credit' => true] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getKeys(int $dowabaUserId): array
    {
        return $this->request('GET', "api/v1/app-ai/users/{$dowabaUserId}/keys");
    }

    /**
     * @return array<string, mixed>
     */
    public function updateKey(
        int $dowabaUserId,
        string $provider,
        ?string $apiKey,
        bool $byoKeyDeclarationAccepted = false,
    ): array {
        return $this->request('PUT', "api/v1/app-ai/users/{$dowabaUserId}/keys", [
            'provider' => $provider,
            'api_key' => $apiKey,
            'byo_key_declaration_accepted' => $byoKeyDeclarationAccepted,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getVoiceCatalog(): array
    {
        return $this->request('GET', 'api/v1/app-ai/voice/catalog');
    }

    /**
     * Mints a short-lived voice session token.
     * Supports Gemini-only options: transcription, tools, site_id, site_user_id.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function mintVoiceSessionToken(array $payload): array
    {
        return $this->request('POST', 'api/v1/app-ai/voice/session-token', $payload);
    }

    /**
     * @param  array{release_token?: string|null, hold_id?: int|null}  $options
     * @return array<string, mixed>
     */
    public function releaseConcurrency(array $options): array
    {
        $payload = [];
        if (isset($options['release_token']) && $options['release_token'] !== '') {
            $payload['release_token'] = $options['release_token'];
        }
        if (isset($options['hold_id'])) {
            $payload['hold_id'] = (int) $options['hold_id'];
        }

        return $this->request('POST', 'api/v1/app-ai/voice/release-concurrency', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCreditSummary(int $dowabaUserId): array
    {
        return $this->request('GET', "api/v1/app-ai/users/{$dowabaUserId}/credit/summary");
    }

    /**
     * @param  array{reference: string, amount_try: float|int, source?: string, external_price_try?: float|int|null}  $options
     * @return array<string, mixed>
     */
    public function topupCredit(int $dowabaUserId, array $options): array
    {
        $payload = [
            'source' => $options['source'] ?? 'owner_wallet',
            'reference' => $options['reference'],
            'amount_try' => $options['amount_try'],
        ];
        if (array_key_exists('external_price_try', $options) && $options['external_price_try'] !== null) {
            $payload['external_price_try'] = $options['external_price_try'];
        }

        return $this->request('POST', "api/v1/app-ai/users/{$dowabaUserId}/credit/topup", $payload);
    }

    /**
     * @param  array{source?: string, store?: string, reference?: string, transaction_key?: string, reason?: string|null, dowaba_user_id?: int|null}  $options
     * @return array<string, mixed>
     */
    public function revokeCredit(array $options): array
    {
        $payload = [];
        foreach (['source', 'store', 'reference', 'transaction_key', 'reason', 'dowaba_user_id'] as $key) {
            if (array_key_exists($key, $options) && $options[$key] !== null && $options[$key] !== '') {
                $payload[$key] = $options[$key];
            }
        }

        return $this->request('POST', 'api/v1/app-ai/credit/revoke', $payload);
    }

    /**
     * @param  array{hold_id: int, provider: string, model?: string|null, max_seconds?: int, min_seconds?: int}  $options
     * @return array<string, mixed>
     */
    public function holdCredit(int $dowabaUserId, array $options): array
    {
        $payload = [
            'hold_id' => (int) $options['hold_id'],
            'provider' => $options['provider'],
        ];
        if (isset($options['model']) && $options['model'] !== '') {
            $payload['model'] = $options['model'];
        }
        if (isset($options['max_seconds'])) {
            $payload['max_seconds'] = (int) $options['max_seconds'];
        }
        if (isset($options['min_seconds'])) {
            $payload['min_seconds'] = (int) $options['min_seconds'];
        }

        return $this->request('POST', "api/v1/app-ai/users/{$dowabaUserId}/credit/hold", $payload);
    }

    /**
     * @param  array{hold_id: int, billable_seconds: int, provider?: string|null, model?: string|null}  $options
     * @return array<string, mixed>
     */
    public function settleCredit(int $dowabaUserId, array $options): array
    {
        $payload = [
            'hold_id' => (int) $options['hold_id'],
            'billable_seconds' => (int) $options['billable_seconds'],
        ];
        if (isset($options['provider']) && $options['provider'] !== '') {
            $payload['provider'] = $options['provider'];
        }
        if (isset($options['model']) && $options['model'] !== '') {
            $payload['model'] = $options['model'];
        }

        return $this->request('POST', "api/v1/app-ai/users/{$dowabaUserId}/credit/settle", $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function releaseCredit(int $dowabaUserId, int $holdId): array
    {
        return $this->request('POST', "api/v1/app-ai/users/{$dowabaUserId}/credit/release", [
            'hold_id' => $holdId,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string|int, mixed>  $query
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload = null, array $query = []): array
    {
        $upperMethod = strtoupper($method);
        $cleanPath = ltrim($path, '/');

        if ($query !== [] && in_array($upperMethod, self::WRITE_METHODS, true)) {
            throw new \InvalidArgumentException('DoWaba App AI: query string is forbidden on write requests.');
        }

        $rawBody = '';
        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                throw new \InvalidArgumentException('DoWaba App AI: failed to JSON-encode request payload.');
            }
            $rawBody = $encoded;
        }

        $canonicalQuery = self::canonicalQuery($query);
        $url = $this->baseUrl . '/' . $cleanPath . ($canonicalQuery !== '' ? '?' . $canonicalQuery : '');
        $headers = $this->signHeaders($upperMethod, $cleanPath, $rawBody, $query);

        $res = ($this->transport)($upperMethod, $url, $headers, $rawBody);
        $status = (int) ($res['status'] ?? 0);
        $body = (string) ($res['body'] ?? '');
        $decoded = $body !== '' ? json_decode($body, true) : null;
        $data = is_array($decoded) ? $decoded : [];

        if ($status < 200 || $status >= 300) {
            $code = (string) ($data['error'] ?? $data['code'] ?? 'http_error');
            $message = (string) ($data['message'] ?? "DoWaba App AI request failed (HTTP {$status}).");
            throw new AppAiException($code, $status, $message, $data);
        }

        if (!is_array($decoded)) {
            throw new AppAiException('invalid_response', $status, 'DoWaba App AI returned non-JSON response.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     */
    private function curlTransport(string $method, string $url, array $headers, string $rawBody): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new AppAiException('transport_error', 0, 'DoWaba App AI: failed to initialize cURL.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
            CURLOPT_HTTPHEADER => $headerLines,
        ]);

        if ($rawBody !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        }

        $responseBody = curl_exec($ch);
        if ($responseBody === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new AppAiException('transport_error', 0, 'DoWaba App AI connection failed: ' . $err);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $responseBody];
    }

    /**
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    private static function recursiveKsort(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::recursiveKsort($v);
            }
        }
        ksort($data);

        return $data;
    }
}
