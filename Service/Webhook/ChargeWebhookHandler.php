<?php

namespace Plugin\UnivaPay\Service\Webhook;

use Eccube\Repository\OrderRepository;
use Plugin\UnivaPay\Service\OrderPaymentFinalizer;
use Plugin\UnivaPay\Util\PaymentMethodChecker;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use Symfony\Component\HttpFoundation\Response;

class ChargeWebhookHandler
{
    private $orderRepository;
    private $finalizer;

    public function __construct(
        OrderRepository $orderRepository,
        OrderPaymentFinalizer $finalizer,
    ) {
        $this->orderRepository = $orderRepository;
        $this->finalizer = $finalizer;
    }

    /**
     * Completes a one-time order
     */
    public function handle($data, SDK $sdk): Response
    {
        if (!isset($data->data->id) || !is_string($data->data->id) || $data->data->id === '') {
            return new Response('Ignored: invalid charge payload', 200);
        }

        // Subscription charges belong to the subscription_* events; the payload check skips the API call
        if (!empty($data->data->subscription_id)) {
            return new Response('Ignored: subscription charge', 200);
        }

        // Re-fetch: the payload is not trusted
        $charge = $sdk->getCharge($data->data->id);
        if ($charge->getSubscriptionId()) {
            return new Response('Ignored: subscription charge', 200);
        }

        $metadata = $charge->getMetadata();
        $orderNo = $metadata ? $metadata->findAdditionalProperty('orderNo') : false;
        $Order = $orderNo !== false ? $this->orderRepository->findOneBy(['order_no' => (string) $orderNo]) : null;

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
}
