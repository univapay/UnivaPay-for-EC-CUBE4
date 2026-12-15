
# Webhook Active Filter

Filter webhooks by active status. A webhook stopped after failed deliveries is `inactive`.

## Enumeration

`WebhookActiveFilter`

## Fields

| Name |
|  --- |
| `ACTIVE` |
| `INACTIVE` |
| `ALL` |

## Example

```php
use UnivaPay\Models\WebhookActiveFilter;

$webhookActiveFilter = WebhookActiveFilter::ACTIVE;
```

