<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\MediaManagement\ViewModel;

use CCT\SDK\MediaManagement\ViewModel\MediaVideo;

final class MediaVideoDataFactory
{
    public static function dataWithOverride(array $data = []): array
    {
        return array_merge(
            BaseMediaDataFactory::dataWithOverride([
                'name' => 'video1.mp4',
                'description' => 'A test video',
                'extension' => 'mp4',
                'type' => 'video',
                'endpoint' => 'https://example.com/videos/123/original.mp4',
                'file_format' => 'video/mp4',
                'original_uri' => 'https://example.com/original/123.mp4',
            ]),
            [
                'content_size' => 1000,
                'width' => 1080,
                'height' => 1920,
                'duration' => 15,
                'frame_rate' => 30.0,
                'poster_url' => 'https://example.com/videos/123/poster_01.jpg',
            ],
            $data
        );
    }

    public static function createObject(array $data = []): MediaVideo
    {
        return MediaVideo::fromArray(self::dataWithOverride($data));
    }
}
