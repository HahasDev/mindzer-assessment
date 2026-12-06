<?php
declare(strict_types=1);

namespace Mindzer\SupplierCatalog\ViewModel;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mindzer\SupplierCatalog\Model\SupplierApiClient;

class SupplierProducts implements ArgumentInterface
{
    public function __construct(
        private readonly SupplierApiClient $apiClient,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResolverInterface $localeResolver
    ) {
    }

    public function getProducts(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        $data = $this->apiClient->getProducts($storeId);
        if (empty($data['products'])) {
            return [];
        }

        $currency = (string) ($data['currency'] ?? 'BHD');
        $lang = str_starts_with((string) $this->localeResolver->getLocale(), 'ar') ? 'ar' : 'en';
        $now = time();

        $items = [];
        foreach ($data['products'] as $raw) {
            $name = is_array($raw['name'] ?? null)
                ? (string) ($raw['name'][$lang] ?? $raw['name']['en'] ?? '')
                : (string) ($raw['name'] ?? '');

            $price = (float) ($raw['price'] ?? 0);
            $specialPrice = isset($raw['special_price']) ? (float) $raw['special_price'] : null;
            $hasActiveSpecial = false;

            if ($specialPrice !== null && $specialPrice > 0 && $specialPrice < $price) {
                $from = !empty($raw['special_from']) ? strtotime((string) $raw['special_from']) : null;
                $to = !empty($raw['special_to']) ? strtotime((string) $raw['special_to']) : null;
                if (($from === null || $now >= $from) && ($to === null || $now <= $to)) {
                    $hasActiveSpecial = true;
                }
            }

            $items[] = [
                'sku' => (string) ($raw['sku'] ?? ''),
                'name' => $name,
                'brand' => (string) ($raw['brand'] ?? ''),
                'category' => (string) ($raw['category'] ?? ''),
                'image_url' => (string) ($raw['image_url'] ?? ''),
                'is_in_stock' => (bool) ($raw['is_in_stock'] ?? false),
                'currency' => $currency,
                'price_formatted' => number_format($price, 3) . ' ' . $currency,
                'special_price_formatted' => $hasActiveSpecial ? number_format($specialPrice, 3) . ' ' . $currency : null,
            ];
        }

        return $items;
    }
}
