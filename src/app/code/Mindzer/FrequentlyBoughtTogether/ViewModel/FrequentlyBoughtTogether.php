<?php
declare(strict_types=1);

namespace Mindzer\FrequentlyBoughtTogether\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class FrequentlyBoughtTogether implements ArgumentInterface
{
    private const MAX_RELATED = 3;

    public function __construct(
        private readonly Registry $registry,
        private readonly ImageHelper $imageHelper,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function getCurrentProduct(): ?ProductInterface
    {
        $product = $this->registry->registry('current_product');
        return $product instanceof ProductInterface ? $product : null;
    }

    public function getBundleData(): array
    {
        $main = $this->getCurrentProduct();
        if (!$main || !$main->isSalable()) {
            return [];
        }

        $collection = $main->getRelatedProductCollection()
            ->addAttributeToSelect(['name', 'price', 'special_price', 'small_image', 'status', 'visibility'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => [
                Visibility::VISIBILITY_IN_CATALOG,
                Visibility::VISIBILITY_BOTH,
            ]])
            ->setPageSize(self::MAX_RELATED);

        $relatedItems = [];
        foreach ($collection as $item) {
            if (!$item->isSalable() || $item->getTypeInstance()->hasRequiredOptions($item)) {
                continue;
            }
            $relatedItems[] = $this->formatItem($item);
        }

        if (!$relatedItems) {
            return [];
        }

        return [
            'main' => $this->formatItem($main),
            'related' => $relatedItems,
            'addUrl' => $this->urlBuilder->getUrl('fbt/cart/add'),
        ];
    }

    private function formatItem(ProductInterface $product): array
    {
        $finalPrice = (float) $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
        return [
            'id' => (int) $product->getId(),
            'name' => (string) $product->getName(),
            'url' => (string) $product->getProductUrl(),
            'image' => (string) $this->imageHelper->init($product, 'product_small_image')->getUrl(),
            'price' => round($finalPrice, 2),
            'formattedPrice' => (string) $this->priceCurrency->format($finalPrice, false),
        ];
    }
}
