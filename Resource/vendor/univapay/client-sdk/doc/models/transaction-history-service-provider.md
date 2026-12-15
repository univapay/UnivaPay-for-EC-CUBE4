
# Transaction History Service Provider

The processor or service provider that handled the payment.

## Enumeration

`TransactionHistoryServiceProvider`

## Fields

| Name |
|  --- |
| `CREDIT` |
| `CONVENIENCE` |
| `BANK_TRANSFER` |
| `PAIDY` |
| `PAY_PAY` |
| `ALIPAY` |
| `WE_CHAT` |
| `DOCOMO` |
| `TEST` |

## Example

```php
use UnivaPay\Models\TransactionHistoryServiceProvider;

$transactionHistoryServiceProvider = TransactionHistoryServiceProvider::BANK_TRANSFER;
```

