<?php
/**
 * DoWaba AI for PrestaShop - Address of the shop
 *
 * Builds the address that DoWaba uses to reach this shop.
 * The address comes from the shop settings, never from the Host header of the request: the API key
 * is sent to this address, so a forged header must not be able to change it.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaStoreUrl
{
    /**
     * Shop address without a trailing slash, e.g. https://example.com/shop
     */
    public static function base(): string
    {
        $override = rtrim(trim((string) Configuration::get('DOWABA_AI_MANIFEST_BASE_URL')), '/');
        if ('' !== $override) {
            return $override;
        }

        $shop = self::shop();
        $https = Configuration::get('PS_SSL_ENABLED') || Tools::usingSecureMode();
        $domain = $https ? ($shop->domain_ssl ?: $shop->domain) : $shop->domain;

        return ($https ? 'https://' : 'http://') . $domain . rtrim($shop->getBaseURI(), '/');
    }

    /** Domain and folder in the settings of PrestaShop, also when the module has another address (proxy). */
    public static function own(): string
    {
        $shop = self::shop();

        return ($shop->domain_ssl ?: $shop->domain) . rtrim($shop->getBaseURI(), '/');
    }

    private static function shop(): Shop
    {
        return Context::getContext()->shop;
    }

    public static function manifest(): string
    {
        return self::base() . '/index.php?fc=module&module=dowaba_ai&controller=manifest';
    }

    /**
     * An override must be a plain http(s) address. Returns the cleaned value, or null when invalid.
     */
    public static function cleanOverride(string $value): ?string
    {
        $value = rtrim(trim($value), '/');
        if ('' === $value) {
            return '';
        }
        $parts = parse_url($value);
        $valid = is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && false !== filter_var($value, FILTER_VALIDATE_URL);

        return $valid ? $value : null;
    }

    /**
     * Reason why DoWaba cannot use the shop address: "local", "http" or empty.
     */
    public static function problem(): string
    {
        if (!self::isPublic(self::base())) {
            return 'local';
        }

        return 0 === strpos(self::base(), 'https://') ? '' : 'http';
    }

    /**
     * DoWaba runs on the internet, so it cannot reach localhost or an office network.
     */
    public static function isPublic(string $url): bool
    {
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        if ('' === $host || 'localhost' === $host || preg_match('/\.(local|localhost|test|internal|lan)$/', $host)) {
            return false;
        }
        if (false !== filter_var($host, FILTER_VALIDATE_IP)) {
            return false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false !== strpos($host, '.');
    }
}
