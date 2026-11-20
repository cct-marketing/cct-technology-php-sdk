<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\Campaign\Payload\StartCampaign;
use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\Customer\Data\CustomerId;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class StartCampaignTest extends TestCase
{
    private const CUSTOMER = '54902b29-0ef0-45d4-91b6-944eb13bc34b';
    private const FLOW = '38fa115c-7a1e-4d1a-9f2b-0c4a8f6b2e11';
    private const CAMPAIGN = '894ec47f-1de0-4dc4-9d04-e2076c662a07';
    private const DATA_IMPORT_ID = '01a1f925-7ff7-7884-8557-5e01d11a64e0';

    public function testStartSendsTheDataImportIdAtTheTopLevel(): void
    {
        $body = $this->startBody(new StartCampaign(CampaignFlowId::fromString(self::FLOW), null, self::DATA_IMPORT_ID));

        $this->assertSame(['campaign_flow_uuid' => self::FLOW, 'metadata' => null, 'data_import_id' => self::DATA_IMPORT_ID], $body);
    }

    public function testStartWithoutADataImportIdLeavesItOut(): void
    {
        $body = $this->startBody(new StartCampaign(CampaignFlowId::fromString(self::FLOW)));

        $this->assertSame(['campaign_flow_uuid' => self::FLOW, 'metadata' => null], $body);
    }

    public function testADataImportIdRoundTripsThroughArrays(): void
    {
        $start = StartCampaign::fromArray(['campaign_flow_uuid' => self::FLOW, 'data_import_id' => self::DATA_IMPORT_ID]);

        $this->assertSame(self::DATA_IMPORT_ID, $start->dataImportId);
        $this->assertNull(StartCampaign::fromArray(['campaign_flow_uuid' => self::FLOW])->dataImportId);
    }

    /** @return array<string, mixed> */
    private function startBody(StartCampaign $start): array
    {
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(201, [], (string) json_encode(['uuid' => self::CAMPAIGN]))]),
            $history,
        );

        $client->campaignClient()->startCampaign($start, CustomerId::fromString(self::CUSTOMER));

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame(\sprintf('customers/%s/campaigns/start', self::CUSTOMER), ltrim($request->getUri()->getPath(), '/'));

        return json_decode((string) $request->getBody(), true, 512, \JSON_THROW_ON_ERROR);
    }
}
