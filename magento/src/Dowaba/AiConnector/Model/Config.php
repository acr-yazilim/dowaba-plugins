<?php
/**
 * Dowaba AI Connector — configuration accessor.
 *
 * All plugin settings live in core_config_data under `dowaba_ai/*`.
 *
 *   READ  → ScopeConfigInterface (cached merged config — fast)
 *   WRITE → WriterInterface + config-cache flush (admin actions, infrequent)
 *   last_used → direct core_config_data UPDATE (per API call, NO cache flush —
 *               flushing config cache on every request would be catastrophic)
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;

class Config
{
    public const XML_STATUS         = 'dowaba_ai/general/status';
    public const XML_API_KEY_HASH   = 'dowaba_ai/general/api_key_hash';
    public const XML_API_KEY_PREFIX = 'dowaba_ai/general/api_key_prefix';
    public const XML_API_KEY_LAST_USED = 'dowaba_ai/general/api_key_last_used';
    public const XML_IP_WHITELIST   = 'dowaba_ai/general/ip_whitelist';
    public const XML_MANIFEST_BASE_URL = 'dowaba_ai/general/manifest_base_url';
    public const XML_AUDIT_RETENTION   = 'dowaba_ai/general/audit_retention_days';
    public const XML_SCOPE_READ     = 'dowaba_ai/scope/read';
    public const XML_SCOPE_WRITE    = 'dowaba_ai/scope/write';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly TypeListInterface $cacheTypeList,
        private readonly ResourceConnection $resource
    ) {
    }

    // -------------------------------------------------------------- readers

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_STATUS);
    }

    public function getApiKeyHash(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_API_KEY_HASH);
    }

    public function getApiKeyPrefix(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_API_KEY_PREFIX);
    }

    /** last_used is written directly (bypassing ScopeConfig) → read it directly too. */
    public function getApiKeyLastUsed(): string
    {
        return $this->getValueDirect(self::XML_API_KEY_LAST_USED);
    }

    public function getIpWhitelist(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_IP_WHITELIST));
    }

    public function getManifestBaseUrlOverride(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_MANIFEST_BASE_URL));
    }

    public function getAuditRetentionDays(): int
    {
        return (int) ($this->scopeConfig->getValue(self::XML_AUDIT_RETENTION) ?: 30);
    }

    public function isScopeEnabled(string $scope): bool
    {
        return match ($scope) {
            'read'  => $this->scopeConfig->isSetFlag(self::XML_SCOPE_READ),
            'write' => $this->scopeConfig->isSetFlag(self::XML_SCOPE_WRITE),
            default => false,
        };
    }

    // -------------------------------------------------------------- writers

    /**
     * Persist a config value. Flushing the config cache is deferred to flushConfigCache()
     * so a batch of saves only triggers a single rebuild.
     */
    public function saveValue(string $path, ?string $value): void
    {
        $this->configWriter->save($path, (string) $value);
    }

    /** A new key; the old one stops working. The shop keeps only its hash, so the key can be shown just this once. */
    public function createApiKey(): string
    {
        $key = 'mgm_' . bin2hex(random_bytes(32));
        $this->saveValue(self::XML_API_KEY_PREFIX, substr($key, 0, 12));
        $this->saveValue(self::XML_API_KEY_LAST_USED, '');
        $this->saveValue(self::XML_API_KEY_HASH, hash('sha256', $key)); // last: after an error before this line the old key still works

        return $key;
    }

    public function flushConfigCache(): void
    {
        $this->cacheTypeList->cleanType('config');
    }

    /**
     * Lightweight direct write into core_config_data (default scope). Used for the
     * per-request api_key_last_used touch — NEVER flushes the config cache.
     */
    public function saveValueDirect(string $path, string $value): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('core_config_data');
        $connection->insertOnDuplicate(
            $table,
            ['scope' => 'default', 'scope_id' => 0, 'path' => $path, 'value' => $value],
            ['value']
        );
    }

    /** Fresh read straight from core_config_data (uncached). */
    public function getValueDirect(string $path): string
    {
        try {
            $connection = $this->resource->getConnection();
            $table = $this->resource->getTableName('core_config_data');
            $select = $connection->select()
                ->from($table, 'value')
                ->where('path = ?', $path)
                ->where('scope = ?', 'default')
                ->where('scope_id = ?', 0)
                ->limit(1);
            $value = $connection->fetchOne($select);
            return $value === false ? '' : (string) $value;
        } catch (\Throwable $e) {
            return '';
        }
    }
}
