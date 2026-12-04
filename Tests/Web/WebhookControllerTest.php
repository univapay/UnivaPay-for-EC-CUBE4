<?php

namespace Plugin\UnivaPay\Tests\Web;

use Eccube\Tests\EccubeTestCase;
use Plugin\UnivaPay\Controller\WebhookController;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\Webhook\ChargeWebhookHandler;
use Plugin\UnivaPay\Service\Webhook\SubscriptionWebhookHandler;
use Plugin\UnivaPay\Util\SDK;
use Symfony\Component\HttpFoundation\Request;

class WebhookControllerTest extends EccubeTestCase
{
    public function testHandlerFailureAnswers503ForRetry()
    {
        $charges = $this->createMock(ChargeWebhookHandler::class);
        $charges->method('handle')->willThrowException(new \RuntimeException('API down'));

        $controller = $this->controller($charges, $this->createMock(SubscriptionWebhookHandler::class));
        $controller->method('createSdk')->willReturn($this->createMock(SDK::class));

        $this->assertSame(503, $controller->hook($this->request('charge_finished'))->getStatusCode());
    }

    public function testSubscriptionCreatedIsIgnored()
    {
        $this->assertIgnored('subscription_created');
    }

    public function testUnrelatedEventIsIgnored()
    {
        $this->assertIgnored('refund_finished');
    }

    private function assertIgnored(string $event): void
    {
        $charges = $this->createMock(ChargeWebhookHandler::class);
        $charges->expects($this->never())->method('handle');
        $subscriptions = $this->createMock(SubscriptionWebhookHandler::class);
        $subscriptions->expects($this->never())->method('handleCharge');

        $controller = $this->controller($charges, $subscriptions);
        $controller->expects($this->never())->method('createSdk');

        $response = $controller->hook($this->request($event));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Ignored: unrelated event', $response->getContent());
    }

    private function controller(ChargeWebhookHandler $charges, SubscriptionWebhookHandler $subscriptions): WebhookController
    {
        $config = new Config();
        $config->setWebhookAuth(null);

        $configs = $this->createMock(ConfigRepository::class);
        $configs->method('get')->with(1)->willReturn($config);

        return $this->getMockBuilder(WebhookController::class)
            ->setConstructorArgs([$configs, $charges, $subscriptions])
            ->setMethods(['createSdk'])
            ->getMock();
    }

    private function request(string $event): Request
    {
        return Request::create('/univapay/hook', 'POST', [], [], [], [], json_encode([
            'event' => $event,
            'data' => ['id' => 'chargeId'],
        ]));
    }
}
