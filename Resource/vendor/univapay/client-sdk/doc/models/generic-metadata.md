
# Generic Metadata

A free-form dictionary for custom metadata (for example `order_id`). Reserved keys: `univapay-name` (consumer name) and `univapay-phone-number` (consumer phone number), passed to payment processors that require them (e.g., konbini, bank transfer). Values that look like numbers may be returned as numbers, even when sent as strings, so read every value as `GenericMetadataValue`.

*This model accepts additional fields of type [?string|int|float|bool](../../doc/models/containers/generic-metadata-value.md).*

## Structure

`GenericMetadata`

## Fields

| Name | Type | Tags | Description | Getter | Setter |
|  --- | --- | --- | --- | --- | --- |
| `orderId` | string\|null\|int\|float\|bool\|null | Optional | Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array of any of the above — but not a nested object; the server rejects metadata whose direct property values are JSON objects. | getOrderId(): | setOrderId( orderId): void |
| `univapayName` | string\|null\|int\|float\|bool\|null | Optional | Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array of any of the above — but not a nested object; the server rejects metadata whose direct property values are JSON objects. | getUnivapayName(): | setUnivapayName( univapayName): void |
| `univapayPhoneNumber` | string\|null\|int\|float\|bool\|null | Optional | Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array of any of the above — but not a nested object; the server rejects metadata whose direct property values are JSON objects. | getUnivapayPhoneNumber(): | setUnivapayPhoneNumber( univapayPhoneNumber): void |
| `additionalProperties` | array<string, string\|null\|int\|float\|bool> | Optional | Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array of any of the above — but not a nested object; the server rejects metadata whose direct property values are JSON objects. | findAdditionalProperty(string key): string\|null\|int\|float\|bool | additionalProperty(string key, string\|null\|int\|float\|bool value): void |

## Example

```php
use UnivaPay\Models\Builders\GenericMetadataBuilder;

$genericMetadata = GenericMetadataBuilder::init()
    ->orderId(
        '12345'
    )
    ->build();
```

