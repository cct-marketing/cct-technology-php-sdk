<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\Infrastructure\ValueObject\AbstractMulti;
use EventSauce\ObjectHydrator\DoNotSerialize;

final class ExternalReference extends AbstractMulti
{
    public function __construct(
        private readonly int $id,
        private readonly string $externalId,
        private readonly ?int $externalAppId,
        private readonly ?string $externalAppName
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function externalId(): string
    {
        return $this->externalId;
    }

    public function externalAppId(): ?int
    {
        return $this->externalAppId;
    }

    public function externalAppName(): ?string
    {
        return $this->externalAppName;
    }

    #[DoNotSerialize]
    public function toArray(): array
    {
        return parent::toArray();
    }

    #[DoNotSerialize]
    public function toString(): string
    {
        return parent::toString();
    }

    #[DoNotSerialize]
    public function __toString(): string
    {
        return parent::__toString();
    }
}
