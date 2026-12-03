<?php

declare(strict_types=1);

namespace CCT\SDK\Customer;

use CCT\SDK\Client\AbstractServiceClient;
use CCT\SDK\Customer\Data\AgencyId;
use CCT\SDK\Customer\Data\CustomerId;
use CCT\SDK\Customer\Response\AgenciesResult;
use CCT\SDK\Customer\Response\AgencyCustomersResult;
use CCT\SDK\Customer\Response\CustomerDetail;
use CCT\SDK\Customer\Response\CustomerResponseFactory;
use CCT\SDK\Customer\Response\ListResult;
use CCT\SDK\Infrastructure\ValueObject\AbstractUrlOption;
use GuzzleHttp\Psr7\Request;

final class CustomerClient extends AbstractServiceClient
{
    public function list(): ListResult
    {
        $data = $this->listResources('/api-v2/customers');

        return ListResult::fromArray($data);
    }

    /**
     * Every active agency, in the order the API returns them: GET /api-v2/customers/agencies.
     */
    public function agencies(): AgenciesResult
    {
        $data = $this->listResources('/api-v2/customers/agencies');

        return AgenciesResult::fromArray($data);
    }

    public function agencyCustomers(AgencyId $agencyId): AgencyCustomersResult
    {
        $request = new Request('GET', '/api-v2/customers/agencies/' . $agencyId->toString() . '/customers');

        return $this->readResponse($request, [CustomerResponseFactory::class, 'agencyCustomers']);
    }

    public function get(CustomerId $customerId): CustomerDetail
    {
        $request = new Request('GET', '/api-v2/customers/view?id=' . $customerId->toString());

        return $this->readResponse($request, [CustomerResponseFactory::class, 'customerDetail']);
    }

    public function host(): AbstractUrlOption
    {
        return $this->options->customerHost;
    }
}
