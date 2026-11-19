<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\Campaign\Data\AdContent\AdContent;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\FacebookAdVariant;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\Facebook\FacebookAdVariants;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCard;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCardCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariant;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariants;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory\FacebookStoryAdVariant;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory\FacebookStoryAdVariantCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory\FacebookStoryAdVariants;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory\FacebookStoryCard;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookStory\FacebookStoryCardCollection;
use CCT\SDK\Campaign\Data\AdContent\Image\Image;
use CCT\SDK\Campaign\Data\AdContent\Image\ImageCollection;
use CCT\SDK\Campaign\Data\AdContent\Image\ImageId;
use CCT\SDK\Campaign\Data\AdContent\Video\VideoCollection;
use CCT\SDK\Campaign\Data\CampaignId;
use CCT\SDK\Campaign\Data\Options\CampaignStickers;
use CCT\SDK\Campaign\Data\Options\Options;
use CCT\SDK\Campaign\Payload\SaveCampaign;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Infrastructure\ValueObject\Uri;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SaveCampaignContentTest extends TestCase
{
    private const CUSTOMER = '54902b29-0ef0-45d4-91b6-944eb13bc34b';
    private const CAMPAIGN = '894ec47f-1de0-4dc4-9d04-e2076c662a07';
    private const IMAGE_ID = '3430bb12-0ad7-484e-8cb0-b6d38fc82666';
    private const IMAGE_URL = 'https://s3.eu-west-1.amazonaws.com/files-staging.cct-marketing.com/media/images/3430bb12-0ad7-484e-8cb0-b6d38fc82666/original.png';
    private const AD_CREATIVE_ID = '01a1f2df-18b4-7d08-8090-7c76cfa75e4e';

    public function testSavesCarouselSingleImageStoryAndStickersAsCampaignWizardReadsThem(): void
    {
        $history = [];
        $client = (new CCTClientMockFactory())->createClientWithMockAndHistory(
            new MockHandler([new Response(200, [], (string) json_encode(['uuid' => self::CAMPAIGN]))]),
            $history,
        );
        $image = new Image(Uri::fromString(self::IMAGE_URL), ImageId::fromString(self::IMAGE_ID));

        $client->campaignClient()->saveCampaign(
            new SaveCampaign(
                null,
                new AdContent(
                    facebookCarouselVariants: FacebookCarouselVariants::fromItems(new FacebookCarouselVariant(
                        'Recently sold',
                        FacebookCarouselCardCollection::fromItems(
                            new FacebookCarouselCard('Main street 1', 'Stockholm', $image),
                            new FacebookCarouselCard('Brand', 'Fixed card', $image),
                        ),
                    )),
                    facebookAdVariants: FacebookAdVariants::fromItems(
                        new FacebookAdVariant('Sold', 'Main street 1 is sold', 'Stockholm', ImageCollection::fromItems($image), VideoCollection::emptyList()),
                    ),
                    facebookStoryAdVariants: FacebookStoryAdVariants::disabled(),
                ),
                null,
                new Options(null, null, null, null, null, CampaignStickers::allDisabled()),
            ),
            CustomerId::fromString(self::CUSTOMER),
            CampaignId::fromString(self::CAMPAIGN),
        );

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame(\sprintf('customers/%s/campaigns/%s', self::CUSTOMER, self::CAMPAIGN), ltrim($request->getUri()->getPath(), '/'));

        $body = json_decode((string) $request->getBody(), true, 512, \JSON_THROW_ON_ERROR);
        $imageData = ['image_url' => self::IMAGE_URL, 'uuid' => self::IMAGE_ID];

        $this->assertSame(
            [[
                'text' => 'Recently sold',
                'card_collection' => [
                    ['heading' => 'Main street 1', 'description' => 'Stockholm', 'image' => $imageData],
                    ['heading' => 'Brand', 'description' => 'Fixed card', 'image' => $imageData],
                ],
            ]],
            $body['ad_content']['facebook_carousel_variants'],
        );
        $this->assertSame(
            [['heading' => 'Sold', 'text' => 'Main street 1 is sold', 'description' => 'Stockholm', 'images' => [$imageData], 'videos' => []]],
            $body['ad_content']['facebook_ad_variants'],
        );
        $this->assertSame(['variants' => [], 'enabled' => false, 'show_form' => false], $body['ad_content']['facebook_story_ad_variants']);
        $this->assertSame(['ad_creative' => ['enabled' => false], 'agent_sticker' => ['enabled' => false]], $body['options']['campaign_stickers']);
    }

    public function testStoryCardsCarryTheirAdCreative(): void
    {
        $image = new Image(Uri::fromString(self::IMAGE_URL), ImageId::fromString(self::IMAGE_ID));
        $story = new FacebookStoryAdVariants(
            FacebookStoryAdVariantCollection::fromItems(new FacebookStoryAdVariant(
                FacebookStoryCardCollection::fromItems(new FacebookStoryCard(self::AD_CREATIVE_ID, $image)),
            )),
            true,
            true,
        );

        $this->assertSame(
            [
                'variants' => [['cards' => [['ad_creative_id' => self::AD_CREATIVE_ID, 'image' => ['image_url' => self::IMAGE_URL, 'uuid' => self::IMAGE_ID]]]]],
                'enabled' => true,
                'show_form' => true,
            ],
            $story->toArray(),
        );
    }

    public function testNewContentRoundTripsThroughArrays(): void
    {
        $imageData = ['image_url' => self::IMAGE_URL, 'uuid' => self::IMAGE_ID];
        $adContent = [
            'facebook_ad_variants' => [['heading' => 'Sold', 'text' => 'Main street 1 is sold', 'description' => 'Stockholm', 'images' => [$imageData], 'videos' => []]],
            'facebook_story_ad_variants' => [
                'variants' => [['cards' => [['ad_creative_id' => self::AD_CREATIVE_ID, 'image' => $imageData]]]],
                'enabled' => true,
                'show_form' => true,
            ],
        ];

        $hydrated = AdContent::fromArray($adContent)->toArray();
        $options = Options::fromArray(['campaign_stickers' => ['ad_creative' => ['enabled' => false], 'agent_sticker' => ['enabled' => true]]]);

        $this->assertSame($adContent['facebook_ad_variants'], $hydrated['facebook_ad_variants']);
        $this->assertSame($adContent['facebook_story_ad_variants'], $hydrated['facebook_story_ad_variants']);
        $this->assertFalse($options->campaignStickers?->adCreative->isEnabled());
        $this->assertTrue($options->campaignStickers?->agentSticker->isEnabled());
    }
}
