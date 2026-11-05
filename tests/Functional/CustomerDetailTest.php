<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Data\LengthUnit;
use CCT\SDK\Customer\Data\Name;
use CCT\SDK\Customer\Response\CustomerDetail;
use CCT\SDK\Customer\Response\ExternalReference;
use CCT\SDK\Customer\Response\ExternalReferences;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CustomerDetailTest extends TestCase
{
    private const CUSTOMER_ID = '11111111-1111-4111-8111-111111111111';
    private const AGENCY_ID = '22222222-2222-4222-8222-222222222222';

    /** @dataProvider unitProvider */
    public function testExactRequestAndAllTypedGetters(string $unit, LengthUnit $expectedUnit): void
    {
        $detail = self::detail();
        $detail['length_unit'] = $unit;
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], self::json($detail))]),
            $history
        );

        $result = $client->customerClient()->get(CustomerId::fromString(self::CUSTOMER_ID));

        $this->assertInstanceOf(CustomerDetail::class, $result);
        $this->assertInstanceOf(CustomerId::class, $result->id());
        $this->assertInstanceOf(Name::class, $result->name());
        $this->assertInstanceOf(Name::class, $result->tradingName());
        $this->assertInstanceOf(AgencyId::class, $result->agencyId());
        $this->assertInstanceOf(ExternalReferences::class, $result->externalReferences());
        $this->assertInstanceOf(Currency::class, $result->currency());
        $this->assertSame(self::CUSTOMER_ID, $result->id()->toString());
        $this->assertSame('Example Customer', $result->name()->toString());
        $this->assertSame('Example Trading', $result->tradingName()->toString());
        $this->assertSame(self::AGENCY_ID, $result->agencyId()->toString());
        $this->assertSame($expectedUnit, $result->lengthUnit());
        $this->assertSame('SEK', $result->currency()->toString());
        $this->assertTrue($result->isActive());
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/api-v2/customers/view', $request->getUri()->getPath());
        $this->assertSame('id=' . self::CUSTOMER_ID, $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
        $references = iterator_to_array($result->externalReferences());
        $this->assertSame($result->externalReferences()->items(), $references);
        $this->assertSame(2, $result->externalReferences()->count());
        $this->assertInstanceOf(ExternalReference::class, $references[0]);
        $this->assertSame(3, $references[0]->id());
        $this->assertSame('00020', $references[0]->externalId());
        $this->assertSame(4, $references[0]->externalAppId());
        $this->assertSame('Example Integration', $references[0]->externalAppName());
        $this->assertSame(0, $references[1]->id());
        $this->assertSame('office-2', $references[1]->externalId());
        $this->assertNull($references[1]->externalAppId());
        $this->assertNull($references[1]->externalAppName());
        $this->assertFalse(method_exists($references[0], 'customerId'));
        $this->assertFalse(method_exists($references[0], 'customer_id'));
    }

    public static function unitProvider(): iterable
    {
        yield 'kilometres' => ['km', LengthUnit::KM];
        yield 'miles' => ['mi', LengthUnit::MI];
    }

    public function testExplicitNullableFieldsAndEmptyReferencesRemainValid(): void
    {
        $detail = self::detail();
        $detail['agency_uuid'] = null;
        $detail['trading_name'] = null;
        $detail['external_references'] = [];

        $result = $this->read(self::json($detail));

        $this->assertNull($result->agencyId());
        $this->assertNull($result->tradingName());
        $this->assertSame(0, $result->externalReferences()->count());
        $this->assertSame([], iterator_to_array($result->externalReferences()));
        $this->assertSame(self::CUSTOMER_ID, $result->id()->toString());
        $this->assertSame(LengthUnit::KM, $result->lengthUnit());
    }

    /** @dataProvider referenceCountProvider */
    public function testReferenceOrderDuplicatesAndUnconstrainedIntegersArePreserved(int $count): void
    {
        $detail = self::detail();
        $detail['external_references'] = [];
        for ($index = $count; $index > 0; --$index) {
            $detail['external_references'][] = [
                'id' => $index % 3 - 1,
                'customer_id' => -$index,
                'external_id' => sprintf('%05d', $index),
                'external_app_id' => $index % 2 === 0 ? 0 : -$index,
                'external_app_name' => $index % 2 === 0 ? null : '',
            ];
        }

        $references = $this->read(self::json($detail))->externalReferences();

        $this->assertSame($count, $references->count());
        $this->assertReferencesMatch($detail['external_references'], $references);
        $zero = ['id' => 0, 'customer_id' => 0, 'external_id' => '', 'external_app_id' => null, 'external_app_name' => null];
        $detail['external_references'] = [$zero, $zero, self::reference(), self::reference()];
        $duplicates = $this->read(self::json($detail))->externalReferences();
        $this->assertSame(4, $duplicates->count());
        $this->assertReferencesMatch($detail['external_references'], $duplicates);
    }

    private function assertReferencesMatch(array $expectedRows, ExternalReferences $references): void
    {
        foreach ($references as $index => $reference) {
            $expected = $expectedRows[$index];
            $this->assertSame($expected['id'], $reference->id());
            $this->assertSame($expected['external_id'], $reference->externalId());
            $this->assertSame($expected['external_app_id'], $reference->externalAppId());
            $this->assertSame($expected['external_app_name'], $reference->externalAppName());
        }
    }

    public static function referenceCountProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'several with duplicates' => [7];
        yield 'many references' => [257];
    }

    public function testTheAgencyIdentifierIsReadAsTextAndAnEmptyOneIsNull(): void
    {
        $this->assertSame('2491', $this->read(self::json(self::detail()))->agencyIdentifier());

        $detail = self::detail();
        $detail['agency_identifier'] = '';

        $this->assertNull($this->read(self::json($detail))->agencyIdentifier());
    }

    public function testAnInactiveCustomerIsReadWithItsFlag(): void
    {
        $detail = self::detail();
        $detail['active'] = false;

        $this->assertFalse($this->read(self::json($detail))->isActive());
    }

    /** @dataProvider currencyProvider */
    public function testDetailCurrencyIsSyntaxOnlyAndPreserved(string $currency): void
    {
        $detail = self::detail();
        $detail['currency'] = $currency;

        $result = $this->read(self::json($detail));

        $this->assertSame($currency, $result->currency()->toString());
        $this->assertSame(LengthUnit::KM, $result->lengthUnit());
        $this->assertSame('00020', $result->externalReferences()->items()[0]->externalId());
    }

    public static function currencyProvider(): iterable
    {
        foreach (['SEK', 'EUR', 'TYR', 'ZZZ'] as $currency) {
            yield $currency => [$currency];
        }
    }

    /** @dataProvider sharedCurrencyProvider */
    public function testSharedCurrencyStillAcceptsShortAndLowercaseText(string $currency): void
    {
        $this->assertSame($currency, Currency::fromString($currency)->toString());
    }

    public static function sharedCurrencyProvider(): iterable
    {
        foreach (['', 'x', 'sek', 'TYR', 'SEK'] as $currency) {
            yield 'text ' . $currency => [$currency];
        }
    }

    public function testSharedCurrencyStillRejectsOverlongTextWithItsExistingAssertion(): void
    {
        $this->expectException(AssertionFailedException::class);

        Currency::fromString('SEKK');
    }

    /** @dataProvider invalidDetailProvider */
    public function testMissingMistypedOrMalformedDetailFailsWithoutPartialData(array $detail): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read(self::json($detail));
    }

    public static function invalidDetailProvider(): iterable
    {
        $valid = self::detail();
        foreach (array_keys($valid) as $field) {
            $detail = $valid;
            unset($detail[$field]);
            yield 'missing ' . $field => [$detail];
        }
        $old = $valid;
        unset($old['external_references'], $old['length_unit'], $old['currency'], $old['active']);
        yield 'old successful detail without additions' => [$old];
        $invalidValues = [
            'uuid' => [null, '', 'not-a-uuid', 12, false, [], new \stdClass()],
            'name' => [null, 12, false, [], new \stdClass()],
            'trading_name' => [12, false, [], new \stdClass()],
            'agency_uuid' => ['', 'not-a-uuid', 12, false, [], new \stdClass()],
            'agency_identifier' => [null, 2491, false, [], new \stdClass()],
            'length_unit' => [null, '', 'miles', 'KM', 'Mi', ' km', 'mi ', 1, false, [], new \stdClass()],
            'currency' => [null, '', 'SE', 'SEKK', 'sek', 'SeK', 'SE1', ' SEK', 'SEK ', "SEK\n", "SEK\r\n", 'ÅBC', 'ＳＥＫ', 123, false, [], new \stdClass()],
            'active' => [null, 1, 0, '1', 'true', '', [], new \stdClass()],
            'external_references' => [null, 1, false, '[]', new \stdClass(), (object) ['0' => self::reference()], [null], [1], [false], [[]], [[1, 2]], [new \stdClass()]],
        ];
        foreach ($invalidValues as $field => $values) {
            foreach ($values as $index => $value) {
                $detail = $valid;
                $detail[$field] = $value;
                yield $field . ' invalid ' . $index => [$detail];
            }
        }
    }

    /** @dataProvider invalidReferenceProvider */
    public function testEveryReferenceKeyIsRequiredAndNativeTypesAreStrict(array $reference): void
    {
        $detail = self::detail();
        $detail['external_references'] = [self::reference(), $reference, self::reference()];
        $this->expectException(SerializationErrorException::class);

        $this->read(self::json($detail));
    }

    public static function invalidReferenceProvider(): iterable
    {
        $valid = self::reference();
        foreach (array_keys($valid) as $field) {
            $reference = $valid;
            unset($reference[$field]);
            yield 'missing ' . $field => [$reference];
        }
        $invalidValues = [
            'id' => [null, '12', 12.0, true, [], new \stdClass()],
            'customer_id' => [null, '20', 20.0, false, [], new \stdClass()],
            'external_id' => [null, 12, 12.0, false, [], new \stdClass()],
            'external_app_id' => ['4', 4.0, false, [], new \stdClass()],
            'external_app_name' => [12, false, [], new \stdClass()],
        ];
        foreach ($invalidValues as $field => $values) {
            foreach ($values as $index => $value) {
                $reference = $valid;
                $reference[$field] = $value;
                yield $field . ' invalid ' . $index => [$reference];
            }
        }
    }

    /** @dataProvider invalidRootProvider */
    public function testDetailRootMustBeAnObject(string $body): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read($body);
    }

    public static function invalidRootProvider(): iterable
    {
        foreach (['[]', '{}', 'null', '1', 'false', '"text"'] as $body) {
            yield $body => [$body];
        }
        yield 'list of detail' => [self::json([self::detail()])];
    }

    public function testUnmodeledFieldsDoNotBecomeRequiredOrChangeTypedValues(): void
    {
        $extended = self::detail();
        $extended['contacts'] = ['future' => [null, false, ['anything' => 1.0]]];
        $extended['unknown'] = new \stdClass();
        $extended['settings'] = ['currency' => null];
        $extended['name'] = '';
        $extended['trading_name'] = '';

        $result = $this->read(self::json($extended));

        $this->assertSame('', $result->name()->toString());
        $this->assertSame('', $result->tradingName()->toString());
        $this->assertSame(self::CUSTOMER_ID, $result->id()->toString());
        $this->assertSame(self::AGENCY_ID, $result->agencyId()->toString());
        $this->assertSame('SEK', $result->currency()->toString());
        $this->assertSame(LengthUnit::KM, $result->lengthUnit());
        $this->assertSame(2, $result->externalReferences()->count());
    }

    /** @dataProvider referenceSerializationProvider */
    public function testReferenceSerializesToItsExactArrayAndJson(ExternalReference $reference, array $expectedArray, string $expectedJson): void
    {
        $this->assertSame($expectedArray, $reference->toArray());
        $this->assertSame($expectedJson, $reference->toString());
        $this->assertSame($expectedJson, (string) $reference);
        $this->assertSame(json_encode($reference->toArray(), JSON_THROW_ON_ERROR), $reference->toString());
        $this->assertSame(json_encode($reference->toArray(), JSON_THROW_ON_ERROR), (string) $reference);
        $this->assertArrayNotHasKey('customer_id', $reference->toArray());
        $this->assertStringNotContainsString('customer_id', $reference->toString());
    }

    public static function referenceSerializationProvider(): iterable
    {
        yield 'full metadata keeps leading zero' => [
            new ExternalReference(3, '00020', 4, 'Example'),
            ['id' => 3, 'external_id' => '00020', 'external_app_id' => 4, 'external_app_name' => 'Example'],
            '{"id":3,"external_id":"00020","external_app_id":4,"external_app_name":"Example"}',
        ];
        yield 'null metadata' => [
            new ExternalReference(99, 'other', null, null),
            ['id' => 99, 'external_id' => 'other', 'external_app_id' => null, 'external_app_name' => null],
            '{"id":99,"external_id":"other","external_app_id":null,"external_app_name":null}',
        ];
    }

    public function testReferenceEqualityComparesEveryField(): void
    {
        $reference = new ExternalReference(3, '00020', 4, 'Example');

        $this->assertTrue($reference->equals(new ExternalReference(3, '00020', 4, 'Example')));
        $this->assertFalse($reference->equals(new ExternalReference(99, 'other', null, null)));
        $this->assertFalse($reference->equals(new ExternalReference(3, '0020', 4, 'Example')));
        $this->assertFalse($reference->equals(new ExternalReference(4, '00020', 4, 'Example')));
        $this->assertFalse($reference->equals(new ExternalReference(3, '00020', null, 'Example')));
        $this->assertFalse($reference->equals(new ExternalReference(3, '00020', 4, null)));
    }

    public function testReferenceCollectionSerializesRowsInOrderAndComparesByValue(): void
    {
        $first = new ExternalReference(3, '00020', 4, 'Example');
        $second = new ExternalReference(99, 'other', null, null);
        $collection = new ExternalReferences([$first, $second]);
        $expectedRows = [
            ['id' => 3, 'external_id' => '00020', 'external_app_id' => 4, 'external_app_name' => 'Example'],
            ['id' => 99, 'external_id' => 'other', 'external_app_id' => null, 'external_app_name' => null],
        ];

        $this->assertSame($expectedRows, $collection->toArray());
        $this->assertSame(json_encode($expectedRows, JSON_THROW_ON_ERROR), $collection->toString());
        $this->assertSame(json_encode($expectedRows, JSON_THROW_ON_ERROR), (string) $collection);
        $this->assertStringNotContainsString('customer_id', (string) $collection);
        $this->assertTrue($collection->contains(new ExternalReference(3, '00020', 4, 'Example')));
        $this->assertTrue($collection->contains(new ExternalReference(99, 'other', null, null)));
        $this->assertFalse($collection->contains(new ExternalReference(5, 'unrelated', null, null)));
        $this->assertFalse($collection->contains(new ExternalReference(3, '0020', 4, 'Example')));
        $this->assertTrue($collection->equals(new ExternalReferences([
            new ExternalReference(3, '00020', 4, 'Example'),
            new ExternalReference(99, 'other', null, null),
        ])));
        $this->assertFalse($collection->equals(new ExternalReferences([$first])));
        $this->assertFalse($collection->equals(new ExternalReferences([$second, $first])));
        $this->assertFalse($collection->equals(new ExternalReferences([$first, new ExternalReference(99, 'changed', null, null)])));
    }

    public function testDetailReferencesSerializeFromTheMockedResponseWithoutCustomerId(): void
    {
        $result = $this->read(self::json(self::detail()));

        $expectedRows = [
            ['id' => 3, 'external_id' => '00020', 'external_app_id' => 4, 'external_app_name' => 'Example Integration'],
            ['id' => 0, 'external_id' => 'office-2', 'external_app_id' => null, 'external_app_name' => null],
        ];
        $references = $result->externalReferences();
        $this->assertSame($expectedRows, $references->toArray());
        $this->assertSame(json_encode($expectedRows, JSON_THROW_ON_ERROR), (string) $references);
        $this->assertStringNotContainsString('customer_id', $references->toString());
        $this->assertSame($expectedRows[0], $references->items()[0]->toArray());
        $this->assertTrue($references->contains(new ExternalReference(3, '00020', 4, 'Example Integration')));
        $this->assertFalse($references->contains(new ExternalReference(3, '00020', 4, 'Example')));
        $this->assertTrue($references->equals($this->read(self::json(self::detail()))->externalReferences()));
    }

    private function read(string $body): CustomerDetail
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(new MockHandler([new Response(200, [], $body)]));

        return $client->customerClient()->get(CustomerId::fromString(self::CUSTOMER_ID));
    }

    private static function detail(): array
    {
        return [
            'uuid' => self::CUSTOMER_ID,
            'name' => 'Example Customer',
            'trading_name' => 'Example Trading',
            'agency_uuid' => self::AGENCY_ID,
            'agency_identifier' => '2491',
            'external_references' => [self::reference(), [
                'id' => 0, 'customer_id' => 20, 'external_id' => 'office-2', 'external_app_id' => null, 'external_app_name' => null,
            ]],
            'length_unit' => 'km',
            'currency' => 'SEK',
            'active' => true,
        ];
    }

    private static function reference(): array
    {
        return ['id' => 3, 'customer_id' => 20, 'external_id' => '00020', 'external_app_id' => 4, 'external_app_name' => 'Example Integration'];
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
