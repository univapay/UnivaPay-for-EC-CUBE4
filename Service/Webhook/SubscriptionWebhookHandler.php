<?php

namespace Plugin\UnivaPay\Service\Webhook;

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Order;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Repository\OrderRepository;
use Eccube\Service\MailService;
use Eccube\Service\OrderStateMachine;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\SubscriptionOrderCreator;
use Plugin\UnivaPay\Util\ChargeOrderDuplicationPrevention;
use Plugin\UnivaPay\Util\PaymentMethodChecker;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\SubscriptionMetadata;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use Symfony\Component\HttpFoundation\Response;
use UnivaPay\Models\ChargeStatus;
use UnivaPay\Models\Subscription;
use UnivaPay\Models\SubscriptionStatus;

class SubscriptionWebhookHandler
{
    private $entityManager;
    private $orderRepository;
    private $mailService;
    private $orderCreator;
    private $finalizer;
    private $orderStateMachine;
    private $orderStatusRepository;

    public function __construct(
        EntityManagerInterface $entityManager,
        OrderRepository $orderRepository,
        MailService $mailService,
        SubscriptionOrderCreator $orderCreator,
        OrderPaymentFinalizer $finalizer,
        OrderStateMachine $orderStateMachine,
        OrderStatusRepository $orderStatusRepository,
    ) {
        $this->entityManager = $entityManager;
        $this->orderRepository = $orderRepository;
        $this->mailService = $mailService;
        $this->orderCreator = $orderCreator;
        $this->finalizer = $finalizer;
        $this->orderStateMachine = $orderStateMachine;
        $this->orderStatusRepository = $orderStatusRepository;
    }

    /**
     * Creates the child order for a recurring subscription charge.
     */
    public function handleCharge($data, SDK $sdk): Response
    {
        if (!isset($data->data->id) || !is_string($data->data->id) || $data->data->id === '') {
            UnivaPayLogger::get()->warning(
                'Webhook ignored: invalid subscription payload'
            );

            return new Response('Acknowledged', 200);
        }

        // The subscription payload has no charge id; charge_finished covers a webhook processed after the next cycle
        $charge = $sdk->getLatestChargeBySubscriptionId(
            $data->data->id
        );

        if (!$charge || !$charge->getId()) {
            UnivaPayLogger::get()->warning(
                'Subscription charge not found',
                ['subscription_id' => $data->data->id]
            );

            return new Response('Acknowledged', 200);
        }

        if ($charge->getSubscriptionId() !== $data->data->id) {
            UnivaPayLogger::get()->warning(
                'Charge/subscription mismatch',
                [
                    'subscription_id' => $data->data->id,
                    'charge_id' => $charge->getId(),
                ]
            );

            return new Response('Acknowledged', 200);
        }

        // completed/suspended/canceled carry the latest charge; its status decides paid vs failed
        $event = in_array($data->event, ['subscription_payment', 'subscription_failure'], true)
            ? $data->event
            : $this->subscriptionEventFor($charge);

        return $this->createChildOrder($sdk, $data->data->id, $charge, $event);
    }

