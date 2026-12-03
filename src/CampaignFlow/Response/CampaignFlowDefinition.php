<?php

declare(strict_types=1);

namespace CCT\SDK\CampaignFlow\Response;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;

final class CampaignFlowDefinition
{
    public function __construct(
        private readonly CampaignFlowId $id,
        private readonly string $name,
        private readonly string $state,
        private readonly Category $category,
        private readonly string $rawCategory,
        private readonly int $version,
        private readonly ?string $currency,
        private readonly array $raw
    ) {
    }

    public function id(): CampaignFlowId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function state(): string
    {
        return $this->state;
    }

    public function category(): Category
    {
        return $this->category;
    }

    public function rawCategory(): string
    {
        return $this->rawCategory;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function currency(): ?string
    {
        return $this->currency;
    }

    public function raw(): array
    {
        return $this->raw;
    }

    public function toArray(): array
    {
        return $this->raw;
    }
}
