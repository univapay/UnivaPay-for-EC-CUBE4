
# Token Event

Event type discriminator — `token_created`, `token_updated`, `token_three_ds_updated`, `token_cvv_auth_updated`, `token_cvv_auth_check_updated`, `token_replaced`, or `recurring_token_deleted`.

## Enumeration

`TokenEvent`

## Fields

| Name | Description |
|  --- | --- |
| `TOKEN_CREATED` | `token_created` event. |
| `TOKEN_UPDATED` | `token_updated` event. |
| `TOKEN_THREE_D_S_UPDATED` | `token_three_ds_updated` event. |
| `TOKEN_CVV_AUTH_UPDATED` | `token_cvv_auth_updated` event. |
| `TOKEN_CVV_AUTH_CHECK_UPDATED` | `token_cvv_auth_check_updated` event. |
| `TOKEN_REPLACED` | `token_replaced` event. |
| `RECURRING_TOKEN_DELETED` | `recurring_token_deleted` event. |

## Example

```php
use UnivaPay\Models\TokenEvent;

$tokenEvent = TokenEvent::TOKEN_THREE_D_S_UPDATED;
```

