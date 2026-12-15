
# Base Online Data Brand

Base Online Data Brand schema. `data.brand` also accepts Alipay+ regional wallets such as `gcash`, `dana` and `kakaopay`, routed through the `alipay_plus_online` gateway family.

## Enumeration

`BaseOnlineDataBrand`

## Fields

| Name |
|  --- |
| `ALIPAY_ONLINE` |
| `ALIPAY_PLUS_ONLINE` |
| `PAY_PAY_ONLINE` |
| `WE_CHAT_ONLINE` |
| `D_BARAI_ONLINE` |
| `ALIPAY_CHINA` |
| `ALIPAY_HK` |
| `GCASH` |
| `DANA` |
| `TRUEMONEY` |
| `KAKAOPAY` |
| `TNG` |
| `RABBIT_LINE_PAY` |
| `BPI` |
| `BOOST` |
| `TINABA` |
| `NAVER_PAY` |
| `TOSS_PAY` |
| `MAYA` |
| `GRAB_SG` |
| `KREDIVO_ID` |
| `K_PLUS` |
| `KASPI_KZ` |

## Example

```php
use UnivaPay\Models\BaseOnlineDataBrand;

$baseOnlineDataBrand = BaseOnlineDataBrand::ALIPAY_HK;
```

