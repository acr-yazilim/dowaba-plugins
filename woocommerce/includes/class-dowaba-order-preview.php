<?php
namespace DowabaAI;

if (!defined('ABSPATH')) exit;

/**
 * Keeps an order preview for 5 minutes. A preview can be used for one order only.
 */
final class OrderPreview {

    private const PREFIX = 'dowaba_ai_preview_';

    public static function generate_id(): string {
        return 'prv_' . bin2hex(random_bytes(12));
    }

    public static function store(string $preview_id, array $payload): void {
        set_transient(self::PREFIX . $preview_id, $payload, DOWABA_AI_PREVIEW_TTL);
    }

    /**
     * Returns the preview and deletes it.
     *
     * delete_transient() is true for one caller only. If the same confirmation arrives twice at the
     * same moment, the second one gets null and no second order is created.
     */
    public static function consume(string $preview_id): ?array {
        $payload = get_transient(self::PREFIX . $preview_id);
        if (!is_array($payload) || !delete_transient(self::PREFIX . $preview_id)) {
            return null;
        }
        return $payload;
    }

    public static function is_valid_id(string $id): bool {
        return (bool) preg_match('/^prv_[a-f0-9]{24}$/', $id);
    }
}
