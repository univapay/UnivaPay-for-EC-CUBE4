<?php

namespace Plugin\UnivaPay\Tests\Web;

use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Tests\Web\AbstractWebTestCase;
use Plugin\UnivaPay\Controller\PaymentController;

class PaymentControllerTest extends AbstractWebTestCase
{
    public function testCompleteAfterWebhookFinishedFirst()
    {
        // Webhook already completed the order and deleted the cart
        $Order = $this->createOrderWithStatus(OrderStatus::PAID);
        $Order->setUnivapayChargeId('ch-1');
        $this->entityManager->flush();
        $this->freezeInSession($Order);

        $this->client->request('POST', $this->generateUrl('univa_pay_payment_complete'), ['charge_id' => 'ch-1', '_token' => 'dummy']);

        $this->assertTrue($this->client->getResponse()->isRedirect($this->generateUrl('shopping_complete')));
    }

    public function testCompleteNeedsOrderFrozenByThisSession()
    {
        $Order = $this->createOrderWithStatus(OrderStatus::PAID);
        $Order->setUnivapayChargeId('ch-1');
        $this->entityManager->flush();

        $this->client->request('POST', $this->generateUrl('univa_pay_payment_complete'), ['charge_id' => 'ch-1', '_token' => 'dummy']);

        $this->assertTrue($this->client->getResponse()->isRedirect($this->generateUrl('shopping_error')));
    }

    public function testUnfreezeReturnsOrderToDraft()
    {
        $Order = $this->createOrderWithStatus(OrderStatus::PENDING);
        $this->freezeInSession($Order);

        $this->client->request('POST', $this->generateUrl('univa_pay_payment_unfreeze'), ['_token' => 'dummy']);

        $this->entityManager->refresh($Order);
        $this->assertSame(OrderStatus::PROCESSING, $Order->getOrderStatus()->getId());
    }

    private function createOrderWithStatus(int $status): Order
    {
        $Order = $this->createOrder($this->createCustomer());
        $Order->setOrderStatus($this->entityManager->find(OrderStatus::class, $status));
        $this->entityManager->flush();

        return $Order;
    }

    private function freezeInSession(Order $Order): void
    {
        $session = $this->createSession($this->client);
        $session->set(PaymentController::SESSION_FROZEN_ORDER_ID, $Order->getId());
        $session->save();
    }
}
