<?php

declare(strict_types=1);

namespace CCT\SDK\CampaignFlow\Response;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;
use Ramsey\Uuid\Uuid;

/** @internal */
final class CampaignFlowDefinitionFactory
{
    public static function fromResponse(mixed $data): CampaignFlowDefinition
    {
        if (!$data instanceof \stdClass) {
            throw new \UnexpectedValueException('Campaign flow definition must be a JSON object.');
        }
        if (!property_exists($data, 'uuid') || !is_string($data->uuid) || !Uuid::isValid($data->uuid)) {
            throw new \UnexpectedValueException('Campaign flow uuid must be a UUID string.');
        }
        if (!property_exists($data, 'name') || !is_string($data->name)) {
            throw new \UnexpectedValueException('Campaign flow name must be a string.');
        }
        if (
            !property_exists($data, 'state')
            || !is_string($data->state)
            || !in_array($data->state, ['draft', 'published'], true)
        ) {
            throw new \UnexpectedValueException('Campaign flow state must be draft or published.');
        }
        if (!property_exists($data, 'category') || !is_string($data->category)) {
            throw new \UnexpectedValueException('Campaign flow category must be a present string.');
        }
        if (!property_exists($data, 'version') || !is_int($data->version)) {
            throw new \UnexpectedValueException('Campaign flow version must be an integer.');
        }
        if (!property_exists($data, 'settings') || !$data->settings instanceof \stdClass) {
            throw new \UnexpectedValueException('Campaign flow settings must be a JSON object.');
        }
        if (
            !property_exists($data->settings, 'currency')
            || ($data->settings->currency !== null && !is_string($data->settings->currency))
        ) {
            throw new \UnexpectedValueException('Campaign flow currency must be present and a string or null.');
        }

        return new CampaignFlowDefinition(
            CampaignFlowId::fromString($data->uuid),
            $data->name,
            $data->state,
            Category::tryFrom($data->category) ?? Category::UNKNOWN,
            $data->category,
            $data->version,
            $data->settings->currency,
            self::toAssociativeArray($data)
        );
    }

    private static function toAssociativeArray(array|\stdClass $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $result[$key] = is_array($value) || $value instanceof \stdClass
                ? self::toAssociativeArray($value)
                : $value;
        }

        return $result;
    }
}
