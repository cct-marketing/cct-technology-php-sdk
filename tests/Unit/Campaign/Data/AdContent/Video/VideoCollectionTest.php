<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\Video;

use CCT\SDK\Campaign\Data\AdContent\Video\Video;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoCollection;
use CCT\SDK\MediaManagement\ViewModel\MediaCollection;
use CCT\SDK\Tests\Unit\MediaManagement\ViewModel\MediaImageDataFactory;
use CCT\SDK\Tests\Unit\MediaManagement\ViewModel\MediaVideoDataFactory;
use PHPUnit\Framework\TestCase;

final class VideoCollectionTest extends TestCase
{
    public function testFromArray(): void
    {
        $data = [
            VideoDataFactory::dataWithOverride(),
            VideoDataFactory::dataWithOverride(['uuid' => '0a3c1f0e-9d2b-4c3e-8f4a-5b6c7d8e9f01', 'poster_url' => null]),
        ];

        $collection = VideoCollection::fromArray($data);

        $this->assertSame(2, $collection->count());
        $this->assertContainsOnlyInstancesOf(Video::class, $collection->items());
    }

    public function testToArray(): void
    {
        $data = [VideoDataFactory::dataWithOverride()];

        $this->assertSame($data, VideoCollection::fromArray($data)->toArray());
    }

    public function testToArrayFromConstructor(): void
    {
        $video = VideoDataFactory::createObject();

        $this->assertSame([$video->toArray()], (new VideoCollection([$video]))->toArray());
    }

    public function testFromMediaCollectionKeepsOnlyVideos(): void
    {
        $mediaCollection = new MediaCollection([
            MediaVideoDataFactory::createObject(['id' => '7b9c043c-acd1-40e3-8c9f-bfa84462aacc']),
            MediaImageDataFactory::createObject(['id' => '95ab0dba-f0b9-4411-b234-8c0eceee0f02']),
            MediaVideoDataFactory::createObject(['id' => 'c0ea3f67-3817-48e4-8f54-c55ef4045f2c']),
        ]);

        $collection = VideoCollection::fromMediaCollection($mediaCollection);

        $this->assertSame(2, $collection->count());
        $this->assertSame(
            ['7b9c043c-acd1-40e3-8c9f-bfa84462aacc', 'c0ea3f67-3817-48e4-8f54-c55ef4045f2c'],
            array_column($collection->toArray(), 'uuid')
        );
    }
}
