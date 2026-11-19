<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook;

use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class FacebookAdVariants extends AbstractCollection
{
    /**
     * @param FacebookAdVariant[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return FacebookAdVariant::class;
    }
}
