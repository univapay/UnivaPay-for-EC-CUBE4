<?php

namespace Plugin\UnivaPay\Service;

require_once __DIR__.'/../Resource/autoload.php';

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Eccube\Entity\Cart;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Service\MailService;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Service\PurchaseFlow\PaidOrderPurchaseContext;
use Plugin\UnivaPay\Util\SubscriptionMetadata;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use UnivaPay\Models\Charge;
use UnivaPay\Models\ChargeStatus;
use UnivaPay\Models\Subscription;
use UnivaPay\Models\SubscriptionStatus;

/**
 * Completes a PENDING order from its UnivaPay charge (one-time) or subscription (subscription parent).
 */
class OrderPaymentFinalizer
{
    private const STATUS_BY_CHARGE = [
        ChargeStatus::SUCCESSFUL => OrderStatus::PAID,
        ChargeStatus::AUTHORIZED => OrderStatus::NEW,
        ChargeStatus::AWAITING => OrderStatus::NEW,
    ];

    private $entityManager;
    private $orderStatusRepository;
    private $purchaseFlow;
    private $mailService;

    public function __construct(
        EntityManagerInterface $entityManager,
        OrderStatusRepository $orderStatusRepository,
        PurchaseFlow $shoppingPurchaseFlow,
        MailService $mailService,
    ) {
        $this->entityManager = $entityManager;
        $this->orderStatusRepository = $orderStatusRepository;
        $this->purchaseFlow = $shoppingPurchaseFlow;
        $this->mailService = $mailService;
    }

    /**
     * @return bool true when this call completed the order
     */
    public function finalize(Order $Order, Charge $charge): bool
    {
        $completed = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($Order, $charge) {
            $em->refresh($Order, LockMode::PESSIMISTIC_WRITE);

            $status = (int) $Order->getOrderStatus()->getId();

            if ($Order->getUnivapayChargeId() !== null) {
                if ($Order->getUnivapayChargeId() !== $charge->getId()) {
                    $this->warn('Second charge for an already completed order', $Order, $charge);
                } elseif ($status === OrderStatus::NEW && $charge->getStatus() === ChargeStatus::SUCCESSFUL) {
                    // Bank transfer / konbini paid later
                    $this->markPaid($Order);
                }

                return false;
            }

            if ($status !== OrderStatus::PENDING) {
                $this->warn('Charge for an order that is not awaiting payment', $Order, $charge);

                return false;
            }

            if (!$this->matchesOrder($Order, $charge)) {
                return false;
            }

            $newStatus = self::STATUS_BY_CHARGE[$charge->getStatus()] ?? null;
            if ($newStatus === null) {
                UnivaPayLogger::get()->info('Charge not completable yet', [
                    'order_id' => $Order->getId(),
                    'charge_id' => $charge->getId(),
                    'status' => $charge->getStatus(),
                ]);

                return false;
            }

            $Order->setUnivapayChargeId($charge->getId());
            // Core shopping flow so other plugins' purchase processors run; the context allows negative stock
            $context = new PaidOrderPurchaseContext(null, $Order->getCustomer());
            $this->purchaseFlow->prepare($Order, $context);
            $this->purchaseFlow->commit($Order, $context);
            if ($newStatus === OrderStatus::PAID) {
                $this->markPaid($Order);
            }

            foreach ($em->getRepository(Cart::class)->findBy(['pre_order_id' => $Order->getPreOrderId()]) as $Cart) {
                $em->remove($Cart);
            }
            $em->flush();

            return true;
        });

        if ($completed) {
            try {
                $this->mailService->sendOrderMail($Order);
            } catch (\Throwable $e) {
                UnivaPayLogger::get()->error('Order mail failed', ['order_id' => $Order->getId(), 'error' => $e->getMessage()]);
            }
        }

