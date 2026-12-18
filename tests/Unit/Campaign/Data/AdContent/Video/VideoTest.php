<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\Video;

use CCT\SDK\Campaign\Data\AdContent\Video\Video;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoId;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use CCT\SDK\Infrastructure\ValueObject\Uri;
use CCT\SDK\Tests\Unit\MediaManagement\ViewModel\MediaVideoDataFactory;
use PHPUnit\Framework\TestCase;

final class VideoTest extends TestCase
{
    public function testFromArray(): void
    {
        $data = VideoDataFactory::dataWithOverride();

        $video = Video::fromArray($data);

        $this->assertInstanceOf(Uri::class, $video->videoUrl);
        $this->assertSame($data['video_url'], $video->videoUrl->toString());
        $this->assertInstanceOf(VideoId::class, $video->uuid);
        $this->assertSame($data['uuid'], $video->uuid->toString());
        $this->assertInstanceOf(Uri::class, $video->posterUrl);
        $this->assertSame($data['poster_url'], $video->posterUrl->toString());
    }

    public function testFromArrayWithoutPosterUrl(): void
    {
        $data = VideoDataFactory::dataWithOverride();
        unset($data['poster_url']);

        $video = Video::fromArray($data);

        $this->assertNull($video->posterUrl);
        $this->assertSame(array_merge($data, ['poster_url' => null]), $video->toArray());
    }

    public function testToArray(): void
    {
        $data = VideoDataFactory::dataWithOverride();

        $this->assertSame($data, Video::fromArray($data)->toArray());
    }

    public function testFromMediaVideo(): void
    {
        $mediaVideo = MediaVideoDataFactory::createObject([
            'id' => 'c2db2fa4-626d-468e-92ab-8d203a8a0393',
            'endpoint' => 'https://example.com/videos/c2db2fa4/original.mp4',
            'poster_url' => 'https://example.com/videos/c2db2fa4/poster_01.jpg',
        ]);

        $video = Video::fromMediaVideo($mediaVideo);

        $this->assertSame(
            [
                'video_url' => 'https://example.com/videos/c2db2fa4/original.mp4',
                'uuid' => 'c2db2fa4-626d-468e-92ab-8d203a8a0393',
                'poster_url' => 'https://example.com/videos/c2db2fa4/poster_01.jpg',
            ],
            $video->toArray()
        );
    }

    public function testFromMediaVideoWithoutPoster(): void
    {
        $mediaVideo = MediaVideoDataFactory::createObject(['poster_url' => null]);

        $this->assertNull(Video::fromMediaVideo($mediaVideo)->posterUrl);
    }

    public function testFromMediaVideoRequiresEndpoint(): void
    {
        $this->expectException(AssertionFailedException::class);

        Video::fromMediaVideo(MediaVideoDataFactory::createObject(['endpoint' => null]));
    }
}
