<?php
declare(strict_types=1);

namespace Mindzer\FrequentlyBoughtTogether\Controller\Cart;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Cart;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Store\Model\StoreManagerInterface;

class Add implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly Cart $cart
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $payload = json_decode((string) $this->request->getContent(), true) ?: [];

        $this->request->setParams(['form_key' => $payload['form_key'] ?? $this->request->getParam('form_key')]);
        if (!$this->formKeyValidator->validate($this->request)) {
            return $result->setHttpResponseCode(403)->setData([
                'success' => false,
                'message' => (string) __('Invalid form key. Please refresh the page.'),
            ]);
        }

        $productIds = array_values(array_unique(array_filter(array_map('intval', $payload['product_ids'] ?? []))));
        if (!$productIds) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => (string) __('No products selected.'),
            ]);
        }

        try {
            $storeId = (int) $this->storeManager->getStore()->getId();
            $addedCount = 0;
            foreach ($productIds as $productId) {
                $product = $this->productRepository->getById($productId, false, $storeId);
                $this->cart->addProduct($product, ['qty' => 1]);
                $addedCount++;
            }
            $this->cart->save();

            return $result->setData([
                'success' => true,
                'added' => $addedCount,
                'message' => (string) __('Added %1 item(s) to your cart.', $addedCount),
            ]);
        } catch (\Throwable $e) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
