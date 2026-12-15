<?php

declare(strict_types=1);

/*
 * UnivapayClientSdk
 *
 * This file was automatically generated for Univapay by APIMATIC v3.0 ( https://www.apimatic.io ).
 */

namespace UnivaPay\Models;

use stdClass;
use UnivaPay\ApiHelper;

/**
 * A free-form dictionary for custom metadata (for example `order_id`). Reserved keys: `univapay-name`
 * (consumer name) and `univapay-phone-number` (consumer phone number), passed to payment processors
 * that require them (e.g., konbini, bank transfer). Values that look like numbers may be returned as
 * numbers, even when sent as strings, so read every value as `GenericMetadataValue`.
 */
class GenericMetadata implements \JsonSerializable
{
    /**
     * @var string|null|int|float|bool|null
     */
    private $orderId;

    /**
     * @var string|null|int|float|bool|null
     */
    private $univapayName;

    /**
     * @var string|null|int|float|bool|null
     */
    private $univapayPhoneNumber;

    /**
     * Returns Order Id.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @return string|null|int|float|bool|null
     */
    public function getOrderId()
    {
        return $this->orderId;
    }

    /**
     * Sets Order Id.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @maps order_id
     * @mapsBy anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float,bool)[]),null)
     *
     * @param string|null|int|float|bool|null $orderId
     */
    public function setOrderId($orderId): void
    {
        $this->orderId = $orderId;
    }

    /**
     * Returns Univapay Name.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @return string|null|int|float|bool|null
     */
    public function getUnivapayName()
    {
        return $this->univapayName;
    }

    /**
     * Sets Univapay Name.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @maps univapay-name
     * @mapsBy anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float,bool)[]),null)
     *
     * @param string|null|int|float|bool|null $univapayName
     */
    public function setUnivapayName($univapayName): void
    {
        $this->univapayName = $univapayName;
    }

    /**
     * Returns Univapay Phone Number.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @return string|null|int|float|bool|null
     */
    public function getUnivapayPhoneNumber()
    {
        return $this->univapayPhoneNumber;
    }

    /**
     * Sets Univapay Phone Number.
     * Allowed values for metadata properties. Values may be a string, number, boolean, null, or an array
     * of any of the above — but not a nested object; the server rejects metadata whose direct property
     * values are JSON objects.
     *
     * @maps univapay-phone-number
     * @mapsBy anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float,bool)[]),null)
     *
     * @param string|null|int|float|bool|null $univapayPhoneNumber
     */
    public function setUnivapayPhoneNumber($univapayPhoneNumber): void
    {
        $this->univapayPhoneNumber = $univapayPhoneNumber;
    }

    /**
     * Converts the GenericMetadata object to a human-readable string representation.
     *
     * @return string The string representation of the GenericMetadata object.
     */
    public function __toString(): string
    {
        return ApiHelper::stringify(
            'GenericMetadata',
            [
                'orderId' => $this->orderId,
                'univapayName' => $this->univapayName,
                'univapayPhoneNumber' => $this->univapayPhoneNumber,
                'additionalProperties' => $this->additionalProperties
            ]
        );
    }

    protected $propertyNames = ['order_id', 'univapay-name', 'univapay-phone-number'];

    private $additionalProperties = [];

    /**
     * Add an additional property to this model.
     *
     * @mapsBy anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float,bool)[])
     *
     * @param string $name Name of property.
     * @param string|null|int|float|bool $value Value of property.
     */
    public function addAdditionalProperty(string $name, $value)
    {
        if (in_array($name, $this->propertyNames, true)) {
            throw new \InvalidArgumentException(
                "The additional property key, '$name' conflicts with one of the model's properties"
            );
        }

        $this->additionalProperties[$name] = $value;
    }

    /**
     * Find an additional property by name in this model or false if property does not exist.
     *
     * @param string $name Name of property.
     *
     * @return string|null|int|float|bool|false Value of the property.
     */
    public function findAdditionalProperty(string $name)
    {
        if (isset($this->additionalProperties[$name])) {
            return $this->additionalProperties[$name];
        }
        return false;
    }

    /**
     * Extract all additional properties.
     */
    private function extractAdditionalProperties(): array
    {
        return array_map(
            function ($value) {
                return ApiHelper::getJsonHelper()
                    ->verifyTypes(
                        $value,
                        'anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float,bool)[])'
                    );
            },
            $this->additionalProperties
        );
    }

    /**
     * Encode this object to JSON
     *
     * @param bool $asArrayWhenEmpty Whether to serialize this model as an array whenever no fields
     *        are set. (default: false)
     *
     * @return array|stdClass
     */
    #[\ReturnTypeWillChange] // @phan-suppress-current-line PhanUndeclaredClassAttribute for (php < 8.1)
    public function jsonSerialize(bool $asArrayWhenEmpty = false)
    {
        $json = [];
        if (isset($this->orderId)) {
            $json['order_id']              =
                ApiHelper::getJsonHelper()->verifyTypes(
                    $this->orderId,
                    'anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float' .
                    ',bool)[]),null)'
                );
        }
        if (isset($this->univapayName)) {
            $json['univapay-name']         =
                ApiHelper::getJsonHelper()->verifyTypes(
                    $this->univapayName,
                    'anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float' .
                    ',bool)[]),null)'
                );
        }
        if (isset($this->univapayPhoneNumber)) {
            $json['univapay-phone-number'] =
                ApiHelper::getJsonHelper()->verifyTypes(
                    $this->univapayPhoneNumber,
                    'anyOf(anyOf(anyOf(string,null),int,float,bool,anyOf(anyOf(string,null),int,float' .
                    ',bool)[]),null)'
                );
        }
        $json = array_merge($json, $this->extractAdditionalProperties());

        return (!$asArrayWhenEmpty && empty($json)) ? new stdClass() : $json;
    }
}
