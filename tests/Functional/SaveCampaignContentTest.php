<?php

declare(strict_types=1);

namespace CCT\SDK\Tests\Functional;

use CCT\SDK\Campaign\Data\AdContent\AdContent;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCard;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselCardCollection;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariant;
use CCT\SDK\Campaign\Data\AdContent\AdVariant\FacebookCarousel\FacebookCarouselVariants;
use CCT\SDK\Campaign\Data\AdContent\Image\Image;
use CCT\SDK\Campaign\Data\AdContent\Image\ImageId;
use CCT\SDK\Campaign\Data\CampaignId;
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

    public function testSavesCarouselCardsAsTheListCampaignWizardReads(): void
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
                ),
                null,
                null,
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
    }
}
