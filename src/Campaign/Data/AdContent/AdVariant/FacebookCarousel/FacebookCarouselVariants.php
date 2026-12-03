<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel;

use CCT\SDK\Campaign\Data\AdContent\Image\ImageCollection;
use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class FacebookCarouselVariants extends AbstractCollection
{
    /**
     * @param FacebookCarouselVariant[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public function withImages(ImageCollection $images): self
    {
        $items = array_map(
            static fn (FacebookCarouselVariant $facebookCarouselVariant): FacebookCarouselVariant => $facebookCarouselVariant->withImages($images),
            $this->items
        );

        return self::fromItems(...$items);
    }

    public static function itemClassName(): string
    {
        return FacebookCarouselVariant::class;
    }
}
