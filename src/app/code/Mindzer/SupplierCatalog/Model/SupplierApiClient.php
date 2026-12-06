<?php
declare(strict_types=1);

namespace Mindzer\SupplierCatalog\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Psr\Log\LoggerInterface;

class SupplierApiClient
{
    private const CACHE_TTL = 300;
    private const REQUEST_TIMEOUT = 5;

    public function __construct(
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    public function getProducts(int $storeId): array
    {
        if (!$this->config->isEnabled($storeId)) {
            return [];
        }

        $baseUrl = $this->config->getApiUrl($storeId);
        $token = $this->config->getToken($storeId);
        $privateKey = $this->config->getPrivateKey($storeId);
        if ($baseUrl === '' || $token === '' || $privateKey === '') {
            return [];
        }

        $cacheKey = 'mindzer_supplier_products_' . $storeId . '_' . md5($baseUrl);
        $cached = $this->cache->load($cacheKey);
        if ($cached !== false) {
            $decoded = json_decode($cached, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $allProducts = [];
        $currency = 'BHD';
        $page = 1;
        $totalPages = 1;

        try {
            do {
                $separator = str_contains($baseUrl, '?') ? '&' : '?';
                $url = $baseUrl . $separator . 'page=' . $page;

                $curl = $this->curlFactory->create();
                $curl->setTimeout(self::REQUEST_TIMEOUT);
                $curl->setHeaders([
                    'Token' => $token,
                    'Private-Key' => $privateKey,
                    'Accept' => 'application/json',
                ]);
                $curl->get($url);

                if ($curl->getStatus() !== 200) {
                    $this->logger->warning('Supplier API returned HTTP ' . $curl->getStatus(), ['url' => $url]);
                    break;
                }

                $data = json_decode($curl->getBody(), true);
                if (!is_array($data) || empty($data['products'])) {
                    break;
                }

                $currency = (string) ($data['currency'] ?? $currency);
                foreach ($data['products'] as $product) {
                    $allProducts[] = $product;
                }

                $totalPages = (int) ($data['meta']['total_pages'] ?? 1);
                $page++;
            } while ($page <= $totalPages);
        } catch (\Throwable $e) {
            $this->logger->error('Supplier API request failed: ' . $e->getMessage());
            return [];
        }

        $payload = [
            'currency' => $currency,
            'products' => $allProducts,
        ];

        if ($allProducts) {
            $this->cache->save(json_encode($payload), $cacheKey, [], self::CACHE_TTL);
        }

        return $payload;
    }
}
