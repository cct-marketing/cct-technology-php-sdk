<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Data\Name;
use CCT\SDK\Customer\Response\AgencyCustomersResult;
use CCT\SDK\Customer\Response\List\Customer;
use CCT\SDK\Exception\SerializationErrorException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class AgencyCustomersTest extends TestCase
{
    private const AGENCY_ID = '22222222-2222-4222-8222-222222222222';

    public function testRequestAndExistingReadonlyItemSurface(): void
    {
        $row = self::row(1);
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], self::json([$row]))]),
            $history
        );

        $result = $client->customerClient()->agencyCustomers(AgencyId::fromString(self::AGENCY_ID));

        $this->assertInstanceOf(AgencyCustomersResult::class, $result);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/api-v2/customers/agencies/' . self::AGENCY_ID . '/customers', $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
        $this->assertSame(1, $result->count());
        $this->assertSame($result->items(), iterator_to_array($result));
        $item = $result->items()[0];
        $this->assertInstanceOf(Customer::class, $item);
        $this->assertInstanceOf(CustomerId::class, $item->id);
        $this->assertInstanceOf(Name::class, $item->name);
        $this->assertInstanceOf(Name::class, $item->tradingName);
        $this->assertSame($row['id'], $item->id->toString());
        $this->assertSame($row['name'], $item->name->toString());
        $this->assertSame($row['trading_name'], $item->tradingName->toString());
        foreach (['id', 'name', 'tradingName'] as $property) {
            $reflection = new \ReflectionProperty(Customer::class, $property);
            $this->assertTrue($reflection->isPublic());
            $this->assertTrue($reflection->isReadOnly());
            $this->assertFalse(method_exists($item, $property));
        }
    }

    /** @dataProvider validTextProvider */
    public function testNamesAndNullableTradingNamesAreNotNormalized(string $name, ?string $tradingName): void
    {
        $row = self::row(1);
        $row['name'] = $name;
        $row['trading_name'] = $tradingName;

        $item = $this->read(self::json([$row]))->items()[0];

        $this->assertSame($name, $item->name->toString());
        $this->assertSame($tradingName, $item->tradingName?->toString());
    }

    public static function validTextProvider(): iterable
    {
        yield 'explicit null' => ['Example Customer', null];
        yield 'empty strings' => ['', ''];
        yield 'numeric-looking name' => ['000123', ' Example Trading '];
        yield 'unicode text' => ['Example Ågency', 'Example 東京'];
    }

    public function testReceivedReversedAndTiedOrderIsPreservedWithoutSorting(): void
    {
        $rows = [self::row(5), self::row(4), self::row(3), self::row(2), self::row(1)];
        foreach (['Zulu', 'Beta', 'Alpha', 'Equal', 'Equal'] as $index => $name) {
            $rows[$index]['name'] = $name;
        }

        $items = $this->read(self::json($rows))->items();

        $this->assertSame(array_column($rows, 'id'), array_map(static fn (Customer $item): string => $item->id->toString(), $items));
        $this->assertSame(array_column($rows, 'name'), array_map(static fn (Customer $item): string => $item->name->toString(), $items));
    }

    /** @dataProvider scaleProvider */
    public function testAllRowsAreReturnedWithoutPaginationOrCountCap(int $count): void
    {
        $rows = [];
        for ($index = $count; $index > 0; --$index) {
            $rows[] = self::row($index);
        }
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], self::json($rows))]),
            $history
        );

        $result = $client->customerClient()->agencyCustomers(AgencyId::fromString(self::AGENCY_ID));

        $this->assertSame($count, $result->count());
        $this->assertCount($count, iterator_to_array($result));
        $this->assertCount(1, $history);
        $this->assertSame('', $history[0]['request']->getUri()->getQuery());
        foreach ($rows as $index => $row) {
            $item = $result->items()[$index];
            $this->assertSame($row['id'], $item->id->toString());
            $this->assertSame($row['name'], $item->name->toString());
            $this->assertSame($row['trading_name'], $item->tradingName?->toString());
        }
        if ($count === 0) {
            $this->assertSame([], $result->items());
        }
    }

    public static function scaleProvider(): iterable
    {
        foreach ([0, 1, 229, 230, 257] as $count) {
            yield 'rows ' . $count => [$count];
        }
    }

    /** @dataProvider invalidRowProvider */
    public function testMissingOrMistypedFieldsFailTheWholeResponse(array $row): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read(self::json([$row]));
    }

    public static function invalidRowProvider(): iterable
    {
        $valid = self::row(1);
        foreach (['id', 'name', 'trading_name'] as $field) {
            $row = $valid;
            unset($row[$field]);
            yield 'missing ' . $field => [$row];
        }
        $invalidValues = [
            'id' => [null, '', 'not-a-uuid', 12, true, [], new \stdClass()],
            'name' => [null, 12, false, [], new \stdClass()],
            'trading_name' => [12, false, [], new \stdClass()],
        ];
        foreach ($invalidValues as $field => $values) {
            foreach ($values as $index => $value) {
                $row = $valid;
                $row[$field] = $value;
                yield $field . ' invalid ' . $index => [$row];
            }
        }
    }

    /** @dataProvider invalidShapeProvider */
    public function testObjectAndListIdentityAndRowShapesRemainStrict(string $body): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read($body);
    }

    public static function invalidShapeProvider(): iterable
    {
        foreach (['{}', 'null', '1', 'true', '"text"', '[null]', '[1]', '[false]', '[[]]', '[["id","name"]]', '[{}]'] as $body) {
            yield $body => [$body];
        }
        yield 'single object' => [self::json(self::row(1))];
        yield 'numeric-keyed object' => ['{"0":' . self::json(self::row(1)) . '}'];
        yield 'non-list indexes' => ['{"2":' . self::json(self::row(1)) . '}'];
    }

    /** @dataProvider invalidPositionProvider */
    public function testInvalidFirstMiddleOrLastRowCannotProducePartialSuccess(int $position): void
    {
        $rows = [self::row(1), self::row(2), self::row(3)];
        unset($rows[$position]['name']);
        $this->expectException(SerializationErrorException::class);

        $this->read(self::json($rows));
    }

    public static function invalidPositionProvider(): iterable
    {
        yield 'first' => [0];
        yield 'middle' => [1];
        yield 'last' => [2];
    }

    public function testResultSerializesExplicitRowsInReceivedOrder(): void
    {
        $rows = self::serializationRows();

        $result = $this->read(self::json($rows));

        $this->assertSame($rows, $result->toArray());
        $this->assertSame(json_encode($rows, JSON_THROW_ON_ERROR), $result->toString());
        $this->assertSame(json_encode($rows, JSON_THROW_ON_ERROR), (string) $result);
        $this->assertSame('00-Ärende 東京', $result->toArray()[1]['name']);
        $this->assertNull($result->toArray()[1]['trading_name']);
        $this->assertSame(['id', 'name', 'trading_name'], array_keys($result->toArray()[0]));
    }

    public function testEmptyResultSerializesToAnEmptyList(): void
    {
        $result = $this->read('[]');

        $this->assertSame([], $result->toArray());
        $this->assertSame('[]', $result->toString());
        $this->assertSame('[]', (string) $result);
        $this->assertTrue($result->equals($this->read('[]')));
        $this->assertTrue($result->equals(new AgencyCustomersResult([])));
        $this->assertFalse($result->equals($this->read(self::json([self::row(1)]))));
        $this->assertFalse($result->contains(self::customer(self::row(1))));
    }

    public function testResultEqualityComparesRowsOrderAndLength(): void
    {
        $rows = self::serializationRows();
        $result = $this->read(self::json($rows));
        $changed = $rows;
        $changed[1]['name'] = '00-Ärende 東京 ';
        $changedTrading = $rows;
        $changedTrading[1]['trading_name'] = 'Example Trading';

        $this->assertTrue($result->equals($this->read(self::json($rows))));
        $this->assertFalse($result->equals($this->read(self::json(array_reverse($rows)))));
        $this->assertFalse($result->equals($this->read(self::json($changed))));
        $this->assertFalse($result->equals($this->read(self::json($changedTrading))));
        $this->assertFalse($result->equals($this->read(self::json([$rows[0]]))));
        $this->assertFalse($result->equals(new AgencyCustomersResult([])));
    }

    public function testResultContainsComparesCustomersByValue(): void
    {
        $rows = self::serializationRows();
        $result = $this->read(self::json($rows));
        $different = $rows[1];
        $different['trading_name'] = 'Example Trading';

        $this->assertTrue($result->contains(self::customer($rows[0])));
        $this->assertTrue($result->contains(self::customer($rows[1])));
        $this->assertFalse($result->contains(self::customer($different)));
        $this->assertFalse($result->contains(self::customer(self::row(9))));
    }

    private function read(string $body): AgencyCustomersResult
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(new MockHandler([new Response(200, [], $body)]));

        return $client->customerClient()->agencyCustomers(AgencyId::fromString(self::AGENCY_ID));
    }

    private static function row(int $number): array
    {
        return [
            'id' => sprintf('11111111-1111-4111-8111-%012d', $number),
            'name' => 'Example Customer ' . $number,
            'trading_name' => $number % 2 === 0 ? null : 'Example Trading ' . $number,
        ];
    }

    private static function serializationRows(): array
    {
        return [
            ['id' => '11111111-1111-4111-8111-000000000001', 'name' => '007 Example', 'trading_name' => 'Example Trading'],
            ['id' => '11111111-1111-4111-8111-000000000002', 'name' => '00-Ärende 東京', 'trading_name' => null],
        ];
    }

    private static function customer(array $row): Customer
    {
        return new Customer(
            CustomerId::fromString($row['id']),
            Name::fromString($row['name']),
            $row['trading_name'] === null ? null : Name::fromString($row['trading_name'])
        );
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
