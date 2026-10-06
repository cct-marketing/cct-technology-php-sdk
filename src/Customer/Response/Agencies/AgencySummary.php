<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response\Agencies;

use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\Name;
use CCT\SDK\Infrastructure\Serialization\Caster\CastToSingleValueObject;
use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\MapperSettings;

/**
 * One element of `GET /api-v2/customers/agencies`. Unlike {@see \CCT\SDK\Customer\Response\List\Agency}
 * the id may be null (an agency without a uuid) and there is no `customers` collection.
 */
#[MapperSettings(serializePublicMethods: false)]
final class AgencySummary extends AbstractMulti
{
    public function __construct(
        #[CastToSingleValueObject(AgencyId::class)]
        public readonly ?AgencyId $id,
        #[CastToSingleValueObject(Name::class)]
        public readonly Name $name,
        #[CastToSingleValueObject(Name::class)]
        public readonly ?Name $tradingName
    ) {
    }
}
