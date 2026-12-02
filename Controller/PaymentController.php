<?php

namespace Plugin\UnivaPay\Controller;

use Eccube\Controller\AbstractShoppingController;
use Eccube\Entity\Customer;
use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Repository\Master\OrderStatusRepository;
use Eccube\Repository\OrderRepository;
use Eccube\Service\CartService;
use Eccube\Service\OrderHelper;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Util\PaymentMethodChecker;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Annotation\Route;

/**
 * One-time and subscription purchase: the order is frozen before the widget charges, so the cart cannot change while paying.
 */
class PaymentController extends AbstractShoppingController
{
    public const SESSION_FROZEN_ORDER_ID = 'univa_pay.frozen_order_id';

    private $cartService;
    private $orderHelper;
    private $orderRepository;
    private $orderStatusRepository;
    private $configRepository;
    private $finalizer;
    private $shoppingCheckoutIpLimiter;
    private $shoppingCheckoutCustomerLimiter;

    public function __construct(
        CartService $cartService,
        OrderHelper $orderHelper,
        OrderRepository $orderRepository,
        OrderStatusRepository $orderStatusRepository,
        ConfigRepository $configRepository,
        OrderPaymentFinalizer $finalizer,
        RateLimiterFactory $shoppingCheckoutIpLimiter,
        RateLimiterFactory $shoppingCheckoutCustomerLimiter,
    ) {
        $this->cartService = $cartService;
        $this->orderHelper = $orderHelper;
        $this->orderRepository = $orderRepository;
        $this->orderStatusRepository = $orderStatusRepository;
        $this->configRepository = $configRepository;
        $this->finalizer = $finalizer;
        $this->shoppingCheckoutIpLimiter = $shoppingCheckoutIpLimiter;
        $this->shoppingCheckoutCustomerLimiter = $shoppingCheckoutCustomerLimiter;
    }

    /**
     * Freeze the draft so the amount the widget charges can no longer change.
     *
     * @Route("/univapay/payment/start", name="univa_pay_payment_start", methods={"POST"})
     */
    public function start(Request $request)
    {
        $this->isTokenValid();

        if ($this->orderHelper->isLoginRequired()) {
            return $this->json(['redirect' => $this->generateUrl('shopping_login')], 400);
        }

        $preOrderId = $this->cartService->getPreOrderId();
        $Order = $preOrderId ? $this->orderHelper->getPurchaseProcessingOrder($preOrderId) : null;
        if (!$Order || !PaymentMethodChecker::isUnivaPay($Order)) {
            return $this->json(['error' => trans('univa_pay.shopping.checkout.start_error')], 400);
        }

        // Same checks core ShoppingController::checkout runs before payment; messages are flashed for the redirect target
        $response = $this->executePurchaseFlow($Order);
        $this->entityManager->flush();
        if ($response) {
            return $this->json(['redirect' => $response->getTargetUrl()], 400);
        }

        $Customer = $this->getUser();
        if (!$this->shoppingCheckoutIpLimiter->create($request->getClientIp())->consume()->isAccepted()
            || ($Customer instanceof Customer && !$this->shoppingCheckoutCustomerLimiter->create($Customer->getId())->consume()->isAccepted())
        ) {
            return $this->json(['error' => trans('univa_pay.shopping.checkout.start_error')], 429);
        }

        $Order->setOrderStatus($this->orderStatusRepository->find(OrderStatus::PENDING));
        $this->entityManager->flush();
        $this->session->set(self::SESSION_FROZEN_ORDER_ID, $Order->getId());

        $isSubscription = $this->hasSubscriptionItem($Order);

        return $this->json([
            'orderNo' => $Order->getOrderNo(),
            'amount' => $isSubscription ? OrderPaymentFinalizer::subscriptionAmount($Order) : (int) $Order->getPaymentTotal(),
            'initialAmount' => (int) $Order->getPaymentTotal(),
            'currency' => $Order->getCurrencyCode(),
        ]);
    }

    /**
     * Widget closed without paying: back to the same draft so checkout inputs are kept.
     *
     * @Route("/univapay/payment/unfreeze", name="univa_pay_payment_unfreeze", methods={"POST"})
     */
    public function unfreeze()
    {
        $this->isTokenValid();

        $Order = $this->findFrozenOrder(OrderStatus::PENDING);
        if ($Order && $Order->getUnivapayChargeId() === null && $Order->getUnivapayParentSubscriptionId() === null) {
            $Order->setOrderStatus($this->orderStatusRepository->find(OrderStatus::PROCESSING));
            $this->entityManager->flush();
        }

        return new JsonResponse(['ok' => true]);
    }

    /**
     * @Route("/univapay/payment/complete", name="univa_pay_payment_complete", methods={"POST"})
     */
    public function complete(Request $request)
    {
        $this->isTokenValid();

        $Order = $this->findFrozenOrder(OrderStatus::PENDING, OrderStatus::NEW, OrderStatus::PAID, UnivaPayOrderStatus::UNIVAPAY_SUBSCRIPTION_ACTIVE);
        $isSubscription = $Order && $this->hasSubscriptionItem($Order);
        $id = (string) $request->request->get($isSubscription ? 'subscription_id' : 'charge_id', '');
        if ($id === '' || !$Order) {
            $this->addError('univa_pay.shopping.checkout.error');

            return $this->redirectToRoute('shopping_error');
        }

        try {
            $sdk = new SDK($this->configRepository->findOneById(1));
            if ($isSubscription) {
                $this->finalizer->finalizeSubscription($Order, $sdk->getSubscription($id, true));
            } else {
                $this->finalizer->finalize($Order, $sdk->getCharge($id, true));
            }
        } catch (\Throwable $e) {
            UnivaPayLogger::get()->error('Browser payment completion failed', [
                'order_id' => $Order->getId(),
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
        }

        $linkedId = $isSubscription ? $Order->getUnivapayParentSubscriptionId() : $Order->getUnivapayChargeId();
        if ($linkedId !== $id) {
            $this->addError('univa_pay.shopping.checkout.pending');

            return $this->redirectToRoute('shopping_error');
        }

        $this->session->remove(self::SESSION_FROZEN_ORDER_ID);
        $this->session->set(OrderHelper::SESSION_ORDER_ID, $Order->getId());

        return $this->redirectToRoute('shopping_complete');
    }

    /**
     * The order this browser session froze in start(), in one of the given statuses.
     */
    private function findFrozenOrder(int ...$statuses): ?Order
    {
        $orderId = $this->session->get(self::SESSION_FROZEN_ORDER_ID);
        if (!$orderId) {
            return null;
        }

        return $this->orderRepository->findOneBy([
            'id' => $orderId,
            'OrderStatus' => $statuses,
        ]);
    }

    private function hasSubscriptionItem(Order $Order): bool
    {
        foreach ($Order->getProductOrderItems() as $item) {
            $Period = $item->getProductClass()->getSubscriptionPeriod();
            if ($Period && $Period->getId() > 0) {
                return true;
            }
        }

        return false;
    }
}
