<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;
use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\CampaignFlow\Data\ExcludeVat;
use CCT\SDK\CampaignFlow\Data\PeriodSettings;
use CCT\SDK\CampaignFlow\Data\Pricing;
use CCT\SDK\CampaignFlow\Data\Settings;
use CCT\SDK\CampaignFlow\Data\Vat;
use CCT\SDK\CampaignFlow\Response\CampaignFlowItem;
use CCT\SDK\CampaignFlow\Response\ListResponse;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use EventSauce\ObjectHydrator\DoNotSerialize;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CampaignFlowCategoryToleranceTest extends TestCase
{
    private const CUSTOMER_ID = '11111111-1111-4111-8111-111111111111';
    private const FLOW_ID = '33333333-3333-4333-8333-333333333333';

    /** @dataProvider unrecognisedCategoryProvider */
    public function testUnrecognisedCategoryTextBecomesUnknownAndKeepsItsExactText(string $wire): void
    {
        $item = $this->list([self::product($wire)])->items()[0];

        $this->assertInstanceOf(CampaignFlowItem::class, $item);
        $this->assertSame(Category::UNKNOWN, $item->category);
        $this->assertSame($wire, $item->rawCategory());
    }

    public static function unrecognisedCategoryProvider(): iterable
    {
        yield 'future text' => ['future-category'];
        yield 'empty string' => [''];
        yield 'literal unknown' => ['unknown'];
        yield 'unicode' => ['försäljning-東京'];
        yield 'upper case with padding' => [' SOLD '];
        yield 'capitalised' => ['Sold'];
        yield 'upper case' => ['LEAD'];
        yield 'trailing space' => ['sold '];
        yield 'underscore variant' => ['converted_sold'];
    }

    /** @dataProvider recognisedCategoryProvider */
    public function testRecognisedCategoryKeepsItsEnumAndWireText(string $wire, Category $expected): void
    {
        $item = $this->list([self::product($wire)])->items()[0];

        $this->assertSame($expected, $item->category);
        $this->assertSame($wire, $item->rawCategory());
    }

    public static function recognisedCategoryProvider(): iterable
    {
        yield 'default' => ['default', Category::DEFAULT];
        yield 'reactivate' => ['reactivate', Category::REACTIVATE];
        yield 'sold' => ['sold', Category::SOLD];
        yield 'branding' => ['branding', Category::BRANDING];
        yield 'lead' => ['lead', Category::LEAD];
        yield 'project' => ['project', Category::PROJECT];
        yield 'project-reactivate' => ['project-reactivate', Category::PROJECT_REACTIVATE];
        yield 'recruitment' => ['recruitment', Category::RECRUITMENT];
        yield 'recruitment-reactivate' => ['recruitment-reactivate', Category::RECRUITMENT_REACTIVATE];
        yield 'lead-reactivate' => ['lead-reactivate', Category::LEAD_REACTIVATE];
        yield 'converted-sold' => ['converted-sold', Category::CONVERTED_SOLD];
        yield 'converted-branding' => ['converted-branding', Category::CONVERTED_BRANDING];
        yield 'advertise-abroad' => ['advertise-abroad', Category::ADVERTISE_ABROAD];
        yield 'ads_approval' => ['ads_approval', Category::ADS_APPROVAL];
        yield 'campaign_management' => ['campaign_management', Category::CAMPAIGN_MANAGEMENT];
        yield 'client_edit_flow' => ['client_edit_flow', Category::CLIENT_EDIT_FLOW];
    }

    public function testMixedCategoriesKeepOrderAndPerItemRawText(): void
    {
        $wires = ['sold', 'future-one', 'client_edit_flow', ' SOLD ', 'lead', 'future-two', 'unknown'];
        $products = [];
        foreach ($wires as $index => $wire) {
            $product = self::product($wire);
            $product['name'] = 'product-' . $index;
            $products[] = $product;
        }

        $items = $this->list($products)->items();

        $this->assertCount(7, $items);
        $this->assertSame(
            array_map(static fn (int $index): string => 'product-' . $index, array_keys($wires)),
            array_map(static fn (CampaignFlowItem $item): string => $item->name, $items)
        );
        $this->assertSame($wires, array_map(static fn (CampaignFlowItem $item): string => $item->rawCategory(), $items));
        $this->assertSame(
            [
                Category::SOLD, Category::UNKNOWN, Category::CLIENT_EDIT_FLOW, Category::UNKNOWN,
                Category::LEAD, Category::UNKNOWN, Category::UNKNOWN,
            ],
            array_map(static fn (CampaignFlowItem $item): Category => $item->category, $items)
        );
    }

    /** @dataProvider invalidCategoryValueProvider */
    public function testMissingOrNonStringCategoryFailsTheWholeCallAndIsNeverUnknown(array $product): void
    {
        $valid = self::product('sold');
        $valid['name'] = 'valid-neighbour';

        $exception = $this->failureOf([$valid, $product, $valid]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $this->assertInstanceOf(\UnexpectedValueException::class, self::deepestCause($exception));
    }

    public static function invalidCategoryValueProvider(): iterable
    {
        $product = self::product('sold');
        unset($product['category']);
        yield 'missing' => [$product];
        foreach (['null' => null, 'integer' => 7, 'zero' => 0, 'true' => true, 'false' => false, 'float' => 1.5, 'list' => ['sold'], 'empty array' => [], 'object' => ['name' => 'sold']] as $label => $value) {
            $product = self::product('sold');
            $product['category'] = $value;
            yield $label => [$product];
        }
    }

    /** @dataProvider invalidNonCategoryProvider */
    public function testUnknownCategoryDoesNotRelaxOtherFieldValidation(string $field, mixed $value, string $expectedMessage): void
    {
        $product = self::product('future-category');
        $product['settings'][$field] = $value;

        $exception = $this->failureOf([$product]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $cause = self::deepestCause($exception);
        $this->assertInstanceOf(AssertionFailedException::class, $cause);
        $this->assertStringContainsString($expectedMessage, $cause->getMessage());
    }

    public static function invalidNonCategoryProvider(): iterable
    {
        yield 'zero VAT' => ['vat', 0, 'is neither greater than or equal to "1"'];
        yield 'overlong currency' => ['currency', 'SEKK', 'is too long'];
    }

    /** @dataProvider validPricingProvider */
    public function testValidPricingSucceedsUnchangedWithAnUnknownCategory(array $pricing): void
    {
        $product = self::product('future-category');
        $product['pricing'] = $pricing;

        $item = $this->list([$product])->items()[0];

        $this->assertSame(Category::UNKNOWN, $item->category);
        $this->assertSame('future-category', $item->rawCategory());
        $this->assertCount(count($pricing), $item->pricing->items());
        foreach ($pricing as $index => $row) {
            $this->assertSame($row['type'], $item->pricing->items()[$index]->type->value);
            $this->assertSame($row['price'], $item->pricing->items()[$index]->price);
        }
    }

    public static function validPricingProvider(): iterable
    {
        yield 'media spending' => [[['type' => 'media_spending', 'price' => 50000]]];
        yield 'setup fee' => [[['type' => 'setup_fee', 'price' => 1000]]];
        yield 'both types' => [[['type' => 'media_spending', 'price' => 50000], ['type' => 'setup_fee', 'price' => 1000]]];
        yield 'zero prices' => [[['type' => 'media_spending', 'price' => 0], ['type' => 'setup_fee', 'price' => 0]]];
        yield 'empty pricing' => [[]];
    }

    /** @dataProvider invalidPricingProvider */
    public function testInvalidPricingFailsTheEntireListWithAnUnknownCategory(mixed $pricing): void
    {
        $bad = self::product('future-category');
        $bad['pricing'] = $pricing;

        $exception = $this->failureOf([self::product('sold'), $bad, self::product('lead')]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
    }

    public static function invalidPricingProvider(): iterable
    {
        yield 'unknown pricing type' => [[['type' => 'other', 'price' => 100]]];
        yield 'missing type' => [[['price' => 100]]];
        yield 'missing price' => [[['type' => 'media_spending']]];
        yield 'text pricing' => ['not-a-list'];
        yield 'integer type' => [[['type' => 5, 'price' => 100]]];
        yield 'null type' => [[['type' => null, 'price' => 100]]];
        yield 'text price' => [[['type' => 'media_spending', 'price' => 'free']]];
        yield 'array price' => [[['type' => 'media_spending', 'price' => [100]]]];
        yield 'null price' => [[['type' => 'setup_fee', 'price' => null]]];
        yield 'bad row after valid row' => [[['type' => 'media_spending', 'price' => 100], ['type' => 'other', 'price' => 1]]];
    }

    /** @dataProvider vatBoundaryProvider */
    public function testVatInclusiveBoundariesSucceedWithAnUnknownCategory(int $vat): void
    {
        $product = self::product('future-category');
        $product['settings']['vat'] = $vat;

        $item = $this->list([$product])->items()[0];

        $this->assertSame(Category::UNKNOWN, $item->category);
        $this->assertSame((float) $vat, $item->settings->vat->toFloat());
    }

    public static function vatBoundaryProvider(): iterable
    {
        yield 'lowest accepted VAT' => [1];
        yield 'highest accepted VAT' => [100];
    }

    public function testVatAboveTheRangeStillFailsWithAnUnknownCategory(): void
    {
        $product = self::product('future-category');
        $product['settings']['vat'] = 101;

        $exception = $this->failureOf([$product]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $this->assertInstanceOf(AssertionFailedException::class, self::deepestCause($exception));
    }

    public function testInvalidItemWithUnknownCategoryFailsTheWholeMixedList(): void
    {
        $bad = self::product('future-category');
        $bad['settings']['vat'] = 0;

        $exception = $this->failureOf([self::product('sold'), $bad, self::product('lead')]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $this->assertInstanceOf(AssertionFailedException::class, self::deepestCause($exception));
    }

    public function testLegacyConstructorStillWorksPositionallyAndByName(): void
    {
        [$id, $pricing, $settings, $period] = self::legacyParts();

        $positional = new CampaignFlowItem($id, 'example-product', 'Example Product', $pricing, Category::LEAD, $settings, $period);
        $named = new CampaignFlowItem(
            id: $id,
            name: 'example-product',
            label: 'Example Product',
            pricing: $pricing,
            category: Category::LEAD,
            settings: $settings,
            periodSettings: $period
        );

        foreach ([$positional, $named] as $item) {
            $this->assertSame($id, $item->id);
            $this->assertSame(Category::LEAD, $item->category);
            $this->assertSame($settings, $item->settings);
            $this->assertSame($period, $item->periodSettings);
            $this->assertSame('lead', $item->rawCategory());
        }
    }

    /** @dataProvider everyCategoryProvider */
    public function testConstructedItemDerivesRawCategoryFromTheEnumBackingValue(Category $category): void
    {
        [$id, $pricing, $settings, $period] = self::legacyParts();

        $item = new CampaignFlowItem($id, 'example-product', 'Example Product', $pricing, $category, $settings, $period);

        $this->assertSame($category->value, $item->rawCategory());
    }

    public static function everyCategoryProvider(): iterable
    {
        foreach (Category::cases() as $category) {
            yield $category->name => [$category];
        }
    }

    public function testUnknownCategoryDerivesTheLiteralUnknownText(): void
    {
        [$id, $pricing, $settings, $period] = self::legacyParts();

        $item = new CampaignFlowItem($id, 'example-product', 'Example Product', $pricing, Category::UNKNOWN, $settings, $period);

        $this->assertSame('unknown', $item->rawCategory());
    }

    public function testListResponseCanBeConstructedEmptyOrFromHydratedItems(): void
    {
        $empty = new ListResponse([]);
        $item = $this->list([self::product('future-category')])->items()[0];
        $filled = new ListResponse([$item]);

        $this->assertSame(0, $empty->count());
        $this->assertSame([], $empty->items());
        $this->assertSame(1, $filled->count());
        $this->assertSame($item, $filled->items()[0]);
        $this->assertSame('future-category', $filled->items()[0]->rawCategory());
    }

    public function testListResponseFromEmptyArrayIsEmpty(): void
    {
        $result = ListResponse::fromArray([]);

        $this->assertInstanceOf(ListResponse::class, $result);
        $this->assertSame(0, $result->count());
    }

    public function testListResponseFromArraysHydratesItemsAndKeepsRawText(): void
    {
        $result = ListResponse::fromArray([self::product('future-category'), self::product('lead'), self::product('')]);

        $items = $result->items();
        $this->assertCount(3, $items);
        foreach ($items as $item) {
            $this->assertInstanceOf(CampaignFlowItem::class, $item);
        }
        $this->assertSame([Category::UNKNOWN, Category::LEAD, Category::UNKNOWN], array_map(static fn (CampaignFlowItem $item): Category => $item->category, $items));
        $this->assertSame(['future-category', 'lead', ''], array_map(static fn (CampaignFlowItem $item): string => $item->rawCategory(), $items));
    }

    public function testAlreadyHydratedItemsPassThroughUnchanged(): void
    {
        $hydrated = $this->list([self::product('future-category')])->items()[0];

        $result = ListResponse::fromArray([$hydrated, self::product('lead')]);

        $this->assertSame($hydrated, $result->items()[0]);
        $this->assertSame('future-category', $result->items()[0]->rawCategory());
        $this->assertInstanceOf(CampaignFlowItem::class, $result->items()[1]);
        $this->assertSame(Category::LEAD, $result->items()[1]->category);
    }

    public function testListResponseRejectsItemsThatAreNeitherArraysNorItems(): void
    {
        $this->expectException(SerializationErrorException::class);

        ListResponse::fromArray(['not-an-item']);
    }

    /** @dataProvider definitionCategoryProvider */
    public function testDefinitionReadKeepsUnrecognisedCategoryTextAsRawValue(string $wire, Category $expected): void
    {
        $definition = ['uuid' => self::FLOW_ID, 'name' => 'Example Flow', 'state' => 'draft', 'category' => $wire, 'version' => 1, 'settings' => ['currency' => null]];
        $client = (new CCTClientMockFactory())->createClientWithMock(
            new MockHandler([new Response(200, [], self::json($definition))])
        );

        $result = $client->campaignFlowClient()->get(CampaignFlowId::fromString(self::FLOW_ID));

        $this->assertSame($expected, $result->category());
        $this->assertSame($wire, $result->rawCategory());
        $this->assertSame($wire, $result->raw()['category']);
    }

    public static function definitionCategoryProvider(): iterable
    {
        yield 'future text' => ['future-category', Category::UNKNOWN];
        yield 'empty string' => ['', Category::UNKNOWN];
        yield 'padded known value' => [' sold ', Category::UNKNOWN];
        yield 'known new value' => ['client_edit_flow', Category::CLIENT_EDIT_FLOW];
        yield 'known old value' => ['sold', Category::SOLD];
    }

    public function testRawCategoryIsExcludedFromSerializationByAttributeAndIsNotAConstructorInput(): void
    {
        $attributes = (new \ReflectionMethod(CampaignFlowItem::class, 'rawCategory'))->getAttributes(DoNotSerialize::class);
        $property = new \ReflectionProperty(CampaignFlowItem::class, 'rawCategory');
        $constructorParameters = array_map(
            static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            (new \ReflectionMethod(CampaignFlowItem::class, '__construct'))->getParameters()
        );

        $this->assertCount(1, $attributes);
        $this->assertTrue($property->isPrivate());
        $this->assertFalse($property->isPromoted());
        $this->assertNotContains('rawCategory', $constructorParameters);
        $this->assertSame(
            ['id', 'name', 'label', 'pricing', 'category', 'settings', 'periodSettings'],
            $constructorParameters
        );
    }

    private function list(array $products): ListResponse
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(
            new MockHandler([new Response(200, [], self::json($products))])
        );

        return $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID));
    }

    private function failureOf(array $products): \Throwable
    {
        try {
            $this->list($products);
        } catch (\Throwable $exception) {
            return $exception;
        }
        $this->fail('The list call must fail as a whole.');
    }

    private static function deepestCause(\Throwable $exception): \Throwable
    {
        while ($exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        return $exception;
    }

    private static function legacyParts(): array
    {
        return [
            CampaignFlowId::fromString(self::FLOW_ID),
            new Pricing([]),
            new Settings(Currency::fromString('SEK'), Vat::fromInt(25), ExcludeVat::fromArray(['enabled' => true])),
            new PeriodSettings(1, 8, 4),
        ];
    }

    private static function product(string $category): array
    {
        return [
            'id' => self::FLOW_ID,
            'name' => 'example-product',
            'label' => 'Example Product',
            'category' => $category,
            'pricing' => [['type' => 'media_spending', 'price' => 50000]],
            'settings' => ['currency' => 'SEK', 'vat' => 25, 'exclude_vat' => ['enabled' => true]],
            'period_settings' => ['min_offset_in_days' => 1, 'max_length_in_days' => 8, 'default_length_in_days' => 4],
        ];
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
