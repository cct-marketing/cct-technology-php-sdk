<?php

declare(strict_types=1);

namespace CCT\SDK\CampaignFlow\Response;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;
use CCT\SDK\CampaignFlow\Data\PeriodSettings;
use CCT\SDK\CampaignFlow\Data\Pricing;
use CCT\SDK\CampaignFlow\Data\Settings;
use CCT\SDK\Infrastructure\Serialization\Caster\CastToCollectionObject;
use CCT\SDK\Infrastructure\Serialization\Caster\CastToSingleValueObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\DoNotSerialize;
use EventSauce\ObjectHydrator\ObjectMapper;

final class CampaignFlowItem extends AbstractMulti
{
    private ?string $rawCategory = null;

    public function __construct(
        #[CastToSingleValueObject(CampaignFlowId::class)]
        public readonly CampaignFlowId $id,
        public readonly string $name,
        public readonly string $label,
        #[CastToCollectionObject(Pricing::class)]
        public readonly Pricing $pricing,
        public readonly Category $category,
        public readonly Settings $settings,
        public readonly PeriodSettings $periodSettings
    ) {
    }

    /** @internal */
    public static function fromResponse(array $payload, ObjectMapper $hydrator): self
    {
        if (!array_key_exists('category', $payload) || !is_string($payload['category'])) {
            throw new \UnexpectedValueException('Campaign flow category must be a present string.');
        }

        $rawCategory = $payload['category'];
        $payload['category'] = (Category::tryFrom($rawCategory) ?? Category::UNKNOWN)->value;

        $item = $hydrator->hydrateObject(self::class, $payload);
        $item->rawCategory = $rawCategory;

        return $item;
    }

    #[DoNotSerialize]
    public function rawCategory(): string
    {
        return $this->rawCategory ?? $this->category->value;
    }
}
