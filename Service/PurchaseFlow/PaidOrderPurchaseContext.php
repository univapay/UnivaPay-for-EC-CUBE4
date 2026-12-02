<?php

namespace Plugin\UnivaPay\Service\PurchaseFlow;

use Eccube\Service\PurchaseFlow\PurchaseContext;

/**
 * Marks a purchase flow run for an order UnivaPay has already charged.
 * PaidOrderStockReduceProcessor lets stock go negative only for this context.
 */
class PaidOrderPurchaseContext extends PurchaseContext
{
}
