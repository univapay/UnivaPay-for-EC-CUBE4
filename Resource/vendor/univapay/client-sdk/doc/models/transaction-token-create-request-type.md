
# Transaction Token Create Request Type

Token type to create. The allowed values depend on `payment_type`: `card` accepts all three types; `bank_transfer` accepts `one_time` and `recurring`; `konbini` and `online` accept `one_time`. Other combinations are rejected with `INVALID_TOKEN_TYPE` on the `type` field.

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

