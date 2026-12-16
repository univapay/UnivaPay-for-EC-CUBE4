<?php

namespace Plugin\UnivaPay\Entity\Master;

final class UnivaPayOrderStatus
{
    public const UNIVAPAY_SUBSCRIPTION_ACTIVE = 8001;
    public const UNIVAPAY_SUBSCRIPTION_CANCEL = 8002;
    public const UNIVAPAY_SUBSCRIPTION_SUSPEND = 8003;
    public const UNIVAPAY_SUBSCRIPTION_COMPLETE = 8004;

    public const SUBSCRIPTION_STATUSES = [
        self::UNIVAPAY_SUBSCRIPTION_ACTIVE,
        self::UNIVAPAY_SUBSCRIPTION_CANCEL,
        self::UNIVAPAY_SUBSCRIPTION_SUSPEND,
        self::UNIVAPAY_SUBSCRIPTION_COMPLETE,
    ];
}
