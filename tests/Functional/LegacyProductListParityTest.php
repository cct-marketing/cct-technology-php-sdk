<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Data\Category;
use CCT\SDK\CampaignFlow\Data\Currency;
use CCT\SDK\CampaignFlow\Data\ExcludeVat;
use CCT\SDK\CampaignFlow\Data\PeriodSettings;
use CCT\SDK\CampaignFlow\Data\Pricing;
use CCT\SDK\CampaignFlow\Data\PricingItem;
use CCT\SDK\CampaignFlow\Data\PricingType;
use CCT\SDK\CampaignFlow\Data\Settings;
use CCT\SDK\CampaignFlow\Data\Vat;
use CCT\SDK\CampaignFlow\Response\CampaignFlowItem;
use CCT\SDK\CampaignFlow\Response\ListResponse;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class LegacyProductListParityTest extends TestCase
{
    private const CUSTOMER_ID = '11111111-1111-4111-8111-111111111111';
    private const FLOW_ID = '33333333-3333-4333-8333-333333333333';

    public function testListRequestShapeAndResultType(): void
    {
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], self::json([self::product()]))]),
            $history
        );

        $result = $client->campaignFlowClient()->list(CustomerId::fromString(self::CUSTOMER_ID));

        $this->assertInstanceOf(ListResponse::class, $result);
        $this->assertSame(1, $result->count());
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/customers/' . self::CUSTOMER_ID . '/campaign-flows/products', $request->getUri()->getPath());
        $this->assertSame('', $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
    }

    public function testEmptyListIsAnEmptyListResponse(): void
    {
        $result = $this->list([]);

        $this->assertInstanceOf(ListResponse::class, $result);
        $this->assertSame(0, $result->count());
        $this->assertSame([], $result->items());
    }

    public function testItemExposesEveryHydratedValue(): void
    {
        $item = $this->list([self::product()])->items()[0];

        $this->assertInstanceOf(CampaignFlowItem::class, $item);
        $this->assertInstanceOf(CampaignFlowId::class, $item->id);
        $this->assertSame(self::FLOW_ID, $item->id->toString());
        $this->assertSame('example-product', $item->name);
        $this->assertSame('Example Product', $item->label);
        $this->assertInstanceOf(Pricing::class, $item->pricing);
        $this->assertSame(2, $item->pricing->count());
        $this->assertSame(PricingType::MEDIA_SPENDING, $item->pricing->items()[0]->type);
        $this->assertSame(50000, $item->pricing->items()[0]->price);
        $this->assertSame(PricingType::TECH_FEE, $item->pricing->items()[1]->type);
        $this->assertSame(1000, $item->pricing->items()[1]->price);
        $this->assertSame(Category::SOLD, $item->category);
        $this->assertInstanceOf(Settings::class, $item->settings);
        $this->assertSame('SEK', $item->settings->currency->toString());
        $this->assertSame(25.0, $item->settings->vat->toFloat());
        $this->assertTrue($item->settings->excludeVat->isEnabled());
        $this->assertInstanceOf(PeriodSettings::class, $item->periodSettings);
        $this->assertSame(1, $item->periodSettings->minOffsetInDays);
        $this->assertSame(8, $item->periodSettings->maxLengthInDays);
        $this->assertSame(4, $item->periodSettings->defaultLengthInDays);
    }

    /** @dataProvider legacyCategoryProvider */
    public function testEveryLegacyCategoryHydratesToTheSameEnum(string $wire, Category $expected): void
    {
        $product = self::product();
        $product['category'] = $wire;

        $item = $this->list([$product])->items()[0];

        $this->assertSame($expected, $item->category);
        $this->assertSame($wire, $item->category->value);
    }

    public static function legacyCategoryProvider(): iterable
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
    }

    public function testReceivedOrderIsKept(): void
    {
        $products = [];
        foreach ([['c', 'lead'], ['a', 'default'], ['b', 'project']] as [$name, $category]) {
            $product = self::product();
            $product['name'] = $name;
            $product['category'] = $category;
            $products[] = $product;
        }

        $items = $this->list($products)->items();

        $this->assertSame(['c', 'a', 'b'], array_map(static fn (CampaignFlowItem $item): string => $item->name, $items));
        $this->assertSame(
            [Category::LEAD, Category::DEFAULT, Category::PROJECT],
            array_map(static fn (CampaignFlowItem $item): Category => $item->category, $items)
        );
    }

    /** @dataProvider vatInclusiveBoundaryProvider */
    public function testVatBoundariesOneAndOneHundredAreAccepted(int $vat): void
    {
        $product = self::product();
        $product['settings']['vat'] = $vat;

        $item = $this->list([$product])->items()[0];

        $this->assertSame((float) $vat, $item->settings->vat->toFloat());
        $this->assertSame('SEK', $item->settings->currency->toString());
    }

    public static function vatInclusiveBoundaryProvider(): iterable
    {
        yield 'lowest accepted VAT' => [1];
        yield 'highest accepted VAT' => [100];
    }

    /** @dataProvider originalCategoryProvider */
    public function testOriginalCategoryCasesKeepTheirNameAndBackingValue(string $name, string $value): void
    {
        $case = Category::from($value);

        $this->assertSame($name, $case->name);
        $this->assertSame($value, $case->value);
        $this->assertSame($case, Category::tryFrom($value));
        $this->assertSame($case, constant(Category::class . '::' . $name));
    }

    public static function originalCategoryProvider(): iterable
    {
        yield 'DEFAULT' => ['DEFAULT', 'default'];
        yield 'REACTIVATE' => ['REACTIVATE', 'reactivate'];
        yield 'SOLD' => ['SOLD', 'sold'];
        yield 'BRANDING' => ['BRANDING', 'branding'];
        yield 'LEAD' => ['LEAD', 'lead'];
        yield 'PROJECT' => ['PROJECT', 'project'];
        yield 'PROJECT_REACTIVATE' => ['PROJECT_REACTIVATE', 'project-reactivate'];
        yield 'RECRUITMENT' => ['RECRUITMENT', 'recruitment'];
        yield 'RECRUITMENT_REACTIVATE' => ['RECRUITMENT_REACTIVATE', 'recruitment-reactivate'];
        yield 'LEAD_REACTIVATE' => ['LEAD_REACTIVATE', 'lead-reactivate'];
    }

    /** @dataProvider assertionFailureProvider */
    public function testRejectedValuesFailTheWholeCallWithTheAssertionAsDeepestCause(string $field, mixed $value, string $expectedMessage): void
    {
        $product = self::product();
        $product['settings'][$field] = $value;

        $exception = $this->failureOf([$product]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $cause = self::deepestCause($exception);
        $this->assertInstanceOf(AssertionFailedException::class, $cause);
        $this->assertStringContainsString($expectedMessage, $cause->getMessage());
    }

    public static function assertionFailureProvider(): iterable
    {
        yield 'zero VAT' => ['vat', 0, 'is neither greater than or equal to "1"'];
        yield 'VAT above one hundred' => ['vat', 101, 'is neither'];
        yield 'overlong currency' => ['currency', 'SEKK', 'is too long'];
    }

    /** @dataProvider invalidProductProvider */
    public function testMissingOrWronglyTypedProductDataFailsTheWholeCall(array $product): void
    {
        $exception = $this->failureOf([$product]);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
    }

    public static function invalidProductProvider(): iterable
    {
        foreach (['id', 'name', 'label', 'pricing', 'category', 'settings', 'period_settings'] as $field) {
            $product = self::product();
            unset($product[$field]);
            yield 'missing ' . $field => [$product];
        }
        foreach (['currency', 'vat', 'exclude_vat'] as $field) {
            $product = self::product();
            unset($product['settings'][$field]);
            yield 'missing settings ' . $field => [$product];
        }
        foreach (['min_offset_in_days', 'max_length_in_days', 'default_length_in_days'] as $field) {
            $product = self::product();
            unset($product['period_settings'][$field]);
            yield 'missing period ' . $field => [$product];
        }
        $product = self::product();
        $product['name'] = ['not', 'text'];
        yield 'array name' => [$product];
        $product = self::product();
        $product['label'] = ['not', 'text'];
        yield 'array label' => [$product];
        $product = self::product();
        $product['id'] = 'not-a-uuid';
        yield 'malformed id' => [$product];
        $product = self::product();
        $product['pricing'] = 'not-a-list';
        yield 'text pricing' => [$product];
        $product = self::product();
        $product['pricing'] = [['type' => 'unknown_fee', 'price' => 1]];
        yield 'unknown pricing type' => [$product];
        $product = self::product();
        $product['settings'] = 'not-an-object';
        yield 'text settings' => [$product];
        $product = self::product();
        $product['settings']['exclude_vat'] = 'yes';
        yield 'text exclude vat' => [$product];
        $product = self::product();
        $product['period_settings'] = 'not-an-object';
        yield 'text period settings' => [$product];
        $product = self::product();
        $product['period_settings']['min_offset_in_days'] = ['not', 'a number'];
        yield 'array period value' => [$product];
    }

    /** @dataProvider badItemPositionProvider */
    public function testOneBadItemAnywhereFailsTheWholeCall(int $position): void
    {
        $products = [];
        for ($index = 0; $index < 3; ++$index) {
            $product = self::product();
            $product['name'] = 'product-' . $index;
            if ($index === $position) {
                $product['settings']['vat'] = 0;
            }
            $products[] = $product;
        }

        $exception = $this->failureOf($products);

        $this->assertSame(SerializationErrorException::class, get_class($exception));
        $this->assertInstanceOf(AssertionFailedException::class, self::deepestCause($exception));
    }

    public static function badItemPositionProvider(): iterable
    {
        yield 'first' => [0];
        yield 'middle' => [1];
        yield 'last' => [2];
    }

    public function testConstructorAcceptsPositionalAndNamedArguments(): void
    {
        $id = CampaignFlowId::fromString(self::FLOW_ID);
        $pricing = new Pricing([new PricingItem(PricingType::MEDIA_SPENDING, 100)]);
        $settings = new Settings(Currency::fromString('SEK'), Vat::fromInt(25), ExcludeVat::fromArray(['enabled' => false]));
        $period = new PeriodSettings(1, 8, 4);

        $positional = new CampaignFlowItem($id, 'example-product', 'Example Product', $pricing, Category::LEAD, $settings, $period);
        $named = new CampaignFlowItem(
            periodSettings: $period,
            settings: $settings,
            category: Category::LEAD,
            pricing: $pricing,
            label: 'Example Product',
            name: 'example-product',
            id: $id
        );

        foreach ([$positional, $named] as $item) {
            $this->assertSame($id, $item->id);
            $this->assertSame('example-product', $item->name);
            $this->assertSame('Example Product', $item->label);
            $this->assertSame($pricing, $item->pricing);
            $this->assertSame(Category::LEAD, $item->category);
            $this->assertSame($settings, $item->settings);
            $this->assertSame($period, $item->periodSettings);
        }
    }

    /** @dataProvider itemPropertyProvider */
    public function testItemPropertiesAreReadonly(string $property): void
    {
        $reflection = new \ReflectionProperty(CampaignFlowItem::class, $property);

        $this->assertTrue($reflection->isReadOnly());
        $this->assertTrue($reflection->isPublic());
        $this->assertTrue($reflection->isPromoted());
    }

    public static function itemPropertyProvider(): iterable
    {
        foreach (['id', 'name', 'label', 'pricing', 'category', 'settings', 'periodSettings'] as $property) {
            yield $property => [$property];
        }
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

    private static function product(): array
    {
        return [
            'id' => self::FLOW_ID,
            'name' => 'example-product',
            'label' => 'Example Product',
            'category' => 'sold',
            'pricing' => [['type' => 'media_spending', 'price' => 50000], ['type' => 'setup_fee', 'price' => 1000]],
            'settings' => ['currency' => 'SEK', 'vat' => 25, 'exclude_vat' => ['enabled' => true]],
            'period_settings' => ['min_offset_in_days' => 1, 'max_length_in_days' => 8, 'default_length_in_days' => 4],
        ];
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
