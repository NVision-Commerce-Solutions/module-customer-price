<?php

namespace Commerce365\CustomerPrice\Model;

use Commerce365\CustomerPrice\Api\CustomerPriceInterface;
use Commerce365\CustomerPrice\Service\Cache\HighLevelCacheWrapper;
use Commerce365\CustomerPrice\Service\CurrentCustomer;
use Commerce365\CustomerPrice\Service\CurrentStore;
use Commerce365\CustomerPrice\Service\GetProductCollectionWithCustomerPrices;
use Exception;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class CustomerPrice implements CustomerPriceInterface
{
    public function __construct(
        private readonly GetProductCollectionWithCustomerPrices $getProductCollectionWithCustomerPrices,
        private readonly HighLevelCacheWrapper $highLevelCacheWrapper,
        private readonly CurrentCustomer $currentCustomer,
        private readonly CurrentStore $currentStore,
        private readonly LoggerInterface $logger,
        private readonly StoreManagerInterface $storeManager,
        private readonly int $maxProducts = 100
    ) {}

    /**
     * @param $productInfo
     * @param $storeId
     * @param $customerId
     * @param $productId
     * @return array
     */
    public function getCustomerPrice(
        $productInfo,
        $storeId,
        $customerId,
        $productId
    ) {
        $response = [];

        if (!$customerId) {
            return $response;
        }
        $storeId = $this->resolveStoreId($storeId);
        // The admin store (e.g. via rest/all/) has no website and would skip the website filter
        if (!$storeId) {
            return $response;
        }
        $this->currentCustomer->setId($customerId);
        $this->currentStore->setId($storeId);

        $productInfo = array_slice(
            array_values(array_unique(array_filter(array_map('intval', (array) $productInfo)))),
            0,
            $this->maxProducts
        );
        if (!$productInfo) {
            return $response;
        }
        $productCollection = $this->getProductCollectionWithCustomerPrices->execute($storeId, $productInfo, $customerId);

        try {
            foreach ($productCollection as $product) {
                $response[] = $this->highLevelCacheWrapper->get($product, (int) $productId);

            }
        } catch (Exception $e) {
            $this->logger->error($e->getMessage());
        }
        return $response;
    }

    /**
     * Accept the posted store only when it is an active store of the request's website.
     *
     * @param mixed $storeId
     * @return int
     */
    private function resolveStoreId($storeId): int
    {
        $requestStore = $this->storeManager->getStore();
        try {
            $store = $this->storeManager->getStore((int) $storeId);
        } catch (Exception) {
            return (int) $requestStore->getId();
        }
        if (!$store->isActive() || (int) $store->getWebsiteId() !== (int) $requestStore->getWebsiteId()) {
            return (int) $requestStore->getId();
        }

        return (int) $store->getId();
    }
}
