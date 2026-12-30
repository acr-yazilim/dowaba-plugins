<?php
/**
 * DoWaba AI for PrestaShop - Registration of this shop at DoWaba
 *
 * The screen of the module page talks to DoWaba with a secret. This class keeps the secret and answers the
 * question of DoWaba "does this address really belong to you?" while the shop registers.
 *
 * Everything is in one setting, encrypted with the cookie key of the shop (a file outside the database). A
 * copy of the database alone therefore does not reveal the secret. Fields:
 *   secret       64 hexadecimal characters, known only to this shop and DoWaba
 *   address      shop address that was registered
 *   own          domain and folder in the settings of PrestaShop at that time
 *   proof_until  time until which the shop proves its address; only while the registration runs
 *   install      number of the registration, given by DoWaba
 *   sent         fingerprint of the shop data that DoWaba has, see DowabaScreen
 *   sync_after   time of the next try, when new shop data could not be sent
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaRegistration
{
    public const SETTING = 'DOWABA_AI_SCREEN';

    /** The registration takes a few seconds. After this time nobody gets a proof any more. */
    public const PROOF_SECONDS = 60;

    /**
     * Registration of this shop address, or an empty array.
     *
     * Both "address" and "own" must be the same. A copy of the shop (a test shop, another shop of a multistore) can have
     * the settings of the real shop, and it may not speak for the real shop.
     */
    public static function current(): array
    {
        $data = self::read();

        return isset($data['install']) && DowabaStoreUrl::base() === $data['address'] && DowabaStoreUrl::own() === $data['own'] ? $data : [];
    }

    /** Address of a registration that belongs to another shop address, or empty. */
    public static function otherAddress(): string
    {
        $data = self::read();

        return isset($data['install']) && !self::current() ? $data['address'] : '';
    }

    /** Has this shop ever used the screen? */
    public static function exists(): bool
    {
        return '' !== (string) Configuration::get(self::SETTING);
    }

    /**
     * Starts a registration.
     *
     * @return string the new secret
     */
    public static function begin(): string
    {
        $secret = bin2hex(random_bytes(32));
        self::write(['secret' => $secret, 'address' => DowabaStoreUrl::base(), 'own' => DowabaStoreUrl::own(), 'proof_until' => time() + self::PROOF_SECONDS]);

        return $secret;
    }

    public static function finish(string $install, string $sent): void
    {
        $data = self::read();
        unset($data['proof_until']);
        self::write(['install' => $install, 'sent' => $sent] + $data);
    }

    public static function update(array $fields): void
    {
        self::write(array_merge(self::read(), $fields));
    }

    public static function forget(): void
    {
        Configuration::updateValue(self::SETTING, '');
    }

    /**
     * Answer for controllers/front/proof.php: shows that this shop knows the secret, without telling it.
     *
     * @param mixed $nonce Random text of DoWaba, 64 hexadecimal characters
     *
     * @return string|null null when no registration runs or the question is wrong
     */
    public static function proof($nonce): ?string
    {
        $data = self::read();
        if (!is_string($nonce) || !preg_match('/^[0-9a-f]{64}$/D', $nonce) || ($data['proof_until'] ?? 0) < time()) {
            return null;
        }

        return hash_hmac('sha256', 'dowaba-store-proof|' . $nonce, $data['secret']);
    }

    /** An empty array also when the cookie key of the shop changed: the shop then registers again. */
    private static function read(): array
    {
        $setting = (string) Configuration::get(self::SETTING);
        try {
            $data = '' === $setting ? null : json_decode((string) self::cipher()->decrypt($setting), true);
        } catch (Throwable $e) {
            $data = null;
        }

        return is_array($data) ? $data : [];
    }

    private static function write(array $data): void
    {
        Configuration::updateValue(self::SETTING, self::cipher()->encrypt(json_encode($data)));
    }

    /** The key comes from the settings file of the shop, so a tool that only reads the code cannot know the constant. */
    private static function cipher(): PhpEncryption
    {
        return new PhpEncryption(constant('_NEW_COOKIE_KEY_'));
    }
}