    private function createChildOrder(SDK $sdk, string $subscriptionId, $charge, string $event): Response
    {
        // Charge amount, not the payload's subscription amount: a first charge with initial_amount differs from the recurring amount
        $amount = $charge->getRequestedAmount();

        if (!is_int($amount) || $amount < 0) {
            UnivaPayLogger::get()->warning('Subscription charge has no amount', [
                'subscription_id' => $subscriptionId,
                'charge_id' => $charge->getId(),
            ]);

            return new Response('Acknowledged', 200);
        }

        // finalizeSubscription() accepts Unverified, so a failed first charge must not activate the template
        $subscription = $event === 'subscription_payment' ? $this->linkFrozenParent($sdk, $subscriptionId) : null;

        $guard = new ChargeOrderDuplicationPrevention(
            $this->entityManager,
            $this->orderRepository
        );

        list($created, $order) = $guard->createOnce(
            $subscriptionId,
            $charge->getId(),
            function (Order $parent) use ($charge, $amount, $event) {
                return $this->orderCreator->create(
                    $parent,
                    $charge,
                    $amount,
                    $event
                );
            }
        );

        if (!$created) {
            if (!$order) {
                UnivaPayLogger::get()->warning(
                    'Subscription order template not found or inactive',
                    [
                        'subscription_id' => $subscriptionId,
                        'charge_id' => $charge->getId(),
                    ]
                );
            }

            return new Response(
                $order ? 'Order already created' : 'Acknowledged',
                200
            );
        }

        // Refreshing the subscription order template metadata after recording/ack-ing the charge
        // A lookup failure does not and should not undo the created order
        try {
            $parent = $this->orderRepository->findOneBy([
                'univa_pay_parent_subscription_id' => $subscriptionId,
                'univa_pay_charge_id' => null,
                'OrderStatus' => UnivaPayOrderStatus::SUBSCRIPTION_STATUSES,
            ]);

            if ($parent) {
                SubscriptionMetadata::update(
                    $parent,
                    $subscription ?? $sdk->getSubscription($subscriptionId)
                );
                $this->entityManager->flush();
            }
        } catch (\Throwable $e) {
            UnivaPayLogger::get()->warning(
                'Subscription list metadata refresh failed',
                [
                    'subscription_id' => $subscriptionId,
                    'error' => $e->getMessage(),
                ]
            );
        }

        // The order has now been committed.
        // Do not keep the database lock during external operations.
        try {
            $sdk->updateChargeMetaData($order, $charge);
        } catch (\Throwable $e) {
            UnivaPayLogger::get()->warning(
                'Charge metadata update failed',
                [
                    'order_id' => $order->getId(),
                    'error' => $e->getMessage(),
                ]
            );
        }

        if ($event === 'subscription_payment') {
            try {
                $this->mailService->sendOrderMail($order);
            } catch (\Throwable $e) {
                UnivaPayLogger::get()->error(
                    'Subscription order mail failed',
                    [
                        'order_id' => $order->getId(),
                        'error' => $e->getMessage(),
                    ]
                );
            }
        }

        return new Response('Successfully accepted', 200);
    }

    private function subscriptionEventFor($charge): string
    {
        return $charge->getStatus() === ChargeStatus::SUCCESSFUL ? 'subscription_payment' : 'subscription_failure';
    }

    /**
     * Moves the subscription order template to SUSPEND/CANCEL/COMPLETE when the subscription stopped outside the shop
     * (UnivaPay console, retries exhausted, last cycle). SubscriptionEventListener skips the API call because the status already matches.
     */
    public function stop($data, SDK $sdk): void
    {
        if (!isset($data->data->id) || !is_string($data->data->id) || $data->data->id === '') {
            return;
        }

        $parent = $this->orderRepository->findOneBy([
            'univa_pay_parent_subscription_id' => $data->data->id,
            'univa_pay_charge_id' => null,
            'OrderStatus' => UnivaPayOrderStatus::SUBSCRIPTION_STATUSES,
        ]);

        if (!$parent) {
            return;
        }

        // Re-fetch: a forged payload must not stop a live subscription
        $statusId = [
            SubscriptionStatus::SUSPENDED => UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_SUSPEND,
            SubscriptionStatus::CANCELED => UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_CANCEL,
            SubscriptionStatus::COMPLETED => UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_COMPLETE,
        ][$sdk->getSubscription($data->data->id)->getStatus()] ?? null;

        $status = $statusId ? $this->orderStatusRepository->find($statusId) : null;

        if (
            $status
            && $statusId === UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_COMPLETE
            && in_array((int) $parent->getOrderStatus()->getId(), [UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE, UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_SUSPEND], true)
        ) {
            $parent->setOrderStatus($status);
            $this->entityManager->flush();

            return;
        }

        if ($status && $this->orderStateMachine->can($parent, $status)) {
            $this->orderStateMachine->apply($parent, $status);
            $this->entityManager->flush();
        }
    }

    /**
     * Links the subscription order template whose browser never came back (tab closed, network lost) before its first child is created.
     */
    private function linkFrozenParent(SDK $sdk, string $subscriptionId): ?Subscription
    {
        if ($this->orderRepository->findOneBy(['univa_pay_parent_subscription_id' => $subscriptionId])) {
            return null;
        }

        $subscription = $sdk->getSubscription($subscriptionId);
        $metadata = $subscription->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('subscriptionOrderNo') : null;
        $Order = $orderNo ? $this->orderRepository->findOneBy(['order_no' => (string) $orderNo]) : null;

        if (!$Order || !PaymentMethodChecker::isUnivaPay($Order)) {
            UnivaPayLogger::get()->warning('Webhook: no order for subscription', [
                'subscription_id' => $subscriptionId,
                'subscription_order_no' => $orderNo,
            ]);

            return $subscription;
        }

        $this->finalizer->finalizeSubscription($Order, $subscription);

        return $subscription;
    }
}
