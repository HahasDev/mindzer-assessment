<?php
declare(strict_types=1);

namespace Mindzer\SupplierCatalog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_ENABLED = 'mindzer_supplier/api/enabled';
    private const XML_PATH_URL = 'mindzer_supplier/api/url';
    private const XML_PATH_TOKEN = 'mindzer_supplier/api/token';
    private const XML_PATH_PRIVATE_KEY = 'mindzer_supplier/api/private_key';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getApiUrl(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_URL, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getToken(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_TOKEN, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getPrivateKey(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_PRIVATE_KEY, ScopeInterface::SCOPE_STORE, $storeId));
    }
}
