<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\CampaignFlow\Response\CampaignFlowDefinition;
use CCT\SDK\Exception\NotFoundException;
use CCT\SDK\Exception\SerializationErrorException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class AvailableCampaignFlowsTest extends TestCase
{
    private const FIRST = '33333333-3333-4333-8333-333333333333';
    private const SECOND = '44444444-4444-4444-8444-444444444444';

    public function testRequestsTheContextsAndReadsEveryFlowAsADefinition(): void
    {
        $history = [];
        $body = json_encode(['campaign_flows' => [self::flow(self::FIRST, 'sold', 12), self::flow(self::SECOND, 'project', 2)]], JSON_THROW_ON_ERROR);
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(new MockHandler([new Response(200, [], $body)]), $history);

        $flows = $client->campaignFlowClient()->available(['2491', '2491_a b'], ['2491']);

        $this->assertCount(2, $flows);
        $this->assertContainsOnlyInstancesOf(CampaignFlowDefinition::class, $flows);
        $this->assertSame([self::FIRST, self::SECOND], array_map(static fn (CampaignFlowDefinition $flow): string => $flow->id()->toString(), $flows));
        $this->assertSame('sold', $flows[0]->rawCategory());
        $this->assertSame(12, $flows[0]->version());
        $this->assertSame(json_decode($body, true, 512, JSON_THROW_ON_ERROR)['campaign_flows'][1], $flows[1]->raw());
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/campaign-flows/available', $request->getUri()->getPath());
        $this->assertSame('contexts%5B%5D=2491&contexts%5B%5D=2491_a%20b&fallback_contexts%5B%5D=2491', $request->getUri()->getQuery());
    }

    public function testNoFallbackSendsOnlyTheContexts(): void
    {
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(new MockHandler([new Response(200, [], '{"campaign_flows":[]}')]), $history);

        $this->assertSame([], $client->campaignFlowClient()->available(['2491']));
        $this->assertSame('contexts%5B%5D=2491', $history[0]['request']->getUri()->getQuery());
    }

    /** @dataProvider unreadableProvider */
    public function testAnUnreadableAnswerIsASerializationError(string $body): void
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(new MockHandler([new Response(200, [], $body)]));

        $this->expectException(SerializationErrorException::class);
        $client->campaignFlowClient()->available(['2491']);
    }

    public static function unreadableProvider(): iterable
    {
        yield 'a list' => ['[]'];
        yield 'no campaign_flows' => ['{}'];
        yield 'campaign_flows not a list' => ['{"campaign_flows":{}}'];
        yield 'one flow without a version' => [json_encode(['campaign_flows' => [array_diff_key(self::flow(self::FIRST, 'sold', 1), ['version' => true])]])];
        yield 'not JSON' => ['nope'];
    }

    public function testNotFoundIsReported(): void
    {
        $client = (new CCTClientMockFactory())->createClientWithMock(new MockHandler([new Response(404, [], '')]));

        $this->expectException(NotFoundException::class);
        $client->campaignFlowClient()->available(['2491']);
    }

    private static function flow(string $uuid, string $category, int $version): array
    {
        return [
            'uuid' => $uuid,
            'name' => 'Flow ' . $category,
            'state' => 'published',
            'category' => $category,
            'version' => $version,
            'settings' => ['currency' => 'SEK'],
            'contexts' => [['name' => 'Agency', 'external_id' => '2491']],
            'parent_uuid' => null,
            'sections' => [],
        ];
    }
}
