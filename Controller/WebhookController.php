<?php

namespace Plugin\UnivaPay\Controller;

use Eccube\Controller\AbstractController;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Repository\ConfigRepository;
use Plugin\UnivaPay\Service\Webhook\ChargeWebhookHandler;
use Plugin\UnivaPay\Service\Webhook\SubscriptionWebhookHandler;
use Plugin\UnivaPay\Util\SDK;
use Plugin\UnivaPay\Util\UnivaPayLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class WebhookController extends AbstractController
{
    private $Config;
    private $chargeHandler;
    private $subscriptionHandler;

    public function __construct(
        ConfigRepository $configRepository,
        ChargeWebhookHandler $chargeHandler,
        SubscriptionWebhookHandler $subscriptionHandler,
    ) {
        $this->Config = $configRepository;
        $this->chargeHandler = $chargeHandler;
        $this->subscriptionHandler = $subscriptionHandler;
    }

    /**
     * Webhook
     *
     * @Route("/univapay/hook", name="univa_pay_hook", methods={"POST"})
     */
    public function hook(Request $request)
    {
        $config = $this->Config->get(1);

        if (!$config) {
            UnivaPayLogger::get()->error('Webhook ignored: UnivaPay config not found');

            return new Response('Acknowledged', 200);
        }

        if (!$this->isHeaderAuthValid($request, $config)) {
            UnivaPayLogger::get()->warning('Webhook ignored: invalid authorization');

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

        try {
            switch ($data->event) {
                case 'charge_finished':
                case 'charge_updated': // auth-only shops: AUTHORIZED charge moves the order from PENDING to NEW
                    return $this->chargeHandler->handle($data, $this->createSdk($config));
                case 'subscription_payment':
                case 'subscription_failure':
                case 'subscription_completed': // the final cycle charge sends only this event
                    return $this->subscriptionHandler->handleCharge($data, $this->createSdk($config));
                case 'subscription_suspended':
                case 'subscription_canceled':
                    $sdk = $this->createSdk($config);
                    $response = $this->subscriptionHandler->handleCharge($data, $sdk);
                    $this->subscriptionHandler->stop($data, $sdk);

                    return $response;
                case 'subscription_created': // fires before the first charge; linkFrozenParent() links on first payment
                default:
                    return new Response('Ignored: unrelated event', 200);
            }
        } catch (\Throwable $e) {
            UnivaPayLogger::get()->error('Webhook processing failed', [
                'webhook_event_id' => $data->id ?? null,
                'event' => $data->event,
                'data_id' => $data->data->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return new Response('Temporarily unavailable', 503);
        }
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
