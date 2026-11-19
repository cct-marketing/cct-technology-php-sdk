<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory;

use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class FacebookStoryCardCollection extends AbstractCollection
{
    /**
     * @param FacebookStoryCard[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return FacebookStoryCard::class;
    }
}
