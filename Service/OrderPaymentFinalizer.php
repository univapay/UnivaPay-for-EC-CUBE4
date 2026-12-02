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
use Plugin\UnivaPay\Service\PurchaseFlow\PaidOrderPurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseFlow;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use UnivaPay\Models\Charge;
use UnivaPay\Models\ChargeStatus;

/**
 * Completes a PENDING one-time order from its UnivaPay charge.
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
