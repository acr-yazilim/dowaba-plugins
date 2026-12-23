<?php
/**
 * Dowaba AI Connector — public manifest endpoint.
 *
 * GET /dowaba_ai/manifest → bundle JSON the Dowaba panel imports. No auth (public
 * info: function definitions + URLs + param schemas). Real auth happens per call
 * via Authorization: Bearer ... in the API controller.
 *
 * base_url comes from the settings of the shop, never from the request (see Model\StoreUrl).
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Controller\Manifest;

use Dowaba\AiConnector\Model\Api\ApiException;
use Dowaba\AiConnector\Model\Manifest;
use Dowaba\AiConnector\Model\StoreUrl;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly Manifest $manifest,
        private readonly StoreUrl $storeUrl,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function execute()
    {
        try {
            $store = $this->storeManager->getStore();
            $storeName = (string) ($store->getFrontendName() ?: $store->getName());
        } catch (\Throwable $e) {
            $storeName = 'Magento Store';
        }

        $result = $this->rawFactory->create();
        try {
            $answer = $this->manifest->build($this->storeUrl->base(), $storeName);
        } catch (ApiException $e) {
            $answer = $e->getPayload();
            $result->setHttpResponseCode($e->getCode());
        }
        $json = json_encode(
            $answer,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );

        $result->setHeader('Content-Type', 'application/json; charset=utf-8');
        $result->setHeader('Access-Control-Allow-Origin', '*'); // manifest is public read
        $result->setHeader('Cache-Control', 'no-store', true); // a new setting must reach DoWaba at once
        $result->setContents($json);
        return $result;
    }
}
