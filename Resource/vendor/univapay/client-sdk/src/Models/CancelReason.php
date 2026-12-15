<?php

declare(strict_types=1);

/*
 * UnivapayClientSdk
 *
 * This file was automatically generated for Univapay by APIMATIC v3.0 ( https://www.apimatic.io ).
 */

namespace UnivaPay\Models;

use Core\Utils\CoreHelper;
use Exception;
use stdClass;

/**
 * Why the cancel was created. Set by the platform; merchants cannot set it. `expired`: The
 * authorization was not captured before it expired, so the platform canceled the charge automatically.
 * `customer_request`: The cancel was recorded as requested by the customer.
 */
class CancelReason
{
    public const EXPIRED = 'expired';

    public const CUSTOMER_REQUEST = 'customer_request';

    private const _ALL_VALUES = [self::EXPIRED, self::CUSTOMER_REQUEST];

    /**
     * Ensures that all the given values are present in this Enum.
     *
     * @param array|stdClass|null|string $value Value or a list/map of values to be checked
     *
     * @return array|null|string Input value(s), if all are a part of this Enum
     *
     * @throws Exception Throws exception if any given value is not in this Enum
     */
    public static function checkValue($value)
    {
        $value = json_decode(json_encode($value), true); // converts stdClass into array
        if (CoreHelper::checkValueOrValuesInList($value, self::_ALL_VALUES)) {
            return $value;
        }
        throw new Exception("$value is invalid for CancelReason.");
    }
}
