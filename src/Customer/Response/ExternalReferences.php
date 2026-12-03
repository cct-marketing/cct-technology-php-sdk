<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class ExternalReferences extends AbstractCollection
{
    /**
     * @param ExternalReference[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return ExternalReference::class;
    }
}
