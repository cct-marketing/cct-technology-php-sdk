<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\Video;

use CCT\SDK\Campaign\Data\AdContent\Video\Video;

final class VideoDataFactory
{
    public static function dataWithOverride(array $data = []): array
    {
        return array_merge(
            [
                'video_url' => 'https://example.com/videos/2385741b/original.mp4',
                'uuid' => '2385741b-bd51-48e8-9ec5-d73c614c64d9',
                'poster_url' => 'https://example.com/videos/2385741b/poster_02.jpg',
            ],
            $data
        );
    }

    public static function createObject(array $data = []): Video
    {
        return Video::fromArray(self::dataWithOverride($data));
    }
}
