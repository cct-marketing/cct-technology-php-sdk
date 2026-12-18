<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\Video;

use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;
use CCT\SDK\MediaManagement\ViewModel\MediaCollection;
use CCT\SDK\MediaManagement\ViewModel\MediaVideo;

final class VideoCollection extends AbstractCollection
{
    /**
     * @param Video[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function fromMediaCollection(MediaCollection $mediaCollection): self
    {
        $videos = [];
        foreach ($mediaCollection->items() as $mediaItem) {
            if (!$mediaItem instanceof MediaVideo) {
                continue;
            }
            $videos[] = Video::fromMediaVideo($mediaItem);
        }

        return new self($videos);
    }

    public static function itemClassName(): string
    {
        return Video::class;
    }
}
