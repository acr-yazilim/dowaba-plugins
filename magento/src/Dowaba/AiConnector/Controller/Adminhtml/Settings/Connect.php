<?php
/**
 * Dowaba AI Connector — the "Connect to DoWaba" button (AJAX, POST only): makes a new key, switches the module on and
 * answers with the page of DoWaba that has the address and the key filled in.
 *
 * The permission to create orders stays as it is. Only the owner opens it.
 *
 * @author    Aydın Acar <destek@dowaba.com>
 * @copyright 2026 Dowaba (https://dowaba.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Dowaba\AiConnector\Controller\Adminhtml\Settings;

use Dowaba\AiConnector\Model\Config;
use Dowaba\AiConnector\Model\ConnectPage;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;

class Connect extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Dowaba_AiConnector::settings';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly Config $config,
        private readonly ConnectPage $connectPage
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, private', true); // the answer contains the key

        $problem = $this->connectPage->problem();
        if ($problem !== '') {
            return $result->setData(['success' => false, 'error' => $problem]); // the old key keeps working
        }

        $this->config->saveValue(Config::XML_STATUS, '1');
        $this->config->saveValue(Config::XML_SCOPE_READ, '1');
        $key = $this->config->createApiKey();
        $this->config->flushConfigCache();

        return $result->setData(['success' => true, 'connect_url' => $this->connectPage->url($key)]);
    }
}
