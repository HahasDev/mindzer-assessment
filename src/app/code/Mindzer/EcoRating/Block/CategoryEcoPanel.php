<?php
declare(strict_types=1);

namespace Mindzer\EcoRating\Block;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Mindzer\EcoRating\Model\EcoRatingCalculator;

class CategoryEcoPanel extends Template
{
    public $registry;
    public $collectionFactory;
    public $calculator;

    public function __construct(
        Context $context,
        Registry $registry,
        CollectionFactory $collectionFactory,
        EcoRatingCalculator $calculator,
        array $data = []
    ) {
        $this->registry = $registry;
        $this->collectionFactory = $collectionFactory;
        $this->calculator = $calculator;
        parent::__construct($context, $data);
    }

    protected function _construct(): void
    {
        parent::_construct();
        $this->addData([
            'cache_lifetime' => 3600,
        ]);
    }

    public function getCacheKeyInfo(): array
    {
        $category = $this->registry->registry('current_category');
        return array_merge(parent::getCacheKeyInfo(), [
            'mindzer_eco_panel',
            (int) $this->_storeManager->getStore()->getId(),
            $category ? (int) $category->getId() : 0,
        ]);
    }

    public function getRatings(): array
    {
        $category = $this->registry->registry('current_category');
        if (!$category) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addCategoryFilter($category)
            ->addStoreFilter()
            ->addAttributeToSelect(['name', 'material', 'weight', 'eco_collection', 'performance_fabric'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => [
                Visibility::VISIBILITY_IN_CATALOG,
                Visibility::VISIBILITY_BOTH,
            ]])
            ->setOrder('entity_id', 'ASC');

        $ratings = [];
        foreach ($collection as $product) {
            $ratings[] = [
                'name' => (string) $product->getName(),
                'rating' => $this->calculator->calculate($product),
                'materials' => implode(', ', $this->calculator->getMaterials($product)),
            ];
        }

        return $ratings;
    }
}
