
# Charge Create Request Three Ds Mode

3D-Secure authentication type. `provided` is set automatically by the server when external MPI authentication data (`authentication_value`, `eci`, etc.) is submitted on the request and cannot be set manually. When omitted, `normal` is applied, which follows the store's 3-D Secure settings.

## Enumeration

`ChargeCreateRequestThreeDsMode`

## Fields

| Name |
|  --- |
| `NORMAL` |
| `REQUIRE_` |
| `FORCE` |
| `PROVIDED` |

## Example

```php
use UnivaPay\Models\ChargeCreateRequestThreeDsMode;

$chargeCreateRequestThreeDsMode = ChargeCreateRequestThreeDsMode::FORCE;
```

