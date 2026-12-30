<?php
namespace Opencart\System\Library\Extension\DowabaAi;

final class StoreUrl {
    /** Only upgrade the scheme. A forwarded host must never choose the destination. */
    public static function secure(array $server): bool {
        return (!empty($server['HTTPS']) && strtolower((string)$server['HTTPS']) !== 'off')
            || strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    public static function base($registry, bool $manual = false): string {
        $config = $registry->get('config');
        if ($manual) {
            $override = rtrim(trim((string)$config->get('module_dowaba_ai_manifest_base_url')), '/');
            if (preg_match('~^https?://[^/?#]+[^?#]*$~iD', $override)) {
                return $override;
            }
        }

        $base = (string)$config->get('config_ssl');
        if (stripos($base, 'https://') !== 0) {
            $base = (string)($config->get('config_url') ?: (defined('HTTP_CATALOG') ? HTTP_CATALOG : ''));
        }
        if (self::secure($registry->get('request')->server) && stripos($base, 'http://') === 0) {
            $base = 'https://' . substr($base, 7);
        }
        return rtrim($base, '/');
    }
}
