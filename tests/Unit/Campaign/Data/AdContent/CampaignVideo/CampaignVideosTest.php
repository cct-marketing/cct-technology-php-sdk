<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\CampaignVideo;

use CCT\SDK\Campaign\Data\AdContent\AdContent;
use CCT\SDK\Campaign\Data\AdContent\CampaignVideo\CampaignVideos;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoCollection;
use CCT\SDK\Tests\Unit\Campaign\Data\AdContent\Video\VideoDataFactory;
use PHPUnit\Framework\TestCase;

final class CampaignVideosTest extends TestCase
{
    public function testSerializer(): void
    {
        $data = [
            'videos' => [VideoDataFactory::dataWithOverride()],
            'user_selected' => true,
        ];

        $this->assertSame($data, CampaignVideos::fromArray($data)->toArray());
    }

    public function testFromVideos(): void
    {
        $video = VideoDataFactory::createObject();

        $campaignVideos = CampaignVideos::fromVideos(new VideoCollection([$video]));

        $this->assertSame(['videos' => [$video->toArray()], 'user_selected' => true], $campaignVideos->toArray());
    }

    public function testAdContentRoundTripWithVideos(): void
    {
        $data = [
            'campaign_videos' => [
                'videos' => [VideoDataFactory::dataWithOverride()],
                'user_selected' => true,
            ],
        ];

        $adContent = AdContent::fromArray($data);

        $this->assertSame($data['campaign_videos'], $adContent->toArray()['campaign_videos']);
    }
}
