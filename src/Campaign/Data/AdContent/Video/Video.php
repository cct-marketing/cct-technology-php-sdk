<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\Video;

use CCT\SDK\Infrastructure\Assert\Assertion;
use CCT\SDK\Infrastructure\Serialization\Caster\CastToSingleValueObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use CCT\SDK\Infrastructure\ValueObject\Uri;
use CCT\SDK\MediaManagement\ViewModel\MediaVideo;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class Video extends AbstractMulti
{
    public function __construct(
        #[CastToSingleValueObject(Uri::class)]
        public readonly Uri $videoUrl,
        #[CastToSingleValueObject(VideoId::class)]
        public readonly VideoId $uuid,
        #[CastToSingleValueObject(Uri::class)]
        public readonly ?Uri $posterUrl = null
    ) {
    }

    public static function fromMediaVideo(MediaVideo $mediaVideo): self
    {
        $endpoint = $mediaVideo->endpoint();
        Assertion::notNull($endpoint, 'video');

        return new self(
            Uri::fromString($endpoint),
            VideoId::fromString($mediaVideo->id()),
            null !== $mediaVideo->posterUrl ? Uri::fromString($mediaVideo->posterUrl) : null
        );
    }
}
