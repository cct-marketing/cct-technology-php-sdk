<?php

declare(strict_types=1);

namespace CCT\SDK\CampaignFlow;

use CCT\SDK\CampaignFlow\Data\CampaignFlowId;
use CCT\SDK\CampaignFlow\Response\CampaignFlowDefinition;
use CCT\SDK\CampaignFlow\Response\CampaignFlowDefinitionFactory;
use CCT\SDK\CampaignFlow\Response\ListResponse;
use CCT\SDK\Client\AbstractServiceClient;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Infrastructure\ValueObject\AbstractUrlOption;
use GuzzleHttp\Psr7\Request;

final class CampaignFlowClient extends AbstractServiceClient
{
    public function list(CustomerId $customerId): ListResponse
    {
        $response = $this->listResources(
            sprintf('/customers/%s/campaign-flows/products', $customerId->toString())
        );

        return ListResponse::fromArray($response);
    }

    public function get(CampaignFlowId $flowId): CampaignFlowDefinition
    {
        $request = new Request('GET', '/campaign-flow/' . $flowId->toString());

        return $this->readResponse($request, [CampaignFlowDefinitionFactory::class, 'fromResponse']);
    }

    /**
     * The flows Campaign Wizard offers to the given contexts, each at its latest published version. The fallback
     * contexts are used by Campaign Wizard only when the contexts match nothing.
     *
     * @param list<string> $contexts
     * @param list<string> $fallbackContexts
     *
     * @return list<CampaignFlowDefinition>
     */
    public function available(array $contexts, array $fallbackContexts = []): array
    {
        $query = array_merge(
            array_map(static fn (string $context): string => 'contexts%5B%5D=' . rawurlencode($context), $contexts),
            array_map(static fn (string $context): string => 'fallback_contexts%5B%5D=' . rawurlencode($context), $fallbackContexts),
        );
        $request = new Request('GET', '/campaign-flows/available' . ($query === [] ? '' : '?' . implode('&', $query)));

        return $this->readResponse($request, static function (mixed $data): array {
            if (!$data instanceof \stdClass || !property_exists($data, 'campaign_flows') || !is_array($data->campaign_flows)) {
                throw new \UnexpectedValueException('Available campaign flows must be an object with a campaign_flows list.');
            }

            return array_map([CampaignFlowDefinitionFactory::class, 'fromResponse'], array_values($data->campaign_flows));
        });
    }

    public function host(): AbstractUrlOption
    {
        return $this->options->campaignWizardHost;
    }
}
