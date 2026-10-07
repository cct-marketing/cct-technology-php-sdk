# CCT Technology SDK

The PHP SDK allows for seamless interaction with the CCT Technology API, providing a convenient and efficient way to access its features and functionality.

## Installation

```bash
composer require cct-marketing/cct-technology-php-sdk
```

## Requirements
To utilize the API, you will require both a Client ID and Client Secret key. Kindly request them from your designated CCT contact.
In addition to obtaining a client ID and secret key, ensure that you meet the following minimum requirements:

- PHP version 8.1 or higher
- Composer installed on your system.

## How to use
For guidance on how to use the API, review the examples provided in the [examples](examples)  folder. 
For more comprehensive information, please visit the documentation at https://cct-technology.slite.com/app/docs/7COnxb4Dl7Y6kq

## Listing agencies
`customerClient()->agencies()` returns every active agency (`GET /api-v2/customers/agencies`) as an
`AgenciesResult` collection of `AgencySummary` items, in the order the API returns them. Each item has
`id` (`?AgencyId`, null when the agency has no uuid), `name` (`Name`) and `tradingName` (`?Name`).
The API user needs the `isCampaignWizardApi` permission. Failures raise the same exceptions as `list()`:
`InvalidStatusCodeException` for any non-200 status (403 without the permission, 400, 500), the
`ApiRequestException` family for a transport failure, `SerializationErrorException` for an item that does not fit
(a non-UUID id or a null name), and a `TypeError` for a 200 body of `null`.

## Development
```bash
# Create the git hooks and runs composer install
chmod +x make.sh && ./make.sh
```
