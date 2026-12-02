<?php

namespace Plugin\UnivaPay\Service\PurchaseFlow\Processor;

use Doctrine\DBAL\LockMode;
use Eccube\Entity\ItemHolderInterface;
use Eccube\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseProcessor;
use Plugin\UnivaPay\Service\PurchaseFlow\PaidOrderPurchaseContext;
use Plugin\UnivaPay\Util\UnivaPayLogger;

/**
 * Decorates core's shopping-flow StockReduceProcessor. Same behaviour, except stock may go negative for a
 * PaidOrderPurchaseContext: UnivaPay already charged, so the order must be recorded and the admin decides
 * whether to ship or cancel. Cancel restores stock via core rollback.
 */
class PaidOrderStockReduceProcessor implements PurchaseProcessor
{
    private $inner;
    private $entityManager;

    public function __construct(PurchaseProcessor $inner, EntityManagerInterface $entityManager)
    {
        $this->inner = $inner;
        $this->entityManager = $entityManager;
    }

    public function commit(ItemHolderInterface $target, PurchaseContext $context)
    {
        $this->inner->commit($target, $context);
    }

    public function rollback(ItemHolderInterface $itemHolder, PurchaseContext $context)
    {
        $this->inner->rollback($itemHolder, $context);
    }

    public function prepare(ItemHolderInterface $itemHolder, PurchaseContext $context)
    {
        if (!$context instanceof PaidOrderPurchaseContext) {
            $this->inner->prepare($itemHolder, $context);

            return;
        }

        if (!$itemHolder instanceof Order) {
            return;
        }

        foreach ($itemHolder->getProductOrderItems() as $item) {
            $ProductClass = $item->getProductClass();
            if ($ProductClass->isStockUnlimited()) {
                continue;
            }

            $ProductStock = $ProductClass->getProductStock();
            $this->entityManager->lock($ProductStock, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($ProductStock);

            $stock = $ProductStock->getStock() - $item->getQuantity();
            $ProductStock->setStock($stock);
            $ProductClass->setStock($stock);

            if ($stock < 0) {
                UnivaPayLogger::get()->warning('Paid order reduced stock below zero', [
                    'order_id' => $itemHolder->getId(),
                    'parent_subscription_id' => $itemHolder->getUnivapayParentSubscriptionId(),
                    'product_class_id' => $ProductClass->getId(),
                    'stock' => $stock,
                ]);
            }
        }
    }
}
