<?php

namespace Plugin\UnivaPay\Tests\Service;

use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Entity\Payment;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseException;
use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\Method\CreditCard;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\PurchaseFlow\Processor\UnivapayAmountSyncProcessor;
use Plugin\UnivaPay\Util\OrderItemsMetadata;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\UnivaPayApiException;
use UnivaPay\Models\Charge;
use UnivaPay\Models\ChargeStatus;
use UnivaPay\Models\GenericMetadata;
use UnivaPay\Models\Subscription;
use UnivaPay\Models\SubscriptionStatus;

class UnivapayAmountSyncProcessorTest extends EccubeTestCase
{
    /** @var SDK|\PHPUnit\Framework\MockObject\MockObject */
    private $sdk;

    private $itemsOfLastTemplate = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sdk = $this->createMock(SDK::class);
    }

    public function testTemplateAmountChangePatchesSubscription()
    {
        $Order = $this->template();
        $amount = OrderPaymentFinalizer::subscriptionAmount($Order);
        $this->sdk->method('getSubscription')->willReturn($this->subscription($amount + 100, SubscriptionStatus::CURRENT));
        $this->sdk->expects($this->once())->method('updateSubscription')->with('sub-1', $amount, null);

        $this->commit($Order);
    }

    public function testTemplateWithSameAmountAndItemsDoesNotPatch()
    {
        $Order = $this->template();
        $this->sdk->method('getSubscription')->willReturn($this->subscription(OrderPaymentFinalizer::subscriptionAmount($Order), SubscriptionStatus::CURRENT));
        $this->sdk->expects($this->never())->method('updateSubscription');

        $this->commit($Order);
    }

    public function testTemplateItemsChangePatchesMetadataOnly()
    {
        $Order = $this->template();
        $this->sdk->method('getSubscription')->willReturn($this->subscription(OrderPaymentFinalizer::subscriptionAmount($Order), SubscriptionStatus::CURRENT, ['productName: old']));
        $this->sdk->expects($this->once())->method('updateSubscription')->with('sub-1', null, OrderItemsMetadata::items($Order));

        $this->commit($Order);
    }

    public function testEndedSubscriptionKeepsItemsAsHistory()
    {
        $Order = $this->template();
        $this->sdk->method('getSubscription')->willReturn($this->subscription(OrderPaymentFinalizer::subscriptionAmount($Order), SubscriptionStatus::CANCELED, ['productName: old']));
        $this->sdk->expects($this->never())->method('updateSubscription');

        $this->commit($Order);
    }

    public function testEndedSubscriptionRefusesAmountChange()
    {
        $Order = $this->template();
        $this->sdk->method('getSubscription')->willReturn($this->subscription(1, SubscriptionStatus::CANCELED));
        $this->sdk->expects($this->never())->method('updateSubscription');

        $this->expectException(PurchaseException::class);
        $this->commit($Order);
    }

    public function testSubscriptionApiErrorRefusesSave()
    {
        $Order = $this->template();
        $this->sdk->method('getSubscription')->willReturn($this->subscription(1, SubscriptionStatus::CURRENT));
        $this->sdk->method('updateSubscription')->willThrowException(new UnivaPayApiException('HTTP 403 ForbiddenParameter'));

        $this->expectException(PurchaseException::class);
        $this->commit($Order);
    }

    public function testAuthorizedChargeAcceptsLowerTotal()
    {
        $Order = $this->chargedOrder();
        $this->sdk->method('getCharge')->willReturn($this->charge(ChargeStatus::AUTHORIZED, (int) $Order->getPaymentTotal() + 500));

        $this->commit($Order, (int) $Order->getPaymentTotal() + 500);
        $this->addToAssertionCount(1);
    }

    public function testAuthorizedChargeRefusesHigherTotal()
    {
        $Order = $this->chargedOrder();
        $this->sdk->method('getCharge')->willReturn($this->charge(ChargeStatus::AUTHORIZED, (int) $Order->getPaymentTotal() - 1));

        $this->expectException(PurchaseException::class);
        $this->commit($Order, (int) $Order->getPaymentTotal() - 1);
    }

    public static function lockedCharges(): array
    {
        return [
            // Literals: data providers run before the bundled SDK autoloader is registered
            'awaiting' => ['awaiting'],
            'paid' => ['successful'],
        ];
    }

    /**
     * @dataProvider lockedCharges
     */
    public function testLockedChargeRefusesTotalChange(string $status)
    {
        $Order = $this->chargedOrder();
        $this->sdk->method('getCharge')->willReturn($this->charge($status, (int) $Order->getPaymentTotal() + 500));

        $this->expectException(PurchaseException::class);
        $this->commit($Order, (int) $Order->getPaymentTotal() + 500);
    }

    public static function itemSyncedCharges(): array
    {
        // Literals: data providers run before the bundled SDK autoloader is registered
        return [
            'authorized' => ['authorized'],
            'awaiting' => ['awaiting'],
        ];
    }

    /**
     * @dataProvider itemSyncedCharges
     */
    public function testUnpaidChargeItemsChangeUpdatesMetadata(string $status)
    {
        $Order = $this->chargedOrder();
        $this->sdk->method('getCharge')->willReturn($this->charge($status, (int) $Order->getPaymentTotal()));
        $this->sdk->expects($this->once())->method('updateChargeItems')->with('ch-1', OrderItemsMetadata::items($Order));

        $this->commit($Order, null, true);
    }

    public function testPaidChargeKeepsItemsAsHistory()
    {
        $Order = $this->chargedOrder();
        $this->sdk->method('getCharge')->willReturn($this->charge('successful', (int) $Order->getPaymentTotal()));
        $this->sdk->expects($this->never())->method('updateChargeItems');

        $this->commit($Order, null, true);
    }

    public function testUnchangedTotalSkipsApi()
    {
        $Order = $this->chargedOrder();
        $this->sdk->expects($this->never())->method('getCharge');

        $this->commit($Order, (int) $Order->getPaymentTotal());
    }

    public function testNonUnivaPayOrderIsIgnored()
    {
        $Order = $this->createOrder($this->createCustomer());
        $this->sdk->expects($this->never())->method($this->anything());

        $this->commit($Order, 1);
    }

    private function commit(Order $Order, ?int $originTotal = null, bool $itemsChanged = false): void
    {
        $Origin = clone $Order;
        $Origin->setPaymentTotal($originTotal ?? $Order->getPaymentTotal());
        if ($itemsChanged) {
            $Origin->getOrderItems()->first()->setProductName('old name');
        }

        $sdk = $this->sdk;
        $processor = new class(static::getContainer()->get(ConfigRepository::class), $sdk) extends UnivapayAmountSyncProcessor {
            private $sdk;

            public function __construct(ConfigRepository $configRepository, SDK $sdk)
            {
                parent::__construct($configRepository);
                $this->sdk = $sdk;
            }

            protected function createSdk(Config $config): SDK
            {
                return $this->sdk;
            }
        };

        $processor->commit($Order, new PurchaseContext($Origin));
    }

    private function univaPayOrder(): Order
    {
        $Payment = new Payment();
        $Payment->setMethodClass(CreditCard::class);

        $Order = $this->createOrder($this->createCustomer());
        $Order->setPayment($Payment);

        return $Order;
    }

    private function template(): Order
    {
        $Order = $this->univaPayOrder();
        $Order->setUnivapayParentSubscriptionId('sub-1');
        $Order->setOrderStatus($this->entityManager->find(OrderStatus::class, UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE));
        $this->itemsOfLastTemplate = OrderItemsMetadata::items($Order);

        return $Order;
    }

    private function chargedOrder(): Order
    {
        $Order = $this->univaPayOrder();
        $Order->setUnivapayChargeId('ch-1');

        return $Order;
    }

    /**
     * Without $items the metadata matches the order built by template().
     */
    private function subscription(int $amount, string $status, ?array $items = null): Subscription
    {
        $subscription = new Subscription();
        $subscription->setAmount($amount);
        $subscription->setStatus($status);
        $metadata = new GenericMetadata();
        $metadata->addAdditionalProperty('items', $items ?? $this->itemsOfLastTemplate);
        $subscription->setMetadata($metadata);

        return $subscription;
    }

    private function charge(string $status, int $chargedAmount): Charge
    {
        $charge = new Charge();
        $charge->setStatus($status);
        $charge->setChargedAmount($chargedAmount);

        return $charge;
    }
}
