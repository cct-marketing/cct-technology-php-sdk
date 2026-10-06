<?php

declare(strict_types=1);

namespace CCT\SDK\Examples\Customers;

require __DIR__ . '/../../vendor/autoload.php';

use CCT\SDK\Client\ClientFactory;
use CCT\SDK\Customer\Response\Agencies\AgencySummary;
use CCT\SDK\Examples\OptionsForExamples;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

$option = OptionsForExamples::create();

$cache = new ArrayAdapter();

$client = ClientFactory::create($option, $cache);

try {
    $agencies = $client->customerClient()->agencies();
} catch (IdentityProviderException $e) {
    printf('Auth error: %s', $e->getMessage());
    exit(1);
}

/** @var AgencySummary $agency */
foreach ($agencies as $agency) {
    printf(
        'Agency "%s" with id "%s", trading name "%s"%s',
        $agency->name->toString(),
        $agency->id?->toString() ?? '(none)',
        $agency->tradingName?->toString() ?? '(none)',
        PHP_EOL
    );
}
