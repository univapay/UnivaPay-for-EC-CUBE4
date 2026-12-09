<?php

namespace Plugin\UnivaPay\Tests\Util;

use Eccube\Entity\Order;
use PHPUnit\Framework\TestCase;
use Plugin\UnivaPay\Entity\Config;
use Plugin\UnivaPay\Util\SDK;
use Psr\Log\NullLogger;
use UnivaPay\Apis\ChargesApi;
use UnivaPay\Apis\SubscriptionsApi;
use UnivaPay\Http\ApiResponse;
use UnivaPay\Models\Charge;
use UnivaPay\UnivapayClientSdkClient;

class SDKTest extends TestCase
{
    private function createSdk(array $claims)
    {
        $encode = function (array $data) {
            return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
        };
        $config = new Config();
        $config->setApiUrl('https://api.univapay.com');
        $config->setCustomerUrl('https://customer.univapay.com');
        $config->setAppId($encode(['alg' => 'HS256']).'.'.$encode($claims).'.signature');
        $config->setAppSecret('secret');

        return new SDK($config, null, new NullLogger());
    }

    public function testCustomerPageUrl()
    {
        $url = $this->createSdk(['store_id' => '11edf541-c42d-653c-8c3d-dfe0a55f95c0'])
            ->getCustomerPageUrl('11ef335e-9aa5-c54a-8313-7f9847da313a', 'user+1@example.com');

        $this->assertSame(
            'https://customer.univapay.com/stores/11edf541-c42d-653c-8c3d-dfe0a55f95c0'
            .'?emailAddress=user%2B1%40example.com&subscriptionId=11ef335e-9aa5-c54a-8313-7f9847da313a',
            $url
        );
    }

    public function testCaptureSendsOrderTotal()
    {
        $Order = new Order();
        $Order->setPaymentTotal(800);
        $charge = new Charge();
        $charge->setId('ch-1');
        $charge->setChargedAmount(1000);
        $charge->setChargedCurrency('JPY');

        $api = $this->getMockBuilder(ChargesApi::class)->disableOriginalConstructor()->onlyMethods(['captureCharge'])->getMock();
        $api->expects($this->once())->method('captureCharge')
            ->with('store-1', 'ch-1', $this->anything(), $this->callback(function ($body) {
                return $body->jsonSerialize(true) === ['amount' => 800, 'currency' => 'JPY'];
            }))
            ->willReturn($this->okResponse());

        $client = $this->client();
        $client->method('getChargesApi')->willReturn($api);
        (new SDK(new Config(), $client, new NullLogger()))->captureCharge($Order, $charge);
    }

    public function testUpdateSubscriptionAmountAlsoUpdatesNextPayment()
    {
        $api = $this->getMockBuilder(SubscriptionsApi::class)->disableOriginalConstructor()->onlyMethods(['updateSubscription'])->getMock();
        $api->expects($this->once())->method('updateSubscription')
            ->with('store-1', 'sub-1', null, $this->callback(function ($body) {
                return json_decode(json_encode($body), true) === ['amount' => 1200, 'metadata' => ['items' => ['a']], 'next_payment' => ['amount' => 1200]];
            }))
            ->willReturn($this->okResponse());

        $client = $this->client();
        $client->method('getSubscriptionsApi')->willReturn($api);
        (new SDK(new Config(), $client, new NullLogger()))->updateSubscription('sub-1', 1200, ['a']);
    }

    private function client()
    {
        $client = $this->getMockBuilder(UnivapayClientSdkClient::class)->disableOriginalConstructor()->onlyMethods(['getCurrentStoreId', 'getChargesApi', 'getSubscriptionsApi'])->getMock();
        $client->method('getCurrentStoreId')->willReturn('store-1');

        return $client;
    }

    private function okResponse()
    {
        $response = $this->createMock(ApiResponse::class);
        $response->method('isSuccess')->willReturn(true);

        return $response;
    }

    public function testCustomerPageUrlIsNullForMerchantLevelToken()
    {
        $this->assertNull($this->createSdk(['merchant_id' => '11edf541-c42d-653c-8c3d-dfe0a55f95c0'])->getCustomerPageUrl('11ef335e-9aa5-c54a-8313-7f9847da313a', 'user@example.com'));
    }
}
