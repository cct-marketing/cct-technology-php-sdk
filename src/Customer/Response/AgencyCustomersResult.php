<?php

declare(strict_types=1);

namespace CCT\SDK\Customer\Response;

use CCT\SDK\Customer\Response\List\Customer;
use CCT\SDK\Infrastructure\ValueObject\AbstractCollection;
use CCT\SDK\Infrastructure\ValueObject\ValueObjectInterface;
use EventSauce\ObjectHydrator\DoNotSerialize;

final class AgencyCustomersResult extends AbstractCollection
{
    /**
     * @param Customer[] $items
     */
    public function __construct(array $items)
    {
        parent::__construct($items);
    }

    public static function itemClassName(): string
    {
        return Customer::class;
    }

    /**
     * Rows are built from the public properties so the legacy customer serializer is never involved.
     */
    #[DoNotSerialize]
    public function toArray(): array
    {
        return array_map(
            static fn (Customer $item): array => self::row($item),
            array_values($this->items)
        );
    }

    #[DoNotSerialize]
    public function toString(): string
    {
        return (string) json_encode($this->toArray(), JSON_THROW_ON_ERROR);
    }

    #[DoNotSerialize]
    public function __toString(): string
    {
        return $this->toString();
    }

    public function equals(ValueObjectInterface $valueObject): bool
    {
        return $valueObject instanceof static && $valueObject->toArray() === $this->toArray();
    }

    public function contains(ValueObjectInterface $item): bool
    {
        if (!$item instanceof Customer) {
            return false;
        }

        return in_array(self::row($item), $this->toArray(), true);
    }

    private static function row(Customer $item): array
    {
        return [
            'id' => $item->id->toString(),
            'name' => $item->name->toString(),
            'trading_name' => $item->tradingName?->toString(),
        ];
    }
}
