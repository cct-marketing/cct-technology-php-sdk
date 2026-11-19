<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory;

use CCT\SDK\Infrastructure\Serialization\Caster\CastToCollectionObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class FacebookStoryAdVariant extends AbstractMulti
{
    public function __construct(
        #[CastToCollectionObject(FacebookStoryCardCollection::class)]
        public readonly FacebookStoryCardCollection $cards
    ) {
    }
}
