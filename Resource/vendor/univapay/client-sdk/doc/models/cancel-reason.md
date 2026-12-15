
# Cancel Reason

Why the cancel was created. Set by the platform; merchants cannot set it. `expired`: The authorization was not captured before it expired, so the platform canceled the charge automatically. `customer_request`: The cancel was recorded as requested by the customer.

## Enumeration

`CancelReason`

## Fields

| Name |
|  --- |
| `EXPIRED` |
| `CUSTOMER_REQUEST` |

## Example

```php
use UnivaPay\Models\CancelReason;

$cancelReason = CancelReason::EXPIRED;
```

