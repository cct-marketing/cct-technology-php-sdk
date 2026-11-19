<?php

declare(strict_types=1);

namespace CCT\SDK\Campaign\Data\Options;

use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use CCT\SDK\Infrastructure\ValueObject\Enabled;
use EventSauce\ObjectHydrator\MapperSettings;

#[MapperSettings(serializePublicMethods: false)]
final class CampaignStickers extends AbstractMulti
{
    public function __construct(
        public readonly AdCreativeSticker $adCreative,
        public readonly AgentSticker $agentSticker
    ) {
    }

    public static function allDisabled(): self
    {
        return new self(new AdCreativeSticker(Enabled::fromMixed(false)), new AgentSticker(Enabled::fromMixed(false)));
    }
}
