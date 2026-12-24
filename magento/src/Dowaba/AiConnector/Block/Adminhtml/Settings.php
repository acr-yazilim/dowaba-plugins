<?php
/**
 * Dowaba AI Connector — admin settings block.
 *
 * Feeds the setup-wizard template (settings.phtml) with config values, the
 * (secret-keyed) admin action URLs and the public manifest URL.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Block\Adminhtml;

use Dowaba\AiConnector\Model\Api\ApiException;
use Dowaba\AiConnector\Model\Config;
use Dowaba\AiConnector\Model\ConnectPage;
use Dowaba\AiConnector\Model\StoreUrl;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;

class Settings extends Template
{
    /** Outgoing addresses of DoWaba (measured on 2026-12-23), shown as the suggested allow list. */
    public const DOWABA_PROD_IPS = '116.202.235.124, 2a01:4f8:2b02:2d5::2';

    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly FormKey $formKeyProvider,
        private readonly StoreUrl $storeUrl,
        private readonly ConnectPage $connectPage,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function isScopeRead(): bool
    {
        return $this->config->isScopeEnabled('read');
    }

    public function isScopeWrite(): bool
    {
        return $this->config->isScopeEnabled('write');
    }

    public function getIpWhitelistValue(): string
    {
        return $this->config->getIpWhitelist();
    }

    public function getManifestBaseUrlOverride(): string
    {
        return $this->config->getManifestBaseUrlOverride();
    }

    public function getApiKeyPrefixValue(): string
    {
        return $this->config->getApiKeyPrefix();
    }

    public function getApiKeyLastUsedValue(): string
    {
        return $this->config->getApiKeyLastUsed();
    }

    public function getAuditRetentionValue(): int
    {
        return $this->config->getAuditRetentionDays();
    }

    public function hasApiKey(): bool
    {
        return $this->config->getApiKeyPrefix() !== '';
    }

    /** @throws ApiException The store has no fixed address; the note says what the owner has to do. */
    public function getManifestUrl(): string
    {
        return $this->storeUrl->manifest();
    }

    /** @throws ApiException The store has no fixed address; the note says what the owner has to do. */
    public function getConnectPageUrl(): string
    {
        return $this->connectPage->url();
    }

    /** Empty = the button can connect this store. */
    public function getConnectProblem(): string
    {
        return $this->connectPage->problem();
    }

    public function getConnectUrl(): string
    {
        return $this->getUrl('dowaba_ai/settings/connect');
    }

    public function getDowabaFormKey(): string
    {
        return $this->formKeyProvider->getFormKey();
    }

    public function getSaveUrl(): string
    {
        return $this->getUrl('dowaba_ai/settings/save');
    }

    public function getRegenerateUrl(): string
    {
        return $this->getUrl('dowaba_ai/settings/regeneratekey');
    }

    public function getTestUrl(): string
    {
        return $this->getUrl('dowaba_ai/settings/testconnection');
    }

    public function getAuditUrl(): string
    {
        return $this->getUrl('dowaba_ai/settings/auditlog');
    }

    public function getSuggestedIps(): string
    {
        return self::DOWABA_PROD_IPS;
    }
}
