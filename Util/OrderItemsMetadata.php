<?php

namespace Plugin\UnivaPay\Util;

use Eccube\Entity\Order;

class OrderItemsMetadata
{
    public static function items(Order $Order): array
    {
        $items = [];
        foreach ($Order->getOrderItems() as $item) {
            $items[] = sprintf('productName: %s, price: %s, quantity: %s', $item->getProductName(), $item->getTotalPrice(), $item->getQuantity());
        }

        return $items;
    }
}
