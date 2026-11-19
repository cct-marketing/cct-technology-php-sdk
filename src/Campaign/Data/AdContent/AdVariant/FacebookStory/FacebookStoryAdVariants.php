<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory;

use CCT\SDK\Infrastructure\Serialization\Caster\CastToCollectionObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class FacebookStoryAdVariants extends AbstractMulti
{
    public function __construct(
        #[CastToCollectionObject(FacebookStoryAdVariantCollection::class)]
        public readonly FacebookStoryAdVariantCollection $variants,
        public readonly bool $enabled,
        public readonly bool $showForm
    ) {
    }

    public static function disabled(): self
    {
        return new self(FacebookStoryAdVariantCollection::emptyList(), false, false);
    }
}