        return $completed;
    }

    /**
     * Links a PENDING subscription parent order to its UnivaPay subscription.
     * The parent holds no stock or points; child orders created from the webhook do.
     *
     * @return bool true when this call linked the order
     */
    public function finalizeSubscription(Order $Order, Subscription $subscription): bool
    {
        $linked = $this->entityManager->wrapInTransaction(function (EntityManagerInterface $em) use ($Order, $subscription) {
            $em->refresh($Order, LockMode::PESSIMISTIC_WRITE);

            $context = [
                'order_id' => $Order->getId(),
                'order_subscription_id' => $Order->getUnivapayParentSubscriptionId(),
                'subscription_id' => $subscription->getId(),
                'status' => $subscription->getStatus(),
            ];

            if ($Order->getUnivapayParentSubscriptionId() !== null) {
                if ($Order->getUnivapayParentSubscriptionId() !== $subscription->getId()) {
                    UnivaPayLogger::get()->warning('Second subscription for an already linked order', $context);
                }

                return false;
            }

            if ((int) $Order->getOrderStatus()->getId() !== OrderStatus::PENDING) {
                UnivaPayLogger::get()->warning('Subscription for an order that is not awaiting payment', $context);

                return false;
            }

            if (!$this->matchesSubscription($Order, $subscription)) {
                return false;
            }

            if (in_array($subscription->getStatus(), [SubscriptionStatus::UNPAID, SubscriptionStatus::CANCELED, SubscriptionStatus::SUSPENDED], true)) {
                UnivaPayLogger::get()->info('Subscription not linkable', $context);

                return false;
            }

            $Order->setUnivapayParentSubscriptionId($subscription->getId());
            $Order->setOrderStatus($this->orderStatusRepository->find(UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE));
            $Order->setAddPoint(0);
            SubscriptionMetadata::saveCheckoutPeriod($Order);
            SubscriptionMetadata::update($Order, $subscription);

            foreach ($em->getRepository(Cart::class)->findBy(['pre_order_id' => $Order->getPreOrderId()]) as $Cart) {
                $em->remove($Cart);
            }
            $em->flush();

            return true;
        });

        if ($linked) {
            try {
                $this->mailService->sendOrderMail($Order);
            } catch (\Throwable $e) {
                UnivaPayLogger::get()->error('Order mail failed', ['order_id' => $Order->getId(), 'error' => $e->getMessage()]);
            }
        }

        return $linked;
    }

    /**
     * Recurring amount the widget subscribes to; discounts apply to the first charge only.
     */
    public static function subscriptionAmount(Order $Order): int
    {
        return (int) $Order->getPaymentTotal() - (int) $Order->getDiscount();
    }

    private function matchesSubscription(Order $Order, Subscription $subscription): bool
    {
        $metadata = $subscription->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('subscriptionOrderNo') : false;
        $initialAmount = $subscription->getInitialAmount() ?? $subscription->getAmount();

        if ((string) $orderNo !== (string) $Order->getOrderNo()
            || $initialAmount !== (int) $Order->getPaymentTotal()
            || $subscription->getAmount() !== self::subscriptionAmount($Order)
            || $subscription->getCurrency() !== $Order->getCurrencyCode()
        ) {
            UnivaPayLogger::get()->error('Subscription does not match order', [
                'order_id' => $Order->getId(),
                'order_no' => $Order->getOrderNo(),
                'payment_total' => $Order->getPaymentTotal(),
                'currency' => $Order->getCurrencyCode(),
                'subscription_id' => $subscription->getId(),
                'subscription_order_no' => $orderNo,
                'initial_amount' => $initialAmount,
                'amount' => $subscription->getAmount(),
                'subscription_currency' => $subscription->getCurrency(),
            ]);

            return false;
        }

        return true;
    }

    private function matchesOrder(Order $Order, Charge $charge): bool
    {
        $metadata = $charge->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('orderNo') : false;

        if ((string) $orderNo !== (string) $Order->getOrderNo()
            || $charge->getRequestedAmount() !== (int) $Order->getPaymentTotal()
            || $charge->getRequestedCurrency() !== $Order->getCurrencyCode()
        ) {
            UnivaPayLogger::get()->error('Charge does not match order', [
                'order_id' => $Order->getId(),
                'order_no' => $Order->getOrderNo(),
                'payment_total' => $Order->getPaymentTotal(),
                'currency' => $Order->getCurrencyCode(),
                'charge_id' => $charge->getId(),
                'charge_order_no' => $orderNo,
                'charge_amount' => $charge->getRequestedAmount(),
                'charge_currency' => $charge->getRequestedCurrency(),
            ]);

            return false;
        }

        return true;
    }

    private function markPaid(Order $Order): void
    {
        $Order->setOrderStatus($this->orderStatusRepository->find(OrderStatus::PAID));
        $Order->setPaymentDate(new \DateTime());
    }

    private function warn(string $message, Order $Order, Charge $charge): void
    {
        UnivaPayLogger::get()->warning($message, [
            'order_id' => $Order->getId(),
            'order_charge_id' => $Order->getUnivapayChargeId(),
            'charge_id' => $charge->getId(),
            'status' => $charge->getStatus(),
        ]);
    }
}
