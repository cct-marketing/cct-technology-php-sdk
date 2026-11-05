<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\CampaignFlow\Response\CampaignFlowDefinition;
use CCT\SDK\Client\AbstractServiceClient;
use CCT\SDK\Client\Client;
use CCT\SDK\Client\Options\Options;
use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Response\AgencyCustomersResult;
use CCT\SDK\Customer\Response\CustomerDetail;
use CCT\SDK\Exception\ApiExceptionInterface;
use CCT\SDK\Exception\ApiRequestException;
use CCT\SDK\Exception\InvalidStatusCodeException;
use CCT\SDK\Exception\NotFoundException;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use CCT\SDK\Infrastructure\ValueObject\AbstractUrlOption;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Ramsey\Uuid\Exception\InvalidUuidStringException;

final class NewReadResponsePolicyTest extends TestCase
{
    private const CUSTOMER_ID = '11111111-1111-4111-8111-111111111111';
    private const AGENCY_ID = '22222222-2222-4222-8222-222222222222';
    private const FLOW_ID = '33333333-3333-4333-8333-333333333333';

    /** @dataProvider newMethodProvider */
    public function testValidSuccessfulResponseStillReturnsItsTypedResult(string $method): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], self::validBody($method))], $history);

        $result = $this->invoke($client, $method);

        $this->assertCount(1, $history);
        if ($method === 'agency') {
            $this->assertInstanceOf(AgencyCustomersResult::class, $result);
            $this->assertSame([], iterator_to_array($result));
        } elseif ($method === 'customer') {
            $this->assertInstanceOf(CustomerDetail::class, $result);
            $this->assertSame(self::CUSTOMER_ID, $result->id()->toString());
            $this->assertSame('SEK', $result->currency()->toString());
        } else {
            $this->assertInstanceOf(CampaignFlowDefinition::class, $result);
            $this->assertSame(self::FLOW_ID, $result->id()->toString());
            $this->assertSame('draft', $result->state());
            $this->assertNull($result->currency());
        }
    }

    /** @dataProvider notFoundBodyProvider */
    public function testActualNotFoundStatusWinsOverAnyBody(string $method, string $body): void
    {
        $history = [];
        $client = $this->client([new Response(404, [], $body)], $history);

        try {
            $this->invoke($client, $method);
        } catch (NotFoundException $exception) {
            $this->assertInstanceOf(ApiRequestException::class, $exception);
            $this->assertInstanceOf(ApiExceptionInterface::class, $exception);
            $this->assertNull($exception->getPrevious());
            $this->assertCount(1, $history);

            return;
        }
        $this->fail('An actual 404 must never become a typed or empty success.');
    }

    public static function notFoundBodyProvider(): iterable
    {
        foreach (self::newMethods() as $method) {
            foreach (['{"message":"synthetic"}', '[]', '', '<html>synthetic</html>', '{bad', '7', '{"status":200,"message":"not 404"}'] as $index => $body) {
                yield $method . ' body ' . $index => [$method, $body];
            }
            yield $method . ' valid-looking success' => [$method, self::validBody($method)];
        }
    }

    /** @dataProvider newMethodProvider */
    public function testNotFoundIsClassifiedBeforeAccessingAnUnreadableBody(string $method): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects($this->never())->method('getContents');
        $stream->expects($this->never())->method('read');
        $stream->expects($this->never())->method('__toString');
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(404);
        $response->expects($this->never())->method('getBody')->willReturn($stream);
        $transport = $this->createMock(GuzzleClient::class);
        $transport->expects($this->once())->method('send')->willReturn($response);
        $client = new Client(self::options(), $transport);
        $this->expectException(NotFoundException::class);

        $this->invoke($client, $method);
    }

    /** @dataProvider nonSuccessProvider */
    public function testOtherFinalStatusesRemainStatusErrorsWithoutRetry(string $method, int $status, string $body): void
    {
        $history = [];
        $client = $this->client([new Response($status, [], $body)], $history);

        try {
            $this->invoke($client, $method);
        } catch (InvalidStatusCodeException $exception) {
            $this->assertSame(InvalidStatusCodeException::class, get_class($exception));
            $this->assertCount(1, $history);
            $this->assertSame($status, $history[0]['response']->getStatusCode());

            return;
        }
        $this->fail('Only HTTP 200 is a successful read.');
    }

    public static function nonSuccessProvider(): iterable
    {
        foreach (self::newMethods() as $method) {
            foreach ([204, 300, 301, 302, 307, 308, 400, 401, 403, 405, 409, 422, 429, 500, 503] as $status) {
                foreach (['', '<html>synthetic</html>', '{bad', '{"status":404}', self::validBody($method)] as $index => $body) {
                    yield $method . ' status ' . $status . ' body ' . $index => [$method, $status, $body];
                }
            }
        }
    }

    /** @dataProvider newMethodProvider */
    public function testTransportFailureRetainsCauseAndIsNotResponseNormalization(string $method): void
    {
        $cause = new ConnectException('Synthetic connection failure', new Request('GET', '/synthetic'));
        $history = [];
        $client = $this->client([$cause], $history);

        try {
            $this->invoke($client, $method);
        } catch (ApiRequestException $exception) {
            $this->assertSame(ApiRequestException::class, get_class($exception));
            $this->assertSame($cause, $exception->getPrevious());
            $this->assertCount(1, $history);
            $this->assertSame($cause, $history[0]['error']);
            $this->assertNull($history[0]['response']);

            return;
        }
        $this->fail('A transport failure must not become successful data.');
    }

    /** @dataProvider malformedJsonProvider */
    public function testMalformedSuccessfulJsonRetainsOneDecodingCause(string $method, string $body): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], $body)], $history);

        try {
            $this->invoke($client, $method);
        } catch (SerializationErrorException $exception) {
            $this->assertInstanceOf(\JsonException::class, $exception->getPrevious());
            $this->assertNotInstanceOf(SerializationErrorException::class, $exception->getPrevious());
            $this->assertNull($exception->getPrevious()->getPrevious());
            $this->assertCount(1, $history);

            return;
        }
        $this->fail('Malformed successful JSON must fail with its decoding cause.');
    }

    public static function malformedJsonProvider(): iterable
    {
        foreach (self::newMethods() as $method) {
            foreach (['', '   ', '{"truncated":', 'not-json', "{\"invalid\":\"\xB1\"}"] as $index => $body) {
                yield $method . ' invalid JSON ' . $index => [$method, $body];
            }
        }
    }

    /** @dataProvider newMethodProvider */
    public function testValidJsonWithWrongRequiredShapeRetainsItsValidationCause(string $method): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], 'null')], $history);

        try {
            $this->invoke($client, $method);
        } catch (SerializationErrorException $exception) {
            $this->assertInstanceOf(\UnexpectedValueException::class, $exception->getPrevious());
            $this->assertNotInstanceOf(SerializationErrorException::class, $exception->getPrevious());
            $this->assertCount(1, $history);

            return;
        }
        $this->fail('Wrong required shapes must not become empty success.');
    }

    /** @dataProvider responseFailureProvider */
    public function testProtectedReaderNormalizesResponseValidationWithTheOriginalCause(string $failure): void
    {
        $reader = $this->reader();
        $cause = null;
        $factory = static function (mixed $data) use ($failure, &$cause): mixed {
            try {
                return match ($failure) {
                    'assertion' => Currency::fromString('TOOLONG'),
                    'uuid' => CustomerId::fromString('not-a-uuid'),
                    'shape' => throw new \UnexpectedValueException('Synthetic response shape failure'),
                };
            } catch (\Throwable $exception) {
                $cause = $exception;
                throw $exception;
            }
        };

        try {
            $reader->readUsing($factory);
        } catch (SerializationErrorException $exception) {
            $this->assertNotNull($cause);
            $this->assertSame($cause, $exception->getPrevious());
            $this->assertNotInstanceOf(SerializationErrorException::class, $cause);
            $expected = match ($failure) {
                'assertion' => AssertionFailedException::class,
                'uuid' => InvalidUuidStringException::class,
                'shape' => \UnexpectedValueException::class,
            };
            $this->assertInstanceOf($expected, $cause);

            return;
        }
        $this->fail('Response-derived validation must be normalized.');
    }

    public static function responseFailureProvider(): iterable
    {
        yield 'response assertion' => ['assertion'];
        yield 'response uuid validation' => ['uuid'];
        yield 'response shape validation' => ['shape'];
    }

    public function testAnExistingSerializationExceptionIsNotWrappedAgain(): void
    {
        $cause = new \UnexpectedValueException('Synthetic original cause');
        $original = SerializationErrorException::createFrom($cause);

        try {
            $this->reader()->readUsing(static function (mixed $data) use ($original): never {
                throw $original;
            });
        } catch (SerializationErrorException $exception) {
            $this->assertSame($original, $exception);
            $this->assertSame($cause, $exception->getPrevious());

            return;
        }
        $this->fail('An existing serialization failure must not disappear.');
    }

    /** @dataProvider programmingErrorProvider */
    public function testUnrelatedProgrammingErrorsEscapeUnchanged(\Throwable $original): void
    {
        try {
            $this->reader()->readUsing(static function (mixed $data) use ($original): never {
                throw $original;
            });
        } catch (\Throwable $exception) {
            $this->assertSame($original, $exception);
            $this->assertNotInstanceOf(SerializationErrorException::class, $exception);

            return;
        }
        $this->fail('Unrelated programming errors must not become successful responses.');
    }

    public static function programmingErrorProvider(): iterable
    {
        yield 'logic error' => [new \LogicException('Synthetic programming error')];
        yield 'type error' => [new \TypeError('Synthetic type error')];
        yield 'engine error' => [new \Error('Synthetic engine error')];
    }

    /** @dataProvider newMethodProvider */
    public function testInvalidCallerIdentifierFailsBeforeAnyRequest(string $method): void
    {
        $transport = $this->createMock(GuzzleClient::class);
        $transport->expects($this->never())->method('send');
        $client = new Client(self::options(), $transport);
        $this->expectException(InvalidUuidStringException::class);

        match ($method) {
            'agency' => $client->customerClient()->agencyCustomers(AgencyId::fromString('not-a-uuid')),
            'customer' => $client->customerClient()->get(CustomerId::fromString('not-a-uuid')),
            'flow' => $client->campaignFlowClient()->get(CampaignFlowId::fromString('not-a-uuid')),
        };
    }

    /** @dataProvider emptyHostProvider */
    public function testEmptyStringHostRetainsExistingOptionValidation(string $option): void
    {
        $this->expectException(AssertionFailedException::class);

        self::options([$option => '']);
    }

    public static function emptyHostProvider(): iterable
    {
        yield 'customer origin' => ['customer_host'];
        yield 'flow origin' => ['campaign_wizard_host'];
    }

    /** @dataProvider invalidOptionProvider */
    public function testInvalidCallerOptionsFailOutsideResponseNormalization(array $options, string $exceptionClass): void
    {
        $transport = $this->createMock(GuzzleClient::class);
        $transport->expects($this->never())->method('send');
        $this->expectException($exceptionClass);

        new Client(self::options($options), $transport);
    }

    public static function invalidOptionProvider(): iterable
    {
        yield 'invalid mode' => [['mode' => 'invalid-mode'], \ValueError::class];
        yield 'invalid customer origin' => [['customer_host' => 'not-a-url'], AssertionFailedException::class];
        yield 'invalid flow origin' => [['campaign_wizard_host' => 'not-a-url'], AssertionFailedException::class];
    }

    /** @dataProvider hostModeProvider */
    public function testOriginsAndModeDefaultsApplyToAllReadsWithoutDuplicatedPrefixes(array $options, string $flowOrigin, string $customerOrigin): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], self::validBody('agency')),
            new Response(200, [], self::validBody('customer')),
            new Response(200, [], self::validBody('flow')),
            new Response(200, [], '[]'),
        ], $history, $options);

        foreach (self::newMethods() as $index => $method) {
            $this->invoke($client, $method);
            $this->assertCount($index + 1, $history);
        }
        $products = $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID));

        $this->assertSame(0, $products->count());
        $this->assertCount(4, $history);
        $expectedPaths = [
            '/api-v2/customers/agencies/' . self::AGENCY_ID . '/customers',
            '/api-v2/customers/view',
            '/campaign-flow/' . self::FLOW_ID,
            '/customers/' . self::CUSTOMER_ID . '/campaign-flows/products',
        ];
        foreach ($history as $index => $transaction) {
            $request = $transaction['request'];
            $this->assertSame('GET', $request->getMethod());
            $this->assertSame($expectedPaths[$index], $request->getUri()->getPath());
            $this->assertSame($index < 2 ? $customerOrigin : $flowOrigin, $request->getUri()->getScheme() . '://' . $request->getUri()->getAuthority());
            $this->assertSame($index === 1 ? 'id=' . self::CUSTOMER_ID : '', $request->getUri()->getQuery());
            $this->assertSame('', (string) $request->getBody());
        }
    }

    public static function hostModeProvider(): iterable
    {
        foreach (['live', 'sandbox', null, 'omitted'] as $mode) {
            $base = $mode === 'omitted' ? [] : ['mode' => $mode];
            $defaultFlow = $mode === 'live' ? 'https://cw-api.cct.marketing' : 'https://cw-api-staging.cct.marketing';
            $defaultCustomer = $mode === 'live' ? 'https://tool.cct-marketing.com' : 'https://staging.cct-marketing.com';
            yield (string) $mode . ' omitted hosts' => [$base, $defaultFlow, $defaultCustomer];
            yield (string) $mode . ' null hosts' => [$base + ['campaign_wizard_host' => null, 'customer_host' => null], $defaultFlow, $defaultCustomer];
            yield (string) $mode . ' explicit origins' => [
                $base + ['campaign_wizard_host' => 'https://flows.example.test:9443', 'customer_host' => 'https://customers.example.test:8443'],
                'https://flows.example.test:9443', 'https://customers.example.test:8443',
            ];
        }
    }

    /** @dataProvider legacyStatusProvider */
    public function testLegacyMethodsKeepTheirExistingStatusExceptions(string $method, int $status): void
    {
        $history = [];
        $client = $this->client([new Response($status, [], '{"status":404}')], $history);

        try {
            $this->invokeLegacy($client, $method);
        } catch (InvalidStatusCodeException $exception) {
            $this->assertSame(InvalidStatusCodeException::class, get_class($exception));
            $this->assertCount(1, $history);

            return;
        }
        $this->fail('Legacy status handling must not opt into the new reader.');
    }

    public static function legacyStatusProvider(): iterable
    {
        foreach (['list', 'agencies', 'products'] as $method) {
            foreach ([404, 204, 400, 401, 403, 500] as $status) {
                yield $method . ' status ' . $status => [$method, $status];
            }
        }
    }

    /** @dataProvider legacyMethodProvider */
    public function testLegacyMalformedSuccessfulJsonStillEscapesAsJsonException(string $method): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], '{bad')], $history);
        $this->expectException(\JsonException::class);

        $this->invokeLegacy($client, $method);
    }

    public static function legacyMethodProvider(): iterable
    {
        yield 'customer list' => ['list'];
        yield 'agency list' => ['agencies'];
        yield 'product list' => ['products'];
    }

    /** @dataProvider legacyProductAssertionProvider */
    public function testLegacyNestedProductAssertionsStayWrappedInSerializationError(string $field, mixed $value, string $expectedMessage): void
    {
        $product = [
            'id' => self::FLOW_ID, 'name' => 'example-product', 'label' => 'Example Product',
            'category' => 'sold', 'pricing' => [],
            'settings' => ['currency' => 'SEK', 'vat' => 25, 'exclude_vat' => ['enabled' => true]],
            'period_settings' => ['min_offset_in_days' => 1, 'max_length_in_days' => 8, 'default_length_in_days' => 4],
        ];
        $product['settings'][$field] = $value;
        $history = [];
        $body = json_encode([$product], JSON_THROW_ON_ERROR);
        $client = $this->client([new Response(200, [], $body)], $history);

        try {
            $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID));
        } catch (SerializationErrorException $exception) {
            // The nested hydration failure is wrapped; only a direct-previous assertion is rethrown as-is.
            $this->assertSame(SerializationErrorException::class, get_class($exception));
            $cause = $exception;
            while ($cause->getPrevious() !== null) {
                $cause = $cause->getPrevious();
            }
            $this->assertInstanceOf(AssertionFailedException::class, $cause);
            $this->assertStringContainsString($expectedMessage, $cause->getMessage());

            return;
        }
        $this->fail('Legacy product parsing must reject the invalid value.');
    }

    public static function legacyProductAssertionProvider(): iterable
    {
        yield 'zero VAT' => ['vat', 0, 'is neither greater than or equal to "1"'];
        yield 'overlong shared currency' => ['currency', 'SEKK', 'is too long'];
    }

    /** @dataProvider newMethodProvider */
    public function testRepeatedReadsReturnCurrentRepliesRatherThanCachedSnapshots(string $method): void
    {
        if ($method === 'agency') {
            $firstData = [['id' => self::CUSTOMER_ID, 'name' => 'First Customer', 'trading_name' => null]];
            $secondData = [['id' => self::CUSTOMER_ID, 'name' => 'Latest Customer', 'trading_name' => null]];
        } else {
            $firstData = json_decode(self::validBody($method), true, 512, JSON_THROW_ON_ERROR);
            $secondData = $firstData;
            $secondData['name'] = 'Latest Name';
        }
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode($firstData, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($secondData, JSON_THROW_ON_ERROR)),
        ], $history);

        $first = $this->invoke($client, $method);
        $second = $this->invoke($client, $method);

        $this->assertCount(2, $history);
        $this->assertSame($history[0]['request']->getUri()->__toString(), $history[1]['request']->getUri()->__toString());
        $this->assertSame('GET', $history[0]['request']->getMethod());
        $this->assertSame('GET', $history[1]['request']->getMethod());
        if ($method === 'agency') {
            $this->assertSame('First Customer', $first->items()[0]->name->toString());
            $this->assertSame('Latest Customer', $second->items()[0]->name->toString());
        } elseif ($method === 'customer') {
            $this->assertSame('Example Customer', $first->name()->toString());
            $this->assertSame('Latest Name', $second->name()->toString());
        } else {
            $this->assertSame('Example Flow', $first->name());
            $this->assertSame('Latest Name', $second->name());
        }
    }

    public function testListingThenDeletedCustomerRaisesNotFoundRatherThanStaleDetail(): void
    {
        $history = [];
        $body = '[{"id":"' . self::CUSTOMER_ID . '","name":"Example Customer","trading_name":null}]';
        $client = $this->client([new Response(200, [], $body), new Response(404, [], '<html>deleted</html>')], $history);
        $customers = $client->customerClient()->agencyCustomers(AgencyId::fromString(self::AGENCY_ID));
        $this->assertSame(self::CUSTOMER_ID, $customers->items()[0]->id->toString());

        try {
            $client->customerClient()->get($customers->items()[0]->id);
        } catch (NotFoundException $exception) {
            $this->assertCount(2, $history);
            $this->assertSame('GET', $history[0]['request']->getMethod());
            $this->assertSame('GET', $history[1]['request']->getMethod());

            return;
        }
        $this->fail('Deletion between independent reads must not return stale or partial detail.');
    }

    public static function newMethodProvider(): iterable
    {
        foreach (self::newMethods() as $method) {
            yield $method => [$method];
        }
    }

    private static function newMethods(): array
    {
        return ['agency', 'customer', 'flow'];
    }

    private function invoke(Client $client, string $method): mixed
    {
        return match ($method) {
            'agency' => $client->customerClient()->agencyCustomers(AgencyId::fromString(self::AGENCY_ID)),
            'customer' => $client->customerClient()->get(CustomerId::fromString(self::CUSTOMER_ID)),
            'flow' => $client->campaignFlowClient()->get(CampaignFlowId::fromString(self::FLOW_ID)),
        };
    }

    private function invokeLegacy(Client $client, string $method): mixed
    {
        return match ($method) {
            'list' => $client->customerClient()->list(),
            'agencies' => $client->customerClient()->agencies(),
            'products' => $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID)),
        };
    }

    private function client(array $queue, array &$history, array $options = []): Client
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($history));

        // The mock stack does not authenticate; redirects are disabled to inspect final statuses only.
        return new Client(self::options($options), new GuzzleClient(['handler' => $stack, 'allow_redirects' => false]));
    }

    private function reader(): NewReadResponsePolicyClient
    {
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{}')]));

        return new NewReadResponsePolicyClient(self::options(), new GuzzleClient(['handler' => $stack]));
    }

    private static function options(array $overrides = []): Options
    {
        return Options::fromArray($overrides + ['client_id' => 'placeholder-client', 'client_secret' => 'placeholder-secret']);
    }

    private static function validBody(string $method): string
    {
        return match ($method) {
            'agency' => '[]',
            'customer' => '{"uuid":"' . self::CUSTOMER_ID . '","name":"Example Customer","trading_name":null,"agency_uuid":null,"agency_identifier":"","external_references":[],"length_unit":"km","currency":"SEK","active":true}',
            'flow' => '{"uuid":"' . self::FLOW_ID . '","name":"Example Flow","state":"draft","category":"sold","version":0,"settings":{"currency":null}}',
        };
    }
}

final class NewReadResponsePolicyClient extends AbstractServiceClient
{
    public function readUsing(callable $factory): mixed
    {
        return $this->readResponse(new Request('GET', '/synthetic-read'), $factory);
    }

    public function host(): AbstractUrlOption
    {
        return $this->options->customerHost;
    }
}
