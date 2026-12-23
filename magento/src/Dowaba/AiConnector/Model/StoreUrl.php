<?php
/**
 * Dowaba AI Connector — public address of the shop.
 *
 * The address comes only from the settings of the shop. Whoever sends a request can write any Host or
 * X-Forwarded-Host header. With such an address in the manifest, DoWaba would send the API key to a stranger.
 * Magento itself uses the Host header while the Base URL is {{base_url}} (nobody entered one), so in that case
 * there is no address until the owner enters it.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Model;

use Dowaba\AiConnector\Model\Api\ApiException;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Config\ConfigSourceInterface;
use Magento\Framework\App\Config\PreProcessorComposite;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class StoreUrl
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ConfigSourceInterface $rawConfig,
        private readonly PreProcessorComposite $environment,
        private readonly ConfigCache $cache
    ) {
    }

    /**
     * Address without a slash at the end. The https address is used if the shop has one.
     *
     * @throws ApiException The shop has no fixed address
     */
    public function base(?Store $store = null): string
    {
        $url = $this->config->getManifestBaseUrlOverride();
        if ($url === '') {
            $store ??= $this->storeManager->getStore();
            if (!$this->isFixed($store)) {
                throw new ApiException(503, 'store_address_unknown', (string) __('This store has no fixed address. Enter the Base URL in Stores → Configuration → General → Web, or the Manifest base URL in the Dowaba AI settings.'));
            }
            $url = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
        }

        return rtrim($url, '/');
    }

    /**
     * Reading all settings is slow and anybody can ask for the manifest, so the answer is kept. Only for a minute:
     * Magento does not delete it when the owner saves a new Base URL.
     */
    private function isFixed(Store $store): bool
    {
        $key = 'dowaba_ai_fixed_address_' . $store->getId();
        $answer = $this->cache->load($key);
        if ($answer === false) {
            $answer = str_contains($this->enteredAddress($store), '{{base_url}}') ? 'no' : 'yes';
            $this->cache->save($answer, $key, [], 60);
        }

        return $answer === 'yes';
    }

    /**
     * The https address as the owner entered it, together with the settings that it refers to. Everywhere else
     * Magento has already replaced {{base_url}} with the Host header.
     */
    private function enteredAddress(Store $store): string
    {
        $all = $this->environment->process($this->rawConfig->get());
        $web = $all['default']['web'] ?? [];
        foreach (['websites' => $store->getWebsite()->getCode(), 'stores' => $store->getCode()] as $scope => $code) {
            foreach ($all[$scope] ?? [] as $name => $settings) {
                if (strcasecmp((string) $name, $code) === 0) { // the database source writes all codes in small letters
                    $web = array_replace_recursive($web, $settings['web'] ?? []);
                }
            }
            $web = array_replace_recursive($web, $all[$scope][$code]['web'] ?? []); // the exact code wins, like in Magento
        }
        $address = $web['secure']['base_link_url'] ?? '';
        foreach (['secure', 'unsecure'] as $type) {
            if (str_contains($address, "{{{$type}_base_url}}")) {
                $address .= $web[$type]['base_url'] ?? '';
            }
        }

        return $address;
    }

    /**
     * Manifest of the default store view, for the settings page.
     *
     * @throws ApiException The shop has no fixed address
     */
    public function manifest(): string
    {
        return $this->base($this->storeManager->getDefaultStoreView()) . '/dowaba_ai/manifest';
    }
}
