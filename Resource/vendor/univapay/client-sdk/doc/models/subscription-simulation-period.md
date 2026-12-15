
# Subscription Simulation Period

Billing frequency for the simulated schedule. Same values as `SubscriptionPeriod`.

## Enumeration

`SubscriptionSimulationPeriod`

## Fields

| Name |
|  --- |
| `DAILY` |
| `WEEKLY` |
| `BIWEEKLY` |
| `MONTHLY` |
| `BIMONTHLY` |
| `QUARTERLY` |
| `SEMIANNUALLY` |
| `ANNUALLY` |

## Example

```php
use UnivaPay\Models\SubscriptionSimulationPeriod;

$subscriptionSimulationPeriod = SubscriptionSimulationPeriod::BIWEEKLY;
```

