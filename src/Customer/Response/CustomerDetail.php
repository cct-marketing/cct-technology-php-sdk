<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Data\LengthUnit;
use CCT\SDK\Customer\Data\Name;

final class CustomerDetail
{
    public function __construct(
        private readonly CustomerId $id,
        private readonly Name $name,
        private readonly ?Name $tradingName,
        private readonly ?AgencyId $agencyId,
        private readonly ExternalReferences $externalReferences,
        private readonly LengthUnit $lengthUnit,
        private readonly Currency $currency,
        private readonly bool $active,
        private readonly ?string $agencyIdentifier = null
    ) {
    }

    public function id(): CustomerId
    {
        return $this->id;
    }

    public function name(): Name
    {
        return $this->name;
    }

    public function tradingName(): ?Name
    {
        return $this->tradingName;
    }

    public function agencyId(): ?AgencyId
    {
        return $this->agencyId;
    }

    public function externalReferences(): ExternalReferences
    {
        return $this->externalReferences;
    }

    public function lengthUnit(): LengthUnit
    {
        return $this->lengthUnit;
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    /**
     * The agency's own identifier, as Campaign Wizard names the agency in its contexts (`agency:<identifier>`);
     * null when Monolith answers an empty one.
     */
    public function agencyIdentifier(): ?string
    {
        return $this->agencyIdentifier;
    }

    /** Whether the customer is active. Monolith still answers the detail of an inactive customer. */
    public function isActive(): bool
    {
        return $this->active;
    }
}
