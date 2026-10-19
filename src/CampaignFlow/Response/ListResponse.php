<?php

declare(strict_types=1);

namespace CCT\SDK\CampaignFlow\Response;

use CCT\SDK\Infrastructure\Serialization\Caster\CastCampaignFlowItems;
use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;

final class ListResponse extends AbstractCollection
{
    /**
     * @param CampaignFlowItem[] $items
     */
    public function __construct(#[CastCampaignFlowItems] array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return CampaignFlowItem::class;
    }
}
