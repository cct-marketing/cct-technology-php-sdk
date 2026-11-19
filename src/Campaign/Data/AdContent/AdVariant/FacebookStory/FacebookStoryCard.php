<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory;

use CCT\SDK\Campaign\Data\AdContent\Image\Image;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class FacebookStoryCard extends AbstractMulti
{
    public function __construct(
        public readonly string $adCreativeId,
        public readonly ?Image $image = null
    ) {
    }
}
