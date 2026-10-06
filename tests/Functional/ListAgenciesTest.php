<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\Customer\Response\Agencies\AgencySummary;
use CCT\SDK\Customer\Response\AgenciesResult;
use CCT\SDK\Exception\ApiRequestException;
use CCT\SDK\Exception\InvalidStatusCodeException;
use CCT\SDK\Exception\SerializationErrorException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ListAgenciesTest extends TestCase
{
    public function testListAgenciesReturnsTypedItemsInOrder(): void
    {
        $history = [];
        $client = $this->clientFor(new Response(200, [], $this->fixture()), $history);

        $result = $client->customerClient()->agencies();

        $this->assertInstanceOf(AgenciesResult::class, $result);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/api-v2/customers/agencies', $request->getUri()->getPath());
        $this->assertSame('localhost', $request->getUri()->getHost());

        $items = $result->items();
        $this->assertSame(4, $result->count());
        $this->assertContainsOnlyInstancesOf(AgencySummary::class, $items);

        $this->assertSame('5d2a7c90-1e4f-4b3a-b6d8-9f0e2c1a7b35', $items[0]->id?->toString());
        $this->assertSame('SFast Agency', $items[0]->name->toString());
        $this->assertSame('Svensk Fast', $items[0]->tradingName?->toString());

        $this->assertSame(
            ['SFast Agency', 'Agency Without Uuid', 'Hjem.no Notar Agency', ''],
            array_map(static fn (AgencySummary $item): string => $item->name->toString(), $items),
        );
    }

    public function testNullIdIsKeptAndDoesNotFailTheCall(): void
    {
        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();

        $item = $result->items()[1];
        $this->assertNull($item->id);
        $this->assertNull($item->tradingName);
    }

    public function testAgencyWithNullIdKeepsItsNameAndTradingName(): void
    {
        $fixture = json_decode($this->fixture(), true);
        $expected = $fixture[1];
        $this->assertNull($expected['id']);
        $this->assertSame('Agency Without Uuid', $expected['name']);

        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();

        $this->assertSame(4, $result->count());
        $item = $result->items()[1];
        $this->assertInstanceOf(AgencySummary::class, $item);
        $this->assertNull($item->id);
        $this->assertSame($expected['name'], $item->name->toString());
        $this->assertNull($expected['trading_name']);
        $this->assertNull($item->tradingName);
    }

    public function testIdIsTheCanonicalLowercaseUuid(): void
    {
        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();

        $this->assertSame('3bb4edd6-0a1b-4c2d-8e3f-4a5b6c7d8e9f', $result->items()[2]->id?->toString());
    }

    public function testEmptyTradingNameIsKeptAsEmptyName(): void
    {
        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();

        $tradingName = $result->items()[2]->tradingName;
        $this->assertNotNull($tradingName);
        $this->assertSame('', $tradingName->toString());
    }

    public function testEmptyNameIsKept(): void
    {
        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();

        $this->assertSame('', $result->items()[3]->name->toString());
    }

    public function testEmptyArrayReturnsEmptyCollection(): void
    {
        $result = $this->clientFor(new Response(200, [], '[]'))->customerClient()->agencies();

        $this->assertSame(0, $result->count());
        $this->assertSame([], $result->items());
    }

    public function testEmptyObjectReadsAsEmptyCollection(): void
    {
        $result = $this->clientFor(new Response(200, [], '{}'))->customerClient()->agencies();

        $this->assertSame(0, $result->count());
    }

    public function testNullBodyFailsAndIsNeverAnEmptyCollection(): void
    {
        $client = $this->clientFor(new Response(200, [], 'null'));

        // L-1: "a 200 body of `null` fails". The SDK has no dedicated exception for it:
        // AbstractServiceClient::sendJsonRequest() is typed `: array`, so PHP raises a TypeError.
        // Whatever the type, it must never be turned into an empty collection.
        try {
            $client->customerClient()->agencies();
            $this->fail('A 200 null body must throw');
        } catch (\TypeError $exception) {
            $this->assertStringContainsString('sendJsonRequest', $exception->getMessage());
            $this->assertStringContainsString('must be of type array, null returned', $exception->getMessage());
        }
    }

    public function testNonJsonBodyThrowsJsonException(): void
    {
        $client = $this->clientFor(new Response(200, [], 'not json'));

        $this->expectException(\JsonException::class);

        $client->customerClient()->agencies();
    }

    public function testTransportFailureThrowsApiRequestException(): void
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(
            new MockHandler([new ConnectException('down', new Request('GET', '/api-v2/customers/agencies'))])
        );

        $this->expectException(ApiRequestException::class);

        $client->customerClient()->agencies();
    }

    /**
     * @dataProvider invalidItemProvider
     */
    public function testInvalidItemFailsLikeList(string $agenciesBody, string $listBody): void
    {
        $listException = null;
        try {
            $this->clientFor(new Response(200, [], $listBody))->customerClient()->list();
        } catch (\Throwable $exception) {
            $listException = $exception;
        }
        $this->assertInstanceOf(SerializationErrorException::class, $listException);

        $this->expectException(SerializationErrorException::class);

        $this->clientFor(new Response(200, [], $agenciesBody))->customerClient()->agencies();
    }

    public static function invalidItemProvider(): iterable
    {
        yield 'non-uuid id' => [
            '[{"id":"nope","name":"A","trading_name":null}]',
            '[{"id":"nope","name":"A","trading_name":null,"customers":[]}]',
        ];
        yield 'null name' => [
            '[{"id":"5d2a7c90-1e4f-4b3a-b6d8-9f0e2c1a7b35","name":null,"trading_name":null}]',
            '[{"id":"5d2a7c90-1e4f-4b3a-b6d8-9f0e2c1a7b35","name":null,"trading_name":null,"customers":[]}]',
        ];
    }

    public function testItemAndCollectionSerialisationDoesNotRecurse(): void
    {
        $result = $this->clientFor(new Response(200, [], $this->fixture()))->customerClient()->agencies();
        $items = $result->items();

        $this->assertSame(
            ['id' => '5d2a7c90-1e4f-4b3a-b6d8-9f0e2c1a7b35', 'name' => 'SFast Agency', 'trading_name' => 'Svensk Fast'],
            $items[0]->toArray()
        );
        $this->assertSame(['id' => null, 'name' => 'Agency Without Uuid', 'trading_name' => null], $items[1]->toArray());
        $this->assertSame(
            '{"id":null,"name":"Agency Without Uuid","trading_name":null}',
            $items[1]->toString()
        );
        $this->assertSame($items[1]->toString(), (string) $items[1]);

        $this->assertTrue($items[0]->equals(clone $items[0]));
        $this->assertFalse($items[0]->equals($items[1]));

        $array = $result->toArray();
        $this->assertCount(4, $array);
        $this->assertSame($items[0]->toArray(), $array[0]);
        $this->assertSame('3bb4edd6-0a1b-4c2d-8e3f-4a5b6c7d8e9f', $array[2]['id']);
        $this->assertSame($array, json_decode($result->toString(), true));
        $this->assertSame($result->toString(), (string) $result);
        $this->assertTrue($result->contains($items[2]));
        $this->assertTrue($result->equals(AgenciesResult::fromArray($result->toArray())));
    }

    /**
     * @dataProvider failingStatusProvider
     */
    public function testNon200FailsLikeList(int $status): void
    {
        $agenciesClient = $this->clientFor(new Response($status, [], '{"error":"nope"}'))->customerClient();
        $listClient = $this->clientFor(new Response($status, [], '{"error":"nope"}'))->customerClient();

        $listException = null;
        try {
            $listClient->list();
        } catch (\Throwable $exception) {
            $listException = $exception;
        }
        $this->assertInstanceOf(InvalidStatusCodeException::class, $listException);

        $this->expectException(InvalidStatusCodeException::class);
        $this->expectExceptionMessage($listException->getMessage());

        $agenciesClient->agencies();
    }

    public static function failingStatusProvider(): iterable
    {
        yield '403 missing permission' => [403];
        yield '400 listing threw' => [400];
        yield '500 server error' => [500];
    }

    public function testListIsUnchanged(): void
    {
        $history = [];
        $client = $this->clientFor(
            new Response(200, [], file_get_contents(__DIR__ . '/Fixtures/list_customers_response.json')),
            $history,
        );

        $client->customerClient()->list();

        $this->assertSame('/api-v2/customers', $history[0]['request']->getUri()->getPath());
    }

    private function fixture(): string
    {
        return (string) file_get_contents(__DIR__ . '/Fixtures/list_agencies_response.json');
    }

    private function clientFor(Response $response, array &$history = []): \CCT\SDK\Client\Client
    {
        return (new CCTClientMockFactory())->createClientWithMockAndHistory(new MockHandler([$response]), $history);
    }
}
