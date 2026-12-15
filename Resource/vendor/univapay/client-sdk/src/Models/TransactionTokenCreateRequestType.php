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
 * Token type to create. The allowed values depend on `payment_type`: `card` and `konbini` accept all
 * three types; `bank_transfer` accepts `one_time` and `recurring` only; `online`, `qr_scan` and
 * `qr_merchant` accept `one_time` only. Any other combination is rejected with `INVALID_TOKEN_TYPE` on
 * the `type` field.
 */
class TransactionTokenCreateRequestType
{
    public const ONE_TIME = 'one_time';

    public const SUBSCRIPTION = 'subscription';

    public const RECURRING = 'recurring';

    private const _ALL_VALUES = [self::ONE_TIME, self::SUBSCRIPTION, self::RECURRING];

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
        throw new Exception("$value is invalid for TransactionTokenCreateRequestType.");
    }
}
