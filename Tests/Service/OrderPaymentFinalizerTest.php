<?php

namespace Plugin\UnivaPay\Tests\Service;

use Eccube\Entity\BaseInfo;
use Eccube\Entity\Master\OrderItemType;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Master\TaxType;
use Eccube\Entity\Order;
use Eccube\Entity\OrderItem;
use Eccube\Exception\ShoppingException;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use UnivaPay\Models\Charge;
use UnivaPay\Models\ChargeStatus;
use UnivaPay\Models\GenericMetadata;
use UnivaPay\Models\Subscription;

class OrderPaymentFinalizerTest extends EccubeTestCase
{
    /** @var OrderPaymentFinalizer */
    private $finalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finalizer = static::getContainer()->get(OrderPaymentFinalizer::class);
    }

    public static function completingStatuses(): array
    {
        return [
            'captured' => ['successful', OrderStatus::PAID],
            'authorized' => ['authorized', OrderStatus::NEW],
            'bank transfer awaiting' => ['awaiting', OrderStatus::NEW],
        ];
    }

    /**
     * @dataProvider completingStatuses
     */
    public function testCompletesFrozenOrder(string $chargeStatus, int $orderStatus)
    {
        $Order = $this->createFrozenOrder();
        $stock = $this->firstStock($Order);

        $this->assertTrue($this->finalizer->finalize($Order, $this->chargeFor($Order, $chargeStatus)));

        $this->assertSame($orderStatus, $Order->getOrderStatus()->getId());
        $this->assertSame('ch-1', $Order->getUnivapayChargeId());
        $this->assertNotNull($Order->getOrderDate());
        $this->assertSame($stock - $this->firstQuantity($Order), $this->firstStock($Order));
    }

    public function testOrderMailIsRecordedInMailHistory()
    {
        static::getContainer()->get('twig')->addGlobal('BaseInfo', $this->entityManager->find(BaseInfo::class, 1));
        $Order = $this->createFrozenOrder();

        $this->finalizer->finalize($Order, $this->chargeFor($Order, ChargeStatus::SUCCESSFUL));

        $count = $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM dtb_mail_history WHERE order_id = ?', [$Order->getId()]);
        $this->assertSame(1, (int) $count);
    }

    public function testSecondCallIsNoOp()
    {
        $Order = $this->createFrozenOrder();
        $charge = $this->chargeFor($Order, ChargeStatus::SUCCESSFUL);
        $this->finalizer->finalize($Order, $charge);
        $stock = $this->firstStock($Order);

        $this->assertFalse($this->finalizer->finalize($Order, $charge));
        $this->assertSame($stock, $this->firstStock($Order));
    }

    public function testAwaitingOrderBecomesPaidLater()
    {
        $Order = $this->createFrozenOrder();
        $this->finalizer->finalize($Order, $this->chargeFor($Order, ChargeStatus::AWAITING));

        $this->assertFalse($this->finalizer->finalize($Order, $this->chargeFor($Order, ChargeStatus::SUCCESSFUL)));
        $this->assertSame(OrderStatus::PAID, $Order->getOrderStatus()->getId());
        $this->assertNotNull($Order->getPaymentDate());
    }

    public static function rejectedCharges(): array
    {
        return [
            'tampered amount' => [fn (Charge $c) => $c->setRequestedAmount(1)],
            'other order' => [fn (Charge $c) => $c->setMetadata(self::metadata('other'))],
            'still pending' => [fn (Charge $c) => $c->setStatus('pending')],
            'failed' => [fn (Charge $c) => $c->setStatus('failed')],
        ];
    }

    /**
     * @dataProvider rejectedCharges
     */
    public function testLeavesOrderPending(callable $tamper)
    {
        $Order = $this->createFrozenOrder();
        $charge = $this->chargeFor($Order, ChargeStatus::SUCCESSFUL);
        $tamper($charge);

        $this->assertFalse($this->finalizer->finalize($Order, $charge));
        $this->assertSame(OrderStatus::PENDING, $Order->getOrderStatus()->getId());
        $this->assertNull($Order->getUnivapayChargeId());
    }

    public function testUnfrozenOrderIsLeftForAdmin()
    {
        $Order = $this->createFrozenOrder();
        $Order->setOrderStatus($this->entityManager->find(OrderStatus::class, OrderStatus::PROCESSING));
        $this->entityManager->flush();

        $this->assertFalse($this->finalizer->finalize($Order, $this->chargeFor($Order, ChargeStatus::SUCCESSFUL)));
        $this->assertSame(OrderStatus::PROCESSING, $Order->getOrderStatus()->getId());
    }

    public function testStockMayGoNegative()
    {
        $Order = $this->createFrozenOrder();
        $Stock = $Order->getProductOrderItems()[0]->getProductClass()->getProductStock();
        $Stock->setStock(0);
        $Order->getProductOrderItems()[0]->getProductClass()->setStockUnlimited(false)->setStock(0);
        $this->entityManager->flush();

        $this->assertTrue($this->finalizer->finalize($Order, $this->chargeFor($Order, ChargeStatus::SUCCESSFUL)));
        $this->assertLessThan(0, $this->firstStock($Order));
    }

    public function testCoreShoppingFlowStillRefusesOversell()
    {
        $Order = $this->createFrozenOrder();
        $Order->getProductOrderItems()[0]->getProductClass()->getProductStock()->setStock(0);
        $this->entityManager->flush();

        $this->expectException(ShoppingException::class);
        static::getContainer()->get('eccube.purchase.flow.shopping')->prepare($Order, new PurchaseContext());
    }

    public function testLinksFrozenSubscriptionParent()
    {
        $Order = $this->createFrozenOrder();
        $Order->setAddPoint(100);
        $stock = $this->firstStock($Order);

        $this->assertTrue($this->finalizer->finalizeSubscription($Order, $this->subscriptionFor($Order)));

        $this->assertSame(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE, $Order->getOrderStatus()->getId());
        $this->assertSame('sub-1', $Order->getUnivapayParentSubscriptionId());
        $this->assertEquals(0, $Order->getAddPoint());
        $this->assertSame($stock, $this->firstStock($Order), 'child orders reduce stock, not the subscription order template');
        $this->assertFalse($this->finalizer->finalizeSubscription($Order, $this->subscriptionFor($Order)));
    }

    public static function rejectedSubscriptions(): array
    {
        return [
            'tampered amount' => [fn (Subscription $s) => $s->setAmount(1)],
            'tampered initial amount' => [fn (Subscription $s) => $s->setInitialAmount(1)],
            'other order' => [fn (Subscription $s) => $s->setMetadata(self::metadata('other', 'subscriptionOrderNo'))],
            'unpaid' => [fn (Subscription $s) => $s->setStatus('unpaid')],
        ];
    }

    /**
     * @dataProvider rejectedSubscriptions
     */
    public function testLeavesSubscriptionParentPending(callable $tamper)
    {
        $Order = $this->createFrozenOrder();
        $subscription = $this->subscriptionFor($Order);
        $tamper($subscription);

        $this->assertFalse($this->finalizer->finalizeSubscription($Order, $subscription));
        $this->assertSame(OrderStatus::PENDING, $Order->getOrderStatus()->getId());
        $this->assertNull($Order->getUnivapayParentSubscriptionId());
    }

    private function subscriptionFor(Order $Order): Subscription
    {
        $subscription = new Subscription();
        $subscription->setId('sub-1');
        $subscription->setStatus('current');
        $subscription->setAmount(OrderPaymentFinalizer::subscriptionAmount($Order));
        $subscription->setInitialAmount((int) $Order->getPaymentTotal());
        $subscription->setCurrency($Order->getCurrencyCode());
        $subscription->setMetadata(self::metadata($Order->getOrderNo(), 'subscriptionOrderNo'));

        return $subscription;
    }

    public function testSubscriptionAmountAddsBackFirstChargeDiscountsAndPoints()
    {
        $Order = new Order();
        $Order->setPaymentTotal(1000);
        $Order->addOrderItem($this->item(OrderItemType::DISCOUNT, TaxType::TAXATION, -300));
        $Order->addOrderItem($this->item(OrderItemType::DISCOUNT, TaxType::NON_TAXABLE, -100));
        $Order->addOrderItem($this->item(OrderItemType::POINT, TaxType::NON_TAXABLE, -200));

        $this->assertSame(1600, OrderPaymentFinalizer::subscriptionAmount($Order));
    }

    private function item(int $typeId, int $taxTypeId, int $price): OrderItem
    {
        $Item = new OrderItem();
        $Item->setOrderItemType($this->entityManager->find(OrderItemType::class, $typeId));
        $Item->setTaxType($this->entityManager->find(TaxType::class, $taxTypeId));
        $Item->setPrice($price);
        $Item->setTax(0);
        $Item->setQuantity(1);

        return $Item;
    }

    private function createFrozenOrder(): Order
    {
        $Order = $this->createOrder($this->createCustomer());
        $Order->setOrderStatus($this->entityManager->find(OrderStatus::class, OrderStatus::PENDING));
        $Order->setOrderNo((string) $Order->getId());
        $Order->setOrderDate(null);
        $Order->setUsePoint(0);
        $ProductClass = $Order->getProductOrderItems()[0]->getProductClass();
        $ProductClass->setStockUnlimited(false);
        $ProductClass->getProductStock()->setStock(100);
        $ProductClass->setStock(100);
        $this->entityManager->flush();

        return $Order;
    }

    private function chargeFor(Order $Order, string $status): Charge
    {
        $charge = new Charge();
        $charge->setId('ch-1');
        $charge->setStatus($status);
        $charge->setRequestedAmount((int) $Order->getPaymentTotal());
        $charge->setRequestedCurrency($Order->getCurrencyCode());
        $charge->setMetadata(self::metadata($Order->getOrderNo()));

        return $charge;
    }

    private static function metadata(string $orderNo, string $key = 'orderNo'): GenericMetadata
    {
        $metadata = new GenericMetadata();
        $metadata->addAdditionalProperty($key, $orderNo);

        return $metadata;
    }

    private function firstStock(Order $Order): int
    {
        $Stock = $Order->getProductOrderItems()[0]->getProductClass()->getProductStock();
        $this->entityManager->refresh($Stock);

        return (int) $Stock->getStock();
    }

    private function firstQuantity(Order $Order): int
    {
        return (int) $Order->getProductOrderItems()[0]->getQuantity();
    }
}
