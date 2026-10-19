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

    public function host(): AbstractUrlOption
    {
        return $this->options->campaignWizardHost;
    }
}
