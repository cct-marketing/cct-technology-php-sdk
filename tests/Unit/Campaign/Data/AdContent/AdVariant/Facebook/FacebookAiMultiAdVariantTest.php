<?php

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\AdVariant\Facebook;

use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\AiMultiVariantPart\DescriptionCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\AiMultiVariantPart\HeadingCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\AiMultiVariantPart\TextCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\FacebookAiMultiAdVariant;
use CCT\SDK\Campaign\Data\AdContent\Image\ImageCollection;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoCollection;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Tests\Unit\Campaign\Data\AdContent\Video\VideoDataFactory;
use PHPUnit\Framework\TestCase;

class FacebookAiMultiAdVariantTest extends TestCase
{
    public function testFromArray(): void
    {
        $data = FacebookAiMultiAdVariantData::dataWithOverride();

        $adVariant = FacebookAiMultiAdVariant::fromArray($data);

        $this->assertInstanceOf(TextCollection::class, $adVariant->texts);
        $this->assertInstanceOf(HeadingCollection::class, $adVariant->headings);
        $this->assertInstanceOf(DescriptionCollection::class, $adVariant->descriptions);
        $this->assertInstanceOf(ImageCollection::class, $adVariant->images);
        $this->assertInstanceOf(VideoCollection::class, $adVariant->videos);
    }

    public function testFromArrayWithMissingProperties(): void
    {
        $this->expectException(SerializationErrorException::class);

        $data = [
            'texts' => [
                'text1',
                'text2',
            ],
        ];

        FacebookAiMultiAdVariant::fromArray($data);
    }

    public function testFromArrayWithMissingImagesAndVideo(): void
    {
        $data = [
            'texts' => ['text1'],
            'headings' => ['text1'],
            'descriptions' => ['text1'],
        ];

        $adVariant = FacebookAiMultiAdVariant::fromArray($data);

        $expected = array_merge($data, ['images' => null, 'videos' => null]);

        $this->assertEquals($expected, $adVariant->toArray());
    }

    public function testToArray(): void
    {
        $data = FacebookAiMultiAdVariantData::dataWithOverride();

        $adVariant = FacebookAiMultiAdVariant::fromArray($data);

        $this->assertEquals($data, $adVariant->toArray());
    }

    public function testToArrayWithVideos(): void
    {
        $data = FacebookAiMultiAdVariantData::dataWithOverride([
            'videos' => [VideoDataFactory::dataWithOverride()],
        ]);

        $adVariant = FacebookAiMultiAdVariant::fromArray($data);

        $this->assertSame(1, $adVariant->videos?->count());
        $this->assertEquals($data, $adVariant->toArray());
    }
}
