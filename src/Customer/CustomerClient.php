<?php

declare(strict_types=1);

namespace CCT\SDK\Customer;

use CCT\SDK\Client\AbstractServiceClient;
use CCT\SDK\Customer\Response\AgenciesResult;
use CCT\SDK\Customer\Response\ListResult;
use CCT\SDK\Infrastructure\ValueObject\AbstractUrlOption;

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

    public function host(): AbstractUrlOption
    {
        return $this->options->customerHost;
    }
}
