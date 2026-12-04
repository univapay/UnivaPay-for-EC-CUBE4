<?php

namespace Plugin\UnivaPay\Controller;

use Eccube\Controller\AbstractController;
use Eccube\Entity\Order;
use Eccube\Repository\OrderRepository;
use Eccube\Service\MailService;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Entity\Master\UnivaPayOrderStatus;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Service\SubscriptionOrderCreator;
use Plugin\UnivaPay\Util\ChargeOrderDuplicationPrevention;
use Plugin\UnivaPay\Util\PaymentMethodChecker;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\SubscriptionMetadata;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use UnivaPay\Models\Subscription;

class WebhookController extends AbstractController
{
    private $Config;
    private $Order;
    private $mailService;

    private $orderCreator;

    private $finalizer;

    public function __construct(
        ConfigRepository $configRepository,
        OrderRepository $orderRepository,
        MailService $mailService,
        SubscriptionOrderCreator $orderCreator,
        OrderPaymentFinalizer $finalizer,
    ) {
        $this->Config = $configRepository;
        $this->Order = $orderRepository;
        $this->mailService = $mailService;
        $this->orderCreator = $orderCreator;
        $this->finalizer = $finalizer;
    }

    /**
     * Subscription webhook action.
     *
     * @Route("/univapay/hook", name="univa_pay_hook", methods={"POST"})
     */
    public function hook(Request $request)
    {
        try {
            $config = $this->Config->get(1);

            if (!$config) {
                UnivaPayLogger::get()->error(
                    'Webhook ignored: UnivaPay config not found'
                );

                return new Response('Acknowledged', 200);
            }

            if (!$this->isHeaderAuthValid($request, $config)) {
                UnivaPayLogger::get()->warning(
                    'Webhook ignored: invalid authorization'
                );

                return new Response('Acknowledged', 200);
            }

            $data = json_decode($request->getContent());

            if (
                !is_object($data)
                || !isset($data->event)
                || !is_string($data->event)
            ) {
                return new Response('Ignored: invalid payload', 200);
            }

            if (in_array($data->event, ['charge_finished', 'charge_updated'], true)) {
                return $this->handleOneTimeCharge($data, $config);
            }

            if (!in_array(
                $data->event,
                ['subscription_payment', 'subscription_failure'],
                true
            )) {
                return new Response('Ignored: unrelated event', 200);
            }

            if (
                !isset($data->data->id, $data->data->amount)
                || !is_string($data->data->id)
                || $data->data->id === ''
                || !is_int($data->data->amount)
                || $data->data->amount < 0
            ) {
                UnivaPayLogger::get()->warning(
                    'Webhook ignored: invalid subscription payload'
                );

                return new Response('Acknowledged', 200);
            }

            $sdk = $this->createSdk($config);

            // Preserve the plugin's existing charge retrieval behavior.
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

            $subscription = $this->linkFrozenParent($sdk, $data->data->id);

            // One shared guard for subscription order creation.
            $guard = new ChargeOrderDuplicationPrevention(
                $this->entityManager,
                $this->Order
            );

            list($created, $order) = $guard->createOnce(
                $data->data->id,
                $charge->getId(),
                function (Order $parent) use ($data, $charge) {
                    return $this->orderCreator->create(
                        $parent,
                        $charge,
                        $data->data->amount,
                        $data->event
                    );
                }
            );

            if (!$created) {
                if (!$order) {
                    UnivaPayLogger::get()->warning(
                        'Subscription order template not found or inactive',
                        [
                            'subscription_id' => $data->data->id,
                            'charge_id' => $charge->getId(),
                        ]
                    );
                }

                return new Response(
                    $order ? 'Order already created' : 'Acknowledged',
                    200
                );
            }
        } catch (\Throwable $e) {
            // Intentionally acknowledge the webhook.
            // The error must still be logged for store reconciliation.
            UnivaPayLogger::get()->error(
                'Subscription webhook processing failed',
                ['error' => $e->getMessage()]
            );

            return new Response('Acknowledged', 200);
        }

        // Refreshing the subscription order template metadata after recording/ack-ing the charge
        // A lookup failure does not and should not undo the created order
        try {
            $parent = $this->Order->findOneBy([
                'univa_pay_parent_subscription_id' => $data->data->id,
                'univa_pay_charge_id' => null,
                'OrderStatus' => UnivaPayOrderStatus::SUBSCRIPTION_STATUSES,
            ]);

            if ($parent) {
                SubscriptionMetadata::update(
                    $parent,
                    $subscription ?? $sdk->getSubscription($data->data->id)
                );
                $this->entityManager->flush();
            }
        } catch (\Throwable $e) {
            UnivaPayLogger::get()->warning(
                'Subscription list metadata refresh failed',
                [
                    'subscription_id' => $data->data->id,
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

        // Only the request that created the order sends its mail.
        if ($data->event === 'subscription_payment') {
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

    /**
     * Completes a one-time order whose browser never came back (tab closed, network lost).
     */
    private function handleOneTimeCharge($data, Config $config): Response
    {
        if (!isset($data->data->id) || !is_string($data->data->id) || $data->data->id === '') {
            return new Response('Ignored: invalid charge payload', 200);
        }

        // Subscription charges are handled by subscription_payment / subscription_failure; the payload check skips the API call
        if (!empty($data->data->subscription_id)) {
            return new Response('Ignored: subscription charge', 200);
        }

        // Re-fetch: the payload is not trusted
        $charge = $this->createSdk($config)->getCharge($data->data->id);

        if ($charge->getSubscriptionId()) {
            return new Response('Ignored: subscription charge', 200);
        }

        $metadata = $charge->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('orderNo') : false;
        $Order = $orderNo !== false ? $this->Order->findOneBy(['order_no' => (string) $orderNo]) : null;

        if (!$Order || !PaymentMethodChecker::isUnivaPay($Order)) {
            UnivaPayLogger::get()->warning('Charge has no matching UnivaPay order', [
                'charge_id' => $charge->getId(),
                'order_no' => $orderNo,
            ]);

            return new Response('Acknowledged', 200);
        }

        $this->finalizer->finalize($Order, $charge);

        return new Response('Successfully accepted', 200);
    }

    /**
     * Links the subscription order template whose browser never came back (tab closed, network lost) before its first child is created.
     */
    private function linkFrozenParent(SDK $sdk, string $subscriptionId): ?Subscription
    {
        if ($this->Order->findOneBy(['univa_pay_parent_subscription_id' => $subscriptionId])) {
            return null;
        }

        $subscription = $sdk->getSubscription($subscriptionId);
        $metadata = $subscription->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('subscriptionOrderNo') : null;
        $Order = $orderNo ? $this->Order->findOneBy(['order_no' => (string) $orderNo]) : null;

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

    private function isHeaderAuthValid(Request $request, Config $config): bool
    {
        if (empty($config->getWebhookAuth())) {
            return true;
        }

        $authHeader = (string) $request->headers->get('Authorization', '');

        if ($authHeader === '') {
            UnivaPayLogger::get()->warning('Webhook Authorization header missing');

            return false;
        }

        if (!hash_equals((string) $config->getWebhookAuth(), $authHeader)) {
            UnivaPayLogger::get()->info('Invalid webhook authorization attempt');

            return false;
        }

        return true;
    }

    /**
     * Allows SDK replacement in tests without a live connection.
     */
    protected function createSdk(Config $config): SDK
    {
        return new SDK($config);
    }
}
