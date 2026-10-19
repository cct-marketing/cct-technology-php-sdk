<?php

declare(strict_types=1);

namespace CCT\SDK\Infrastructure\Serialization\Caster;

use Attribute;
use CCT\SDK\CampaignFlow\Response\CampaignFlowItem;
use EventSauce\ObjectHydrator\ObjectMapper;
use EventSauce\ObjectHydrator\PropertyCaster;

#[Attribute(Attribute::TARGET_PARAMETER)]
final class CastCampaignFlowItems implements PropertyCaster
{
    public function cast(mixed $value, ObjectMapper $hydrator): mixed
    {
        if (!is_array($value)) {
            throw new \UnexpectedValueException('Campaign flow items must be an array.');
        }

        foreach ($value as $key => $item) {
            if ($item instanceof CampaignFlowItem) {
                continue;
            }
            if (!is_array($item)) {
                throw new \UnexpectedValueException('Each campaign flow item must be an array or a CampaignFlowItem.');
            }

            $value[$key] = CampaignFlowItem::fromResponse($item, $hydrator);
        }

        return $value;
    }
}
