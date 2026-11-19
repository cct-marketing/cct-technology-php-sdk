<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Unit\Campaign\Data\AdContent\AdVariant\FacebookCarousel;

use CCT\SDK\Campaign\Data\AdContent\AdContent;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCard;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCardCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariant;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariants;
use CCT\SDK\Campaign\Data\AdContent\Image\Image;
use CCT\SDK\Campaign\Data\AdContent\Image\ImageId;
use CCT\SDK\Infrastructure\ValueObject\Uri;
use PHPUnit\Framework\TestCase;

final class FacebookCarouselVariantTest extends TestCase
{
    private const IMAGE_ID = '3430bb12-0ad7-484e-8cb0-b6d38fc82666';
    private const IMAGE_URL = 'https://s3.eu-west-1.amazonaws.com/files-staging.cct-marketing.com/media/images/3430bb12-0ad7-484e-8cb0-b6d38fc82666/original.png';

    public function testCardsSerialiseAsAList(): void
    {
        $variant = new FacebookCarouselVariant(
            'Recently sold',
            FacebookCarouselCardCollection::fromItems(
                new FacebookCarouselCard('Main street 1', 'Stockholm', new Image(Uri::fromString(self::IMAGE_URL), ImageId::fromString(self::IMAGE_ID))),
                new FacebookCarouselCard('Brand', 'Fixed card'),
            ),
        );

        $this->assertSame(
            [
                'text' => 'Recently sold',
                'card_collection' => [
                    ['heading' => 'Main street 1', 'description' => 'Stockholm', 'image' => ['image_url' => self::IMAGE_URL, 'uuid' => self::IMAGE_ID]],
                    ['heading' => 'Brand', 'description' => 'Fixed card', 'image' => null],
                ],
            ],
            $variant->toArray(),
        );
    }

    public function testVariantsRoundTripThroughAdContent(): void
    {
        $data = [[
            'text' => 'Recently sold',
            'card_collection' => [
                ['heading' => 'Main street 1', 'description' => 'Stockholm', 'image' => ['image_url' => self::IMAGE_URL, 'uuid' => self::IMAGE_ID]],
                ['heading' => 'Main street 2', 'description' => 'Uppsala', 'image' => null],
            ],
        ]];

        $adContent = AdContent::fromArray(['facebook_carousel_variants' => $data]);

        $this->assertInstanceOf(FacebookCarouselVariants::class, $adContent->facebookCarouselVariants);
        $this->assertSame($data, $adContent->toArray()['facebook_carousel_variants']);
    }
}
