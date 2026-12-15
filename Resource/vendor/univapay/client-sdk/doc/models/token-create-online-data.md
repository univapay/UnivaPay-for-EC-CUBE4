
# Token Create Online Data

Token Create Online Data schema.

*This model accepts additional fields of type array.*

## Structure

`TokenCreateOnlineData`

## Fields

| Name | Type | Tags | Description | Getter | Setter |
|  --- | --- | --- | --- | --- | --- |
| `brand` | [`string(BaseOnlineDataBrand)`](../../doc/models/base-online-data-brand.md) | Required | Base Online Data Brand schema. `data.brand` also accepts Alipay+ regional wallets such as `gcash`, `dana` and `kakaopay`, routed through the `alipay_plus_online` gateway family. | getBrand(): string | setBrand(string brand): void |
| `callMethod` | [`string(BaseOnlineDataCallMethod)`](../../doc/models/base-online-data-call-method.md) | Required | Base Online Data Call Method schema. | getCallMethod(): string | setCallMethod(string callMethod): void |
| `osType` | [`?string(BaseOnlineDataOsType)`](../../doc/models/base-online-data-os-type.md) | Optional | Base Online Data Os Type schema. | getOsType(): ?string | setOsType(?string osType): void |
| `userIdentifier` | `?string` | Optional | Consumer specific identifier required by some gateways for fraud prevention. | getUserIdentifier(): ?string | setUserIdentifier(?string userIdentifier): void |
| `userIdentifierSource` | [`?string(BaseOnlineDataUserIdentifierSource)`](../../doc/models/base-online-data-user-identifier-source.md) | Optional | The source of the user identifier | getUserIdentifierSource(): ?string | setUserIdentifierSource(?string userIdentifierSource): void |
| `additionalProperties` | `array<string, array>` | Optional | - | findAdditionalProperty(string key): array | additionalProperty(string key, array value): void |

## Example

```php
use UnivaPay\Models\Builders\TokenCreateOnlineDataBuilder;
use UnivaPay\Models\BaseOnlineDataBrand;
use UnivaPay\Models\BaseOnlineDataCallMethod;

$tokenCreateOnlineData = TokenCreateOnlineDataBuilder::init(
    BaseOnlineDataBrand::WE_CHAT_ONLINE,
    BaseOnlineDataCallMethod::WEB
)
    ->userIdentifier('wechat_open_id_12345')
    ->build();
```

