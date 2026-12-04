<?php

namespace Plugin\UnivaPay\Tests\Service\Webhook;

use Eccube\Entity\Order;
use Eccube\Entity\Payment;
use Eccube\Repository\OrderRepository;
use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Service\Method\CreditCard;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\Webhook\ChargeWebhookHandler;
use Plugin\UnivaPay\Util\SDK;
use UnivaPay\Models\Charge;
use UnivaPay\Models\GenericMetadata;

class ChargeWebhookHandlerTest extends EccubeTestCase
{
    public function testOneTimeChargeFinalizesItsOrder()
    {
        $Payment = new Payment();
        $Payment->setMethodClass(CreditCard::class);
        $Order = new Order();
        $Order->setPayment($Payment);

        $metadata = new GenericMetadata();
        $metadata->addAdditionalProperty('orderNo', '42');
        $charge = new Charge();
        $charge->setId('chargeId');
        $charge->setMetadata($metadata);

        $sdk = $this->createMock(SDK::class);
        $sdk->method('getCharge')->with('chargeId')->willReturn($charge);

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->with(['order_no' => '42'])->willReturn($Order);

        $finalizer = $this->createMock(OrderPaymentFinalizer::class);
        $finalizer->expects($this->once())->method('finalize')->with($Order, $charge);

        $response = (new ChargeWebhookHandler($orders, $finalizer))->handle($this->payload(), $sdk);

        $this->assertSame('Successfully accepted', $response->getContent());
    }

    public function testSubscriptionChargeInPayloadIsIgnoredWithoutApiCall()
    {
        $sdk = $this->createMock(SDK::class);
        $sdk->expects($this->never())->method('getCharge');

        $response = $this->ignoringHandler()->handle($this->payload('subscriptionId'), $sdk);

        $this->assertSame('Ignored: subscription charge', $response->getContent());
    }

    public function testSubscriptionChargeFoundOnRefetchIsIgnored()
    {
        $charge = new Charge();
        $charge->setId('chargeId');
        $charge->setSubscriptionId('subscriptionId');

        $sdk = $this->createMock(SDK::class);
        $sdk->method('getCharge')->willReturn($charge);

        $response = $this->ignoringHandler()->handle($this->payload(), $sdk);

        $this->assertSame('Ignored: subscription charge', $response->getContent());
    }

    private function ignoringHandler(): ChargeWebhookHandler
    {
        $orders = $this->createMock(OrderRepository::class);
        $orders->expects($this->never())->method('findOneBy');
        $finalizer = $this->createMock(OrderPaymentFinalizer::class);
        $finalizer->expects($this->never())->method('finalize');

        return new ChargeWebhookHandler($orders, $finalizer);
    }

    private function payload(?string $subscriptionId = null): object
    {
        return (object) [
            'event' => 'charge_finished',
            'data' => (object) ['id' => 'chargeId', 'subscription_id' => $subscriptionId],
        ];
    }
}
