<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\Customer\Response\Agencies\AgencySummary;
use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class AgenciesResult extends AbstractCollection
{
    /**
     * @param AgencySummary[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return AgencySummary::class;
    }
}
