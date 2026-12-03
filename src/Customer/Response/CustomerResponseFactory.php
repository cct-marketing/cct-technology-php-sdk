<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Data\LengthUnit;
use CCT\SDK\Customer\Data\Name;
use CCT\SDK\Customer\Response\List\Customer;
use Ramsey\Uuid\Uuid;

/** @internal */
final class CustomerResponseFactory
{
    public static function agencyCustomers(mixed $data): AgencyCustomersResult
    {
        if (!is_array($data) || !array_is_list($data)) {
            throw new \UnexpectedValueException('Agency customers must be a JSON list.');
        }

        $items = [];
        foreach ($data as $row) {
            if (!$row instanceof \stdClass) {
                throw new \UnexpectedValueException('Each agency customer must be a JSON object.');
            }

            if (!property_exists($row, 'id') || !is_string($row->id) || !Uuid::isValid($row->id)) {
                throw new \UnexpectedValueException('Customer id must be a UUID string.');
            }
            if (!property_exists($row, 'name') || !is_string($row->name)) {
                throw new \UnexpectedValueException('Customer name must be a string.');
            }
            if (!property_exists($row, 'trading_name') || ($row->trading_name !== null && !is_string($row->trading_name))) {
                throw new \UnexpectedValueException('Customer trading_name must be present and a string or null.');
            }

            $items[] = new Customer(
                CustomerId::fromString($row->id),
                Name::fromString($row->name),
                $row->trading_name === null ? null : Name::fromString($row->trading_name)
            );
        }

        return new AgencyCustomersResult($items);
    }

    public static function customerDetail(mixed $data): CustomerDetail
    {
        if (!$data instanceof \stdClass) {
            throw new \UnexpectedValueException('Customer detail must be a JSON object.');
        }
        if (!property_exists($data, 'uuid') || !is_string($data->uuid) || !Uuid::isValid($data->uuid)) {
            throw new \UnexpectedValueException('Customer uuid must be a UUID string.');
        }
        if (!property_exists($data, 'name') || !is_string($data->name)) {
            throw new \UnexpectedValueException('Customer name must be a string.');
        }
        if (
            !property_exists($data, 'trading_name')
            || ($data->trading_name !== null && !is_string($data->trading_name))
        ) {
            throw new \UnexpectedValueException('Customer trading_name must be present and a string or null.');
        }
        if (!property_exists($data, 'agency_uuid')) {
            throw new \UnexpectedValueException('Customer agency_uuid must be present and a UUID string or null.');
        }
        $agencyUuid = $data->agency_uuid;
        if ($agencyUuid === null) {
            $agencyId = null;
        } elseif (is_string($agencyUuid) && Uuid::isValid($agencyUuid)) {
            $agencyId = AgencyId::fromString($agencyUuid);
        } else {
            throw new \UnexpectedValueException('Customer agency_uuid must be present and a UUID string or null.');
        }
        if (!property_exists($data, 'length_unit') || !is_string($data->length_unit)) {
            throw new \UnexpectedValueException('Customer length_unit must be a string.');
        }
        $lengthUnit = LengthUnit::tryFrom($data->length_unit);
        if ($lengthUnit === null) {
            throw new \UnexpectedValueException('Customer length_unit must be km or mi.');
        }
        if (
            !property_exists($data, 'currency')
            || !is_string($data->currency)
            || preg_match('/\A[A-Z]{3}\z/', $data->currency) !== 1
        ) {
            throw new \UnexpectedValueException('Customer currency must be exactly three uppercase ASCII letters.');
        }
        if (!property_exists($data, 'agency_identifier') || !is_string($data->agency_identifier)) {
            throw new \UnexpectedValueException('Customer agency_identifier must be a string.');
        }
        if (!property_exists($data, 'active') || !is_bool($data->active)) {
            throw new \UnexpectedValueException('Customer active must be a boolean.');
        }
        if (
            !property_exists($data, 'external_references')
            || !is_array($data->external_references)
            || !array_is_list($data->external_references)
        ) {
            throw new \UnexpectedValueException('Customer external_references must be a JSON list.');
        }

        $references = [];
        foreach ($data->external_references as $row) {
            if (!$row instanceof \stdClass) {
                throw new \UnexpectedValueException('Each external reference must be a JSON object.');
            }
            if (
                !property_exists($row, 'id') || !is_int($row->id)
                || !property_exists($row, 'customer_id') || !is_int($row->customer_id)
            ) {
                throw new \UnexpectedValueException('External reference id and customer_id must be integers.');
            }
            if (!property_exists($row, 'external_id') || !is_string($row->external_id)) {
                throw new \UnexpectedValueException('External reference external_id must be a string.');
            }
            if (
                !property_exists($row, 'external_app_id')
                || ($row->external_app_id !== null && !is_int($row->external_app_id))
            ) {
                throw new \UnexpectedValueException('external_app_id must be present and an integer or null.');
            }
            if (
                !property_exists($row, 'external_app_name')
                || ($row->external_app_name !== null && !is_string($row->external_app_name))
            ) {
                throw new \UnexpectedValueException('external_app_name must be present and a string or null.');
            }

            $references[] = new ExternalReference(
                $row->id,
                $row->external_id,
                $row->external_app_id,
                $row->external_app_name
            );
        }

        return new CustomerDetail(
            CustomerId::fromString($data->uuid),
            Name::fromString($data->name),
            $data->trading_name === null ? null : Name::fromString($data->trading_name),
            $agencyId,
            new ExternalReferences($references),
            $lengthUnit,
            Currency::fromString($data->currency),
            $data->active,
            $data->agency_identifier === '' ? null : $data->agency_identifier
        );
    }
}
