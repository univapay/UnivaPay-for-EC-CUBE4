<?php

namespace Plugin\UnivaPay\Tests\Service\Webhook;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Entity\Payment;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Repository\OrderRepository;
use Eccube\Service\MailService;
use Eccube\Service\OrderStateMachine;
use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Service\Method\CreditCard;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\SubscriptionOrderCreator;
use Plugin\UnivaPay\Service\Webhook\SubscriptionWebhookHandler;
use Plugin\UnivaPay\Util\SDK;
use UnivaPay\Models\GenericMetadata;
use UnivaPay\Models\Subscription;
use UnivaPay\Models\SubscriptionStatus;

class SubscriptionWebhookHandlerTest extends EccubeTestCase
{
    public function testRepeatNotificationDoesNotSendMailOrUpdateChargeMetadata()
    {
        $existing = new Order();

        $orders = $this->createMock(OrderRepository::class);
        $orders->expects($this->exactly(2))
            ->method('findOneBy')
            ->withConsecutive(
                [['univa_pay_parent_subscription_id' => 'subscriptionId']],
                [['univa_pay_charge_id' => 'subscriptionAssociatedChargeId']]
            )
            ->willReturn($existing);

        $mail = $this->createMock(MailService::class);
        $mail->expects($this->never())->method('sendOrderMail');

        $sdk = $this->createMock(SDK::class);
        $sdk->expects($this->once())
            ->method('getLatestChargeBySubscriptionId')
            ->with('subscriptionId')
            ->willReturn($this->charge('subscriptionAssociatedChargeId'));
        $sdk->expects($this->never())->method('updateChargeMetaData');

        $response = $this->handler($orders, $mail)->handleCharge($this->payload('subscription_payment'), $sdk);

        $this->assertSame('Order already created', $response->getContent());
    }

    public function testFirstPaymentLinksParentWhoseBrowserNeverCameBack()
    {
        $Payment = new Payment();
        $Payment->setMethodClass(CreditCard::class);
        $parent = new Order();
        $parent->setPayment($Payment);

        $metadata = new GenericMetadata();
        $metadata->addAdditionalProperty('subscriptionOrderNo', '42');
        $subscription = new Subscription();
        $subscription->setMetadata($metadata);

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturnCallback(
            fn (array $criteria) => ($criteria['order_no'] ?? null) === '42' ? $parent : null
        );

        $sdk = $this->createMock(SDK::class);
        $sdk->method('getLatestChargeBySubscriptionId')->willReturn($this->charge('chargeId'));
        $sdk->expects($this->once())->method('getSubscription')->with('subscriptionId')->willReturn($subscription);

        $finalizer = $this->createMock(OrderPaymentFinalizer::class);
        $finalizer->expects($this->once())->method('finalizeSubscription')->with($parent, $subscription);

        $response = $this->handler($orders, null, null, null, $finalizer)
            ->handleCharge($this->payload('subscription_payment'), $sdk);

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testCompletedSubscriptionMarksTemplateCompleteWithoutStateMachine()
    {
        $active = new OrderStatus();
        $active->setId(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE);
        $parent = new Order();
        $parent->setOrderStatus($active);

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturn($parent);

        $subscription = new Subscription();
        $subscription->setStatus(SubscriptionStatus::COMPLETED);
        $sdk = $this->createMock(SDK::class);
        $sdk->method('getSubscription')->willReturn($subscription);

        $complete = new OrderStatus();
        $complete->setId(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_COMPLETE);
        $statuses = $this->createMock(OrderStatusRepository::class);
        $statuses->method('find')->with(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_COMPLETE)->willReturn($complete);

        $stateMachine = $this->createMock(OrderStateMachine::class);
        $stateMachine->expects($this->never())->method('apply');

        $this->handler($orders, null, null, null, null, $stateMachine, $statuses)
            ->stop($this->payload('subscription_completed'), $sdk);

        $this->assertSame($complete, $parent->getOrderStatus());
    }

    public function testCanceledSubscriptionStopsOrderTemplateWithoutDuplicatingChildOrder()
    {
        $parent = new Order();
        $existing = new Order();

        $orders = $this->createMock(OrderRepository::class);
        $orders->method('findOneBy')->willReturnCallback(
            fn (array $criteria) => isset($criteria['univa_pay_charge_id']) ? $existing : $parent
        );

        $subscription = new Subscription();
        $subscription->setStatus(SubscriptionStatus::CANCELED);

        $sdk = $this->createMock(SDK::class);
        $sdk->method('getLatestChargeBySubscriptionId')->willReturn($this->charge('chargeId'));
        $sdk->method('getSubscription')->willReturn($subscription);

        $cancel = new OrderStatus();
        $statuses = $this->createMock(OrderStatusRepository::class);
        $statuses->method('find')->with(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_CANCEL)->willReturn($cancel);

        $stateMachine = $this->createMock(OrderStateMachine::class);
        $stateMachine->method('can')->willReturn(true);
        $stateMachine->expects($this->once())->method('apply')->with($parent, $cancel);

        $handler = $this->handler($orders, null, null, null, null, $stateMachine, $statuses);
        $payload = $this->payload('subscription_canceled');

        $this->assertSame('Order already created', $handler->handleCharge($payload, $sdk)->getContent());
        $handler->stop($payload, $sdk);
    }

    private function handler(
        OrderRepository $orders,
        ?MailService $mail = null,
        ?SubscriptionOrderCreator $creator = null,
        ?EntityManagerInterface $em = null,
        ?OrderPaymentFinalizer $finalizer = null,
        ?OrderStateMachine $stateMachine = null,
        ?OrderStatusRepository $statuses = null,
    ): SubscriptionWebhookHandler {
        return new SubscriptionWebhookHandler(
            $em ?? $this->createMock(EntityManagerInterface::class),
            $orders,
            $mail ?? $this->createMock(MailService::class),
            $creator ?? $this->createMock(SubscriptionOrderCreator::class),
            $finalizer ?? $this->createMock(OrderPaymentFinalizer::class),
            $stateMachine ?? $this->createMock(OrderStateMachine::class),
            $statuses ?? $this->createMock(OrderStatusRepository::class)
        );
    }

    private function charge(string $id): object
    {
        return new class($id) {
            private $id;

            public function __construct(string $id)
            {
                $this->id = $id;
            }

            public function getId()
            {
                return $this->id;
            }

            public function getSubscriptionId()
            {
                return 'subscriptionId';
            }

            public function getRequestedAmount()
            {
                return 100;
            }

            public function getStatus()
            {
                return 'successful';
            }
        };
    }

    private function payload(string $event): object
    {
        return (object) ['event' => $event, 'data' => (object) ['id' => 'subscriptionId']];
    }
}
