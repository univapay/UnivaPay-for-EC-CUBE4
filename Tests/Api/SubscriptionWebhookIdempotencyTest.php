<?php

namespace Plugin\UnivaPay\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Order;
use Eccube\Entity\Payment;
use Eccube\Repository\OrderRepository;
use Eccube\Service\MailService;
use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Controller\WebhookController;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\Method\CreditCard;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\SubscriptionOrderCreator;
use Plugin\UnivaPay\Util\SDK;
use Symfony\Component\HttpFoundation\Request;
use UnivaPay\Models\GenericMetadata;
use UnivaPay\Models\Subscription;

class SubscriptionWebhookIdempotencyTest extends EccubeTestCase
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
            ->willReturn(new class {
                public function getId()
                {
                    return 'subscriptionAssociatedChargeId';
                }

                public function getSubscriptionId()
                {
                    return 'subscriptionId';
                }
            });

        $sdk->expects($this->never())
            ->method('updateChargeMetaData');

        $controller = $this->controller($orders, $mail);

        $controller->expects($this->once())
            ->method('createSdk')
            ->willReturn($sdk);

        $response = $controller->hook(
            $this->request('subscription_payment')
        );

        $this->assertSame(200, $response->getStatusCode());

        $this->assertSame(
            'Order already created',
            $response->getContent()
        );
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
        $sdk->method('getLatestChargeBySubscriptionId')->willReturn(new class {
            public function getId()
            {
                return 'chargeId';
            }

            public function getSubscriptionId()
            {
                return 'subscriptionId';
            }
        });
        $sdk->expects($this->once())->method('getSubscription')->with('subscriptionId')->willReturn($subscription);

        $finalizer = $this->createMock(OrderPaymentFinalizer::class);
        $finalizer->expects($this->once())->method('finalizeSubscription')->with($parent, $subscription);

        $controller = $this->controller($orders, $this->createMock(MailService::class), null, null, $finalizer);
        $controller->method('createSdk')->willReturn($sdk);

        $this->assertSame(200, $controller->hook($this->request('subscription_payment'))->getStatusCode());
    }

    public function testUnrelatedEventNeverLooksUpOrCreatesAnOrder()
    {
        $orders = $this->createMock(OrderRepository::class);

        $orders->expects($this->never())
            ->method('findOneBy');

        $mail = $this->createMock(MailService::class);

        $mail->expects($this->never())
            ->method('sendOrderMail');

        $controller = $this->controller($orders, $mail);

        $controller->expects($this->never())
            ->method('createSdk');

        $response = $controller->hook(
            $this->request('refund_finished')
        );

        $this->assertSame(200, $response->getStatusCode());

        $this->assertSame(
            'Ignored: unrelated event',
            $response->getContent()
        );
    }

    private function controller(
        OrderRepository $orders,
        MailService $mail,
        ?SubscriptionOrderCreator $creator = null,
        ?EntityManagerInterface $em = null,
        ?OrderPaymentFinalizer $finalizer = null,
    ): WebhookController {
        $config = new Config();
        $config->setWebhookAuth(null);

        $configs = $this->createMock(ConfigRepository::class);

        $configs->expects($this->once())
            ->method('get')
            ->with(1)
            ->willReturn($config);

        $controller = $this->getMockBuilder(
            WebhookController::class
        )
            ->setConstructorArgs([
                $configs,
                $orders,
                $mail,
                $creator ?? $this->createMock(
                    SubscriptionOrderCreator::class
                ),
                $finalizer ?? $this->createMock(OrderPaymentFinalizer::class),
            ])
            ->setMethods(['createSdk'])
            ->getMock();

        $controller->setEntityManager(
            $em ?? $this->createMock(EntityManagerInterface::class)
        );

        return $controller;
    }

    private function request($event): Request
    {
        // Just mocking
        return Request::create(
            '/univapay/hook',
            'POST',
            [],
            [],
            [],
            [],
            json_encode([
                'event' => $event,
                'data' => [
                    'id' => 'subscriptionId',
                    'amount' => 100,
                ],
            ])
        );
    }
}
