
# Transaction Token Create Request Type

Token type to create. The allowed values depend on `payment_type`: `card` and `konbini` accept all three types; `bank_transfer` accepts `one_time` and `recurring` only; `online`, `qr_scan` and `qr_merchant` accept `one_time` only. Any other combination is rejected with `INVALID_TOKEN_TYPE` on the `type` field.

## Enumeration

`TransactionTokenCreateRequestType`

## Fields

| Name |
|  --- |
| `ONE_TIME` |
| `SUBSCRIPTION` |
| `RECURRING` |

## Example

```php
use UnivaPay\Models\TransactionTokenCreateRequestType;

$transactionTokenCreateRequestType = TransactionTokenCreateRequestType::RECURRING;
```

