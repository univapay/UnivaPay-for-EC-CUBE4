<?php

namespace Plugin\UnivaPay\Service\PurchaseFlow\Processor;

use Eccube\Entity\ItemHolderInterface;
use Eccube\Entity\Order;
use Eccube\Service\PurchaseFlow\PurchaseContext;
use Eccube\Service\PurchaseFlow\PurchaseException;
use Eccube\Service\PurchaseFlow\PurchaseProcessor;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Util\OrderItemsMetadata;
use Plugin\UnivaPay\Util\PaymentMethodChecker;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\UnivaPayApiException;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use UnivaPay\Models\ChargeStatus;
use UnivaPay\Models\SubscriptionStatus;

/**
 * Admin order edit: pushes a changed amount and metadata items to UnivaPay, or refuses the save when UnivaPay cannot follow.
 */
class UnivapayAmountSyncProcessor implements PurchaseProcessor
{
    private $configRepository;

    public function __construct(ConfigRepository $configRepository)
    {
        $this->configRepository = $configRepository;
    }

    public function prepare(ItemHolderInterface $itemHolder, PurchaseContext $context)
    {
    }

    public function rollback(ItemHolderInterface $itemHolder, PurchaseContext $context)
    {
    }

    public function commit(ItemHolderInterface $target, PurchaseContext $context)
    {
        $Origin = $context->getOriginHolder();
        if (!$target instanceof Order || !$Origin instanceof Order || !$target->getId() || !PaymentMethodChecker::isUnivaPay($target)) {
            return;
        }

        try {
            if ($target->isUnivapaySubscriptionParent()) {
                $this->syncSubscription($target);

                return;
            }

            if ($target->getUnivapayChargeId()) {
                $this->syncCharge($Origin, $target);
            }
        } catch (UnivaPayApiException $e) {
            throw new PurchaseException(trans('univa_pay.admin.order_edit.sync_error', ['%message%' => $e->getMessage()]));
        }
    }

    private function syncSubscription(Order $Order): void
    {
        $sdk = $this->createSdk($this->configRepository->findOneById(1));
        $subscriptionId = $Order->getUnivapayParentSubscriptionId();
        $amount = OrderPaymentFinalizer::subscriptionAmount($Order);
        $items = OrderItemsMetadata::items($Order);

        $subscription = $sdk->getSubscription($subscriptionId);
        $metadata = $subscription->getMetadata();
        $amountChanged = $subscription->getAmount() !== $amount;
        $itemsChanged = ($metadata ? $metadata->findAdditionalProperty('items') : null) !== $items;

        $ended = in_array($subscription->getStatus(), [SubscriptionStatus::CANCELED, SubscriptionStatus::COMPLETED], true);

        if ($amountChanged && $ended) {
            throw new PurchaseException(trans('univa_pay.admin.order_edit.amount_locked'));
        }

        if ($ended || (!$amountChanged && !$itemsChanged)) {
            return;
        }

        $sdk->updateSubscription($subscriptionId, $amountChanged ? $amount : null, $itemsChanged ? $items : null);
        UnivaPayLogger::get()->info('Subscription updated from admin order edit', [
            'order_id' => $Order->getId(),
            'subscription_id' => $subscriptionId,
            'amount_from' => $subscription->getAmount(),
            'amount_to' => $amount,
            'items_changed' => $itemsChanged,
        ]);
    }

    private function syncCharge(Order $Origin, Order $Order): void
    {
        $items = OrderItemsMetadata::items($Order);
        $totalChanged = (int) $Origin->getPaymentTotal() !== (int) $Order->getPaymentTotal();
        $itemsChanged = OrderItemsMetadata::items($Origin) !== $items;
        if (!$totalChanged && !$itemsChanged) {
            return;
        }

        $sdk = $this->createSdk($this->configRepository->findOneById(1));
        $charge = $sdk->getCharge($Order->getUnivapayChargeId());

        switch ($charge->getStatus()) {
            case ChargeStatus::AUTHORIZED:
                if ((int) $Order->getPaymentTotal() > $charge->getChargedAmount()) {
                    throw new PurchaseException(trans('univa_pay.admin.order_edit.amount_over_authorized', ['%amount%' => $charge->getChargedAmount()]));
                }
                break;
            case ChargeStatus::AWAITING:
                if ($totalChanged) {
                    throw new PurchaseException(trans('univa_pay.admin.order_edit.amount_locked'));
                }
                break;
            case ChargeStatus::SUCCESSFUL:
                if ($totalChanged) {
                    throw new PurchaseException(trans('univa_pay.admin.order_edit.amount_locked'));
                }

                return;
            default:
                return;
        }

        if ($itemsChanged) {
            $sdk->updateChargeItems($Order->getUnivapayChargeId(), $items);
            UnivaPayLogger::get()->info('Charge items updated from admin order edit', ['order_id' => $Order->getId(), 'charge_id' => $Order->getUnivapayChargeId()]);
        }
    }

    /**
     * Allows SDK replacement in tests without a live connection.
     */
    protected function createSdk(Config $config): SDK
    {
        return new SDK($config);
    }
}
