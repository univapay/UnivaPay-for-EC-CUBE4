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
 * 3D-Secure authentication type. `provided` is set automatically by the server when external MPI
 * authentication data (`authentication_value`, `eci`, etc.) is submitted on the request and cannot be
 * set manually. When omitted, `normal` is applied, which follows the store's 3-D Secure settings.
 */
class ChargeCreateRequestThreeDsMode
{
    public const NORMAL = 'normal';

    public const REQUIRE_ = 'require';

    public const FORCE = 'force';

    public const PROVIDED = 'provided';

    private const _ALL_VALUES = [self::NORMAL, self::REQUIRE_, self::FORCE, self::PROVIDED];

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
        throw new Exception("$value is invalid for ChargeCreateRequestThreeDsMode.");
    }
}
