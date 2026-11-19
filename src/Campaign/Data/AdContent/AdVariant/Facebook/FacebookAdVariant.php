<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook;

use CCT\SDK\Campaign\Data\AdContent\Image\ImageCollection;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoCollection;
use CCT\SDK\Infrastructure\Assert\Assertion;
use CCT\SDK\Infrastructure\Serialization\Caster\CastToCollectionObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class FacebookAdVariant extends AbstractMulti
{
    public function __construct(
        public readonly string $heading,
        public readonly string $text,
        public readonly string $description,
        #[CastToCollectionObject(ImageCollection::class)]
        public readonly ImageCollection $images,
        #[CastToCollectionObject(VideoCollection::class)]
        public readonly VideoCollection $videos
    ) {
        Assertion::maxLength($heading, 50, self::errorPropertyPath());
        Assertion::maxLength($text, 200, self::errorPropertyPath());
        Assertion::maxLength($description, 200, self::errorPropertyPath());
    }
}
