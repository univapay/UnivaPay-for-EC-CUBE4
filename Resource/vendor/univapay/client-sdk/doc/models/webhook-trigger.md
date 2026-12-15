
# Webhook Trigger

Event type that triggers a webhook notification.

## Enumeration

`WebhookTrigger`

## Fields

| Name | Description |
|  --- | --- |
| `TOKEN_CREATED` | `token_created` event. |
| `TOKEN_UPDATED` | `token_updated` event. |
| `TOKEN_THREE_D_S_UPDATED` | `token_three_ds_updated` event. |
| `TOKEN_CVV_AUTH_UPDATED` | `token_cvv_auth_updated` event. |
| `TOKEN_CVV_AUTH_CHECK_UPDATED` | `token_cvv_auth_check_updated` event. |
| `TOKEN_REPLACED` | `token_replaced` event. |
| `CHARGE_UPDATED` | `charge_updated` event. |
| `CHARGE_FINISHED` | `charge_finished` event. |
| `REFUND_FINISHED` | `refund_finished` event. |
| `CANCEL_FINISHED` | `cancel_finished` event. |
| `CUSTOMS_DECLARATION_FINISHED` | `customs_declaration_finished` event. |
| `RECURRING_TOKEN_DELETED` | `recurring_token_deleted` event. |
| `BANK_TRANSFER_STATUS_UPDATED` | `bank_transfer_status_updated` event. |
| `SUBSCRIPTION_CREATED` | `subscription_created` event. |
| `SUBSCRIPTION_PAYMENT` | `subscription_payment` event. |
| `SUBSCRIPTION_COMPLETED` | `subscription_completed` event. |
| `SUBSCRIPTION_FAILURE` | `subscription_failure` event. |
| `SUBSCRIPTION_CANCELED` | `subscription_canceled` event. |
| `SUBSCRIPTION_SUSPENDED` | `subscription_suspended` event. |

## Example

```php
use UnivaPay\Models\WebhookTrigger;

$webhookTrigger = WebhookTrigger::BANK_TRANSFER_STATUS_UPDATED;
```

