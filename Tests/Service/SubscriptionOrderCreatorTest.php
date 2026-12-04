<?php

namespace Plugin\UnivaPay\Tests\Service;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Master\OrderItemType;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Master\TaxType;
use Eccube\Entity\Order;
use Eccube\Entity\OrderItem;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Repository\OrderRepository;
use Eccube\Service\OrderHelper;
use Eccube\Service\PurchaseFlow\Processor\AddPointProcessor;
use Eccube\Service\PurchaseFlow\Processor\OrderNoProcessor;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use PHPUnit\Framework\TestCase;
use Plugin\UnivaPay\Service\SubscriptionOrderCreator;
use UnivaPay\Models\Charge;

class SubscriptionOrderCreatorTest extends TestCase
{
    private $em;
    private $statuses;
    private $flow;
    private $helper;
    private $orderNo;
    private $points;
    private $orders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->statuses = $this->createMock(OrderStatusRepository::class);
        $this->flow = $this->createMock(PurchaseFlow::class);
        $this->helper = $this->createMock(OrderHelper::class);
        $this->orderNo = $this->createMock(OrderNoProcessor::class);
        $this->points = $this->createMock(AddPointProcessor::class);
        $this->orders = $this->createMock(OrderRepository::class);
        $this->orders->method('matching')->willReturn(new ArrayCollection([new Order()]));
    }

    public static function paymentEvents(): array
    {
        return [
            'successful charge' => [
                'subscription_payment',
                OrderStatus::PAID,
            ],
            'failed charge' => [
                'subscription_failure',
                OrderStatus::CANCEL,
            ],
        ];
    }

    /**
     * @dataProvider paymentEvents
     */
    public function testCreatesChildOrderAndRunsPurchaseFlow(
        string $event,
        int $expectedStatusId,
    ): void {
        $parent = $this->parentOrder();
        $charge = $this->charge('subscriptionAssociatedChargeId');
        $status = $this->createMock(OrderStatus::class);

        $this->statuses->expects($this->once())
            ->method('find')
            ->with($expectedStatusId)
            ->willReturn($status);

        $this->points->expects($this->once())
            ->method('validate')
            ->with(
                $this->isInstanceOf(Order::class),
                $this->isInstanceOf(PurchaseContext::class)
            );

        $this->helper->expects($this->once())
            ->method('createPreOrderId')
            ->willReturn('preOrderId');

        $runsPurchaseFlow = $event === 'subscription_payment';

        $this->flow->expects($runsPurchaseFlow ? $this->once() : $this->never())
            ->method('prepare')
            ->with(
                $this->isInstanceOf(Order::class),
                $this->isInstanceOf(PurchaseContext::class)
            );

        $this->flow->expects($runsPurchaseFlow ? $this->once() : $this->never())
            ->method('commit')
            ->with(
                $this->isInstanceOf(Order::class),
                $this->isInstanceOf(PurchaseContext::class)
            );

        $persistedOrder = null;

        $this->em->expects($this->once())
            ->method('persist')
            ->with(
                $this->callback(function ($order) use (&$persistedOrder) {
                    $persistedOrder = $order;

                    return $order instanceof Order;
                })
            );

        $this->em->expects($this->exactly(2))
            ->method('flush');

        $this->orderNo->expects($this->once())
            ->method('process')
            ->with(
                $this->isInstanceOf(Order::class),
                $this->isInstanceOf(PurchaseContext::class)
            );

        $child = $this->creator()->create(
            $parent,
            $charge,
            1200,
            $event
        );

        $this->assertNotSame($parent, $child);
        $this->assertSame($persistedOrder, $child);

        $this->assertSame(
            'subscriptionId',
            $child->getUnivapayParentSubscriptionId()
        );

        $this->assertSame(
            'subscriptionAssociatedChargeId',
            $child->getUnivapayChargeId()
        );

        $this->assertEquals(1200, $child->getSubtotal());
        $this->assertEquals(0, $child->getDiscount());
        $this->assertEquals(1200, $child->getTotal());
        $this->assertEquals(1200, $child->getPaymentTotal());

        $this->assertSame(
            'preOrderId',
            $child->getPreOrderId()
        );

        $this->assertSame($status, $child->getOrderStatus());

        $this->assertInstanceOf(
            \DateTimeInterface::class,
            $child->getPaymentDate()
        );

        if (!$runsPurchaseFlow) {
            $this->assertInstanceOf(
                \DateTimeInterface::class,
                $child->getOrderDate()
            );
        }

        $this->assertNull($parent->getUnivapayChargeId());
        $this->assertEquals(1000, $parent->getTotal());
        $this->assertEquals(1100, $parent->getSubtotal());
        $this->assertEquals(100, $parent->getDiscount());
    }

    public function testFirstChargeKeepsParentDiscountAndPoints(): void
    {
        $this->orders = $this->createMock(OrderRepository::class);
        $this->orders->method('matching')->willReturn(new ArrayCollection());
        $this->statuses->method('find')->willReturn($this->createMock(OrderStatus::class));

        $parent = $this->parentOrder();
        $parent->setUsePoint(100);

        $child = $this->creator()->create(
            $parent,
            $this->charge('firstChargeId'),
            1000,
            'subscription_payment'
        );

        $this->assertEquals(1100, $child->getSubtotal());
        $this->assertEquals(100, $child->getDiscount());
        $this->assertEquals(100, $child->getUsePoint());
        $this->assertEquals(1000, $child->getTotal());
    }

    public function testRecurringChargeDropsDiscountAndPoints(): void
    {
        $this->statuses->method('find')->willReturn($this->createMock(OrderStatus::class));

        $parent = $this->parentOrder();
        $parent->setUsePoint(100);

        $child = $this->creator()->create(
            $parent,
            $this->charge('secondChargeId'),
            1200,
            'subscription_payment'
        );

        $this->assertEquals(0, $child->getDiscount());
        $this->assertEquals(0, $child->getUsePoint());
    }

    public function testRecurringSubtotalExcludesFirstChargePoints(): void
    {
        $this->statuses->method('find')->willReturn($this->createMock(OrderStatus::class));

        // 1100 products - 100 discount - 100 points = 900 paid at checkout
        $parent = $this->parentOrder();
        $parent->setTotal(900);
        $parent->setUsePoint(100);
        $parent->addOrderItem($this->item(OrderItemType::POINT, TaxType::NON_TAXABLE, -100));

        $child = $this->creator()->create(
            $parent,
            $this->charge('secondChargeId'),
            1100,
            'subscription_payment'
        );

        $this->assertEquals(1100, $child->getSubtotal());
        $this->assertEquals(1100, $child->getTotal());
    }

    public function testRejectsUnsupportedEventWithoutSideEffects(): void
    {
        $this->expectNoSideEffects();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Unsupported subscription event'
        );

        $this->creator()->create(
            $this->parentOrder(),
            $this->charge('subscriptionAssociatedChargeId'),
            1200,
            'charge_updated'
        );
    }

    public function testRejectsNegativeAmountWithoutSideEffects(): void
    {
        $this->expectNoSideEffects();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid subscription charge'
        );

        $this->creator()->create(
            $this->parentOrder(),
            $this->charge('subscriptionAssociatedChargeId'),
            -1,
            'subscription_payment'
        );
    }

    public function testRejectsMissingChargeIdWithoutSideEffects(): void
    {
        $this->expectNoSideEffects();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid subscription charge'
        );

        $this->creator()->create(
            $this->parentOrder(),
            new Charge(),
            1200,
            'subscription_payment'
        );
    }

    public function testMissingOrderStatusThrowsAnException(): void
    {
        $this->statuses->expects($this->once())
            ->method('find')
            ->with(OrderStatus::PAID)
            ->willReturn(null);

        // Current implementation persists before status lookup.
        $this->em->expects($this->once())
            ->method('persist');

        $this->em->expects($this->once())
            ->method('flush');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Subscription order status not found'
        );

        $this->creator()->create(
            $this->parentOrder(),
            $this->charge('subscriptionAssociatedChargeId'),
            1200,
            'subscription_payment'
        );
    }

    public function testPurchaseFlowFailureStopsBeforePersistence(): void
    {
        $this->flow->expects($this->once())
            ->method('prepare')
            ->willThrowException(
                new \RuntimeException('prepare failed')
            );

        $this->flow->expects($this->never())
            ->method('commit');

        $this->em->expects($this->never())
            ->method('persist');

        $this->em->expects($this->never())
            ->method('flush');

        $this->orderNo->expects($this->never())
            ->method('process');

        $this->statuses->expects($this->never())
            ->method('find');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('prepare failed');

        $this->creator()->create(
            $this->parentOrder(),
            $this->charge('subscriptionAssociatedChargeId'),
            1200,
            'subscription_payment'
        );
    }

    private function expectNoSideEffects(): void
    {
        $this->em->expects($this->never())->method('persist');
        $this->em->expects($this->never())->method('flush');

        $this->flow->expects($this->never())->method('prepare');
        $this->flow->expects($this->never())->method('commit');

        $this->points->expects($this->never())->method('validate');

        $this->orderNo->expects($this->never())->method('process');

        $this->helper->expects($this->never())
            ->method('createPreOrderId');

        $this->statuses->expects($this->never())->method('find');
    }

    private function parentOrder(): Order
    {
        if (!method_exists(
            Order::class,
            'setUnivapayParentSubscriptionId'
        )) {
            $this->markTestSkipped(
                'UnivaPay OrderTrait is not loaded. '
                    .'EC-CUBE generated entity proxies are required.'
            );
        }

        $parent = new Order();

        $parent->setUnivapayParentSubscriptionId(
            'subscriptionId'
        );

        $parent->setSubtotal(1100);
        $parent->setTotal(1000);
        $parent->setDiscount(100);
        $parent->addOrderItem($this->item(OrderItemType::DISCOUNT, TaxType::TAXATION, -100));

        return $parent;
    }

    private function item(int $typeId, int $taxTypeId, int $price): OrderItem
    {
        $type = new OrderItemType();
        $type->setId($typeId);
        $taxType = new TaxType();
        $taxType->setId($taxTypeId);

        $Item = new OrderItem();
        $Item->setOrderItemType($type);
        $Item->setTaxType($taxType);
        $Item->setPrice($price);
        $Item->setTax(0);
        $Item->setQuantity(1);

        return $Item;
    }

    private function charge(string $id): Charge
    {
        $charge = new Charge();
        $charge->setId($id);

        return $charge;
    }

    private function creator(): SubscriptionOrderCreator
    {
        return new SubscriptionOrderCreator(
            $this->em,
            $this->statuses,
            $this->flow,
            $this->helper,
            $this->orderNo,
            $this->points,
            $this->orders
        );
    }
}
