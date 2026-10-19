<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;
use CCT\SDK\CampaignFlow\Response\CampaignFlowDefinition;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Exception\SerializationErrorException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CampaignFlowDefinitionTest extends TestCase
{
    private const FLOW_ID = '33333333-3333-4333-8333-333333333333';
    private const CUSTOMER_ID = '11111111-1111-4111-8111-111111111111';

    public function testExactLatestDefinitionRequestAndTypedSummary(): void
    {
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], self::json(self::definition()))]),
            $history
        );

        $result = $client->campaignFlowClient()->get(CampaignFlowId::fromString(self::FLOW_ID));

        $this->assertInstanceOf(CampaignFlowDefinition::class, $result);
        $this->assertInstanceOf(CampaignFlowId::class, $result->id());
        $this->assertSame(self::FLOW_ID, $result->id()->toString());
        $this->assertSame('Example Flow Display Name', $result->name());
        $this->assertSame('published', $result->state());
        $this->assertSame(Category::SOLD, $result->category());
        $this->assertSame('sold', $result->rawCategory());
        $this->assertSame(7, $result->version());
        $this->assertSame('SEK', $result->currency());
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/campaign-flow/' . self::FLOW_ID, $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
    }

    public function testCompleteRawDefinitionStrictlyEqualsIndependentAssociativeDecode(): void
    {
        $body = self::json(self::definition());
        $expected = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        $result = $this->read($body);

        $this->assertSame($expected, $result->raw());
        $this->assertSame($expected, $result->toArray());
        $this->assertSame($result->raw(), $result->toArray());
        $this->assertSame(1.0, $result->raw()['settings']['precision']);
        $this->assertSame(['second', 'first'], array_keys($result->raw()['future']['ordered_object']));
        $this->assertSame([], $result->raw()['future']['empty_object']);
        $this->assertSame([], $result->raw()['future']['empty_list']);
        $this->assertNull($result->raw()['parent_uuid']);
    }

    public function testReturnedArraysCannotMutateStoredOrOtherInstanceState(): void
    {
        $body = self::json(self::definition());
        $expected = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $first = $this->read($body);
        $other = self::definition();
        $other['name'] = 'Separate Flow';
        $other['version'] = 9;
        $other['future']['ordered_object']['second'] = 'other';
        $otherBody = self::json($other);
        $second = $this->read($otherBody);
        $secondExpected = json_decode($otherBody, true, 512, JSON_THROW_ON_ERROR);

        $raw = $first->raw();
        $raw['name'] = 'Changed locally';
        $raw['settings']['currency'] = 'local';
        $raw['sections'][0]['contents'][0]['settings']['deep']['values'][1]['enabled'] = false;
        unset($raw['future']);
        $raw['new_key'] = true;
        $array = $first->toArray();
        $array['sections'][1]['contents'] = [];
        unset($array['uuid']);
        $array['future']['ordered_object']['third'] = 'added';

        $this->assertSame($expected, $first->raw());
        $this->assertSame($expected, $first->toArray());
        $this->assertSame('Example Flow Display Name', $first->name());
        $this->assertSame(self::FLOW_ID, $first->id()->toString());
        $this->assertSame(7, $first->version());
        $this->assertSame('SEK', $first->currency());
        $this->assertSame($secondExpected, $second->raw());
        $this->assertSame($secondExpected, $second->toArray());
        $this->assertSame('Separate Flow', $second->name());
        $this->assertSame(9, $second->version());
    }

    /** @dataProvider validSummaryProvider */
    public function testDraftPublishedEmptyNameAndNativeIntegerBoundaries(string $state, string $name, int $version): void
    {
        $definition = self::definition();
        $definition['state'] = $state;
        $definition['name'] = $name;
        $definition['version'] = $version;

        $result = $this->read(self::json($definition));

        $this->assertSame($state, $result->state());
        $this->assertSame($name, $result->name());
        $this->assertSame($version, $result->version());
    }

    public static function validSummaryProvider(): iterable
    {
        yield 'draft zero version empty name' => ['draft', '', 0];
        yield 'published negative version' => ['published', ' Example ', -1];
        yield 'published ordinary version' => ['published', 'Example Name', 7];
    }

    /** @dataProvider currencyProvider */
    public function testRequiredNullableCurrencyIsAnUnrestrictedStringOrNull(?string $currency): void
    {
        $definition = self::definition();
        $definition['settings']['currency'] = $currency;

        $result = $this->read(self::json($definition));

        $this->assertSame($currency, $result->currency());
        $this->assertSame($currency, $result->raw()['settings']['currency']);
        $this->assertArrayHasKey('currency', $result->raw()['settings']);
    }

    public static function currencyProvider(): iterable
    {
        foreach ([null, 'SEK', 'TYR', '', 'sek', 'arbitrary-long-currency', " ÅBC\n"] as $index => $currency) {
            yield 'currency ' . $index => [$currency];
        }
    }

    /** @dataProvider categoryProvider */
    public function testEveryKnownAndFutureCategoryRetainsExactRawText(string $text, Category $category): void
    {
        $definition = self::definition();
        $definition['category'] = $text;

        $result = $this->read(self::json($definition));

        $this->assertSame($category, $result->category());
        $this->assertSame($text, $result->rawCategory());
        $this->assertSame($text, $result->raw()['category']);
        $this->assertSame($text, $result->toArray()['category']);
    }

    public static function categoryProvider(): iterable
    {
        yield 'default' => ['default', Category::DEFAULT];
        yield 'reactivate' => ['reactivate', Category::REACTIVATE];
        yield 'sold' => ['sold', Category::SOLD];
        yield 'branding' => ['branding', Category::BRANDING];
        yield 'lead' => ['lead', Category::LEAD];
        yield 'project' => ['project', Category::PROJECT];
        yield 'project reactivate' => ['project-reactivate', Category::PROJECT_REACTIVATE];
        yield 'recruitment' => ['recruitment', Category::RECRUITMENT];
        yield 'recruitment reactivate' => ['recruitment-reactivate', Category::RECRUITMENT_REACTIVATE];
        yield 'lead reactivate' => ['lead-reactivate', Category::LEAD_REACTIVATE];
        yield 'converted sold' => ['converted-sold', Category::CONVERTED_SOLD];
        yield 'converted branding' => ['converted-branding', Category::CONVERTED_BRANDING];
        yield 'advertise abroad' => ['advertise-abroad', Category::ADVERTISE_ABROAD];
        yield 'ads approval' => ['ads_approval', Category::ADS_APPROVAL];
        yield 'campaign management' => ['campaign_management', Category::CAMPAIGN_MANAGEMENT];
        yield 'client edit flow' => ['client_edit_flow', Category::CLIENT_EDIT_FLOW];
        yield 'literal unknown' => ['unknown', Category::UNKNOWN];
        yield 'future string' => ['future-category', Category::UNKNOWN];
        yield 'empty string' => ['', Category::UNKNOWN];
        yield 'untrimmed future string' => [' SOLD ', Category::UNKNOWN];
    }

    /** @dataProvider rawContentProvider */
    public function testRawContentDoesNotRequireWidgetsOrValidateTheirBusinessRules(array $definition): void
    {
        $body = self::json($definition);
        $expected = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        $result = $this->read($body);

        $this->assertSame($expected, $result->raw());
        $this->assertSame($expected, $result->toArray());
    }

    public static function rawContentProvider(): iterable
    {
        $definition = self::definition();
        unset($definition['sections']);
        yield 'sections absent' => [$definition];
        $definition['sections'] = [];
        yield 'sections empty' => [$definition];
        $definition['sections'] = ['arbitrary' => ['contents' => [false, null, ['settings' => ['radius' => -8, 'unit' => 'future-unit']]]]];
        yield 'unmodeled shapes and values' => [$definition];
    }

    public function testRepeatedLatestReadsDoNotSubstitutePublishedProductDataOrCache(): void
    {
        $product = [
            'id' => self::FLOW_ID, 'name' => 'example-product-key', 'label' => 'Example Product Label',
            'category' => 'sold', 'pricing' => [],
            'settings' => ['currency' => 'SEK', 'vat' => 25, 'exclude_vat' => ['enabled' => true]],
            'period_settings' => ['min_offset_in_days' => 1, 'max_length_in_days' => 8, 'default_length_in_days' => 4],
        ];
        $draft = self::definition();
        $draft['state'] = 'draft';
        $latest = self::definition();
        $latest['version'] = 8;
        $latest['name'] = 'Latest Display Name';
        $latest['future']['newest'] = true;
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(new MockHandler([
            new Response(200, [], self::json([$product])),
            new Response(200, [], self::json($draft)),
            new Response(200, [], self::json($latest)),
        ]), $history);

        $products = $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID));
        $first = $client->campaignFlowClient()->get($products->items()[0]->id);
        $second = $client->campaignFlowClient()->get($products->items()[0]->id);

        $this->assertSame('example-product-key', $products->items()[0]->name);
        $this->assertSame('draft', $first->state());
        $this->assertSame('Example Flow Display Name', $first->name());
        $this->assertSame(7, $first->version());
        $this->assertSame(json_decode(self::json($draft), true, 512, JSON_THROW_ON_ERROR), $first->raw());
        $this->assertSame('published', $second->state());
        $this->assertSame('Latest Display Name', $second->name());
        $this->assertSame(8, $second->version());
        $this->assertSame(json_decode(self::json($latest), true, 512, JSON_THROW_ON_ERROR), $second->raw());
        $this->assertCount(3, $history);
        $this->assertSame('/customers/' . self::CUSTOMER_ID . '/campaign-flows/products', $history[0]['request']->getUri()->getPath());
        foreach ([$history[1], $history[2]] as $transaction) {
            $this->assertSame('GET', $transaction['request']->getMethod());
            $this->assertSame('/campaign-flow/' . self::FLOW_ID, $transaction['request']->getUri()->getPath());
            $this->assertSame('', $transaction['request']->getUri()->getQuery());
            $this->assertSame('', (string) $transaction['request']->getBody());
        }
    }

    /** @dataProvider invalidDefinitionProvider */
    public function testRequiredSummaryAndObjectIdentityRemainStrict(array $definition): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read(self::json($definition));
    }

    public static function invalidDefinitionProvider(): iterable
    {
        $valid = self::definition();
        foreach (['uuid', 'name', 'state', 'category', 'version', 'settings'] as $field) {
            $definition = $valid;
            unset($definition[$field]);
            yield 'missing ' . $field => [$definition];
        }
        $invalidValues = [
            'uuid' => [null, '', 'not-a-uuid', 12, false, [], new \stdClass()],
            'name' => [null, 12, false, [], new \stdClass()],
            'state' => [null, '', 'archived', 'Published', 'DRAFT', 1, false, [], new \stdClass()],
            'category' => [null, 12, false, [], new \stdClass()],
            'version' => [null, '7', 7.0, false, [], new \stdClass()],
            'settings' => [null, 12, false, '', [], [null], new \stdClass(), (object) ['0' => ['currency' => null]]],
        ];
        foreach ($invalidValues as $field => $values) {
            foreach ($values as $index => $value) {
                $definition = $valid;
                $definition[$field] = $value;
                yield $field . ' invalid ' . $index => [$definition];
            }
        }
        $definition = $valid;
        unset($definition['settings']['currency']);
        yield 'currency absent' => [$definition];
        foreach ([12, false, [], new \stdClass()] as $index => $value) {
            $definition = $valid;
            $definition['settings']['currency'] = $value;
            yield 'currency invalid ' . $index => [$definition];
        }
    }

    /** @dataProvider invalidRootProvider */
    public function testDefinitionRootCannotBeAListScalarOrEmptyObject(string $body): void
    {
        $this->expectException(SerializationErrorException::class);

        $this->read($body);
    }

    public static function invalidRootProvider(): iterable
    {
        foreach (['[]', '{}', 'null', '1', 'false', '"text"'] as $body) {
            yield $body => [$body];
        }
        yield 'list of definitions' => [self::json([self::definition()])];
    }

    private function read(string $body): CampaignFlowDefinition
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(new MockHandler([new Response(200, [], $body)]));

        return $client->campaignFlowClient()->get(CampaignFlowId::fromString(self::FLOW_ID));
    }

    private static function definition(): array
    {
        return [
            'uuid' => self::FLOW_ID,
            'name' => 'Example Flow Display Name',
            'state' => 'published',
            'category' => 'sold',
            'version' => 7,
            'settings' => ['currency' => 'SEK', 'precision' => 1.0, 'locale' => 'sv', 'future' => null],
            'description' => 'Example Å 東京',
            'contexts' => [['name' => 'Example Context', 'external_id' => '00020']],
            'parent_uuid' => null,
            'timestamp' => '2030-01-02T03:04:05Z',
            'sections' => [
                ['unknown_section' => true, 'contents' => [[
                    'widget_name' => 'future_nested_widget',
                    'settings' => ['min_radius' => 3, 'max_radius' => 127, 'default_radius' => 11, 'unit' => 'mi',
                        'deep' => ['values' => [null, ['enabled' => true, 'channels' => ['beta', 'alpha'], 'float' => 2.5]]]],
                    'products' => [['options' => ['second', 'first'], 'unknown' => new \stdClass()]],
                ]]],
                ['contents' => [
                    ['widget_name' => 'product_selection', 'settings' => ['products' => [['id' => 'synthetic-product', 'channels' => []]]]],
                    ['widget_name' => 'campaign_period', 'settings' => ['days' => 13, 'unknown' => ['nested' => [false, 0]]]],
                ]],
            ],
            'future' => ['ordered_object' => ['second' => 2, 'first' => 1], 'empty_object' => new \stdClass(), 'empty_list' => [], 'false' => false],
        ];
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
