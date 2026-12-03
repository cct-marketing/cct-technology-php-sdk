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

## Upcoming 0.2.18: customer reads and campaign flows

**Not released.** The API below describes the upcoming 0.2.18 release. Provider, authorization and
scope integration evidence is still outstanding (see "Hosts, authorization and release prerequisites").
The SDK supports PHP >= 8.1; the tests have only been exercised on PHP 8.3 and 8.4. Documentation
does not authorize release.

See [OpenAPI](openapi.yaml) for the provider wire shapes. All four operations are synchronous,
bodyless GETs; each reads current provider state. Separate calls are not an atomic snapshot and
repeated flow reads may return a newer version. No automatic retries, pagination, output cap,
product skipping or synthetic empty result after failure is introduced.

### Public methods and types

All names below are under `CCT\SDK`. Short names resolve as follows:

| Namespace | Types |
|---|---|
| `Customer` | `CustomerClient` |
| `Customer\Data` | `AgencyId`, `CustomerId`, `Name`, `LengthUnit` |
| `Customer\Response` | `AgencyCustomersResult`, `CustomerDetail`, `ExternalReferences`, `ExternalReference` |
| `CampaignFlow` | `CampaignFlowClient` |
| `CampaignFlow\Data` | `CampaignFlowId`, `Category`, `Currency` |
| `CampaignFlow\Response` | `ListResponse`, `CampaignFlowItem`, `CampaignFlowDefinition` |
| `Exception` | `NotFoundException`, `InvalidStatusCodeException`, `ApiRequestException`, `SerializationErrorException`, `ApiExceptionInterface` |

| Method | HTTP request | Return |
|---|---|---|
| `CustomerClient::agencyCustomers(AgencyId $agencyId): AgencyCustomersResult` | `/api-v2/customers/agencies/{agencyUuid}/customers` | Iterable collection of existing `Customer\Response\List\Customer` items |
| `CustomerClient::get(CustomerId $customerId): CustomerDetail` | `/api-v2/customers/view?id={customerUuid}` | Typed customer detail |
| `CampaignFlowClient::list(CustomerId $customerId): ListResponse` (existing) | `/customers/{customerUuid}/campaign-flows/products` | Existing iterable product collection |
| `CampaignFlowClient::get(CampaignFlowId $flowId): CampaignFlowDefinition` | `/campaign-flow/{flowUuid}` | Typed summary and complete decoded definition |

### Agency customers and detail

`agencyCustomers()` returns all qualifying active, UUID-bearing, non-agency children of the selected
agency, without pagination. The provider orders by name ascending, then UUID ascending for ties,
using its existing name collation; the SDK preserves received order. A known agency with no qualifying
children returns an empty collection. A deactivated agency remains addressable. The API user needs
`isCampaignWizardApi`; permitted callers are not restricted to their own linked agencies.

Existing list-customer items retain public readonly properties, **not getters**:
`$customer->id` (`CustomerId`), `$customer->name` (`Name`) and `$customer->tradingName` (`?Name`).
The wire keys `id`, `name`, `trading_name` are required; `trading_name` can explicitly be null.
It is the agency's trading name; null means the agency has no trading name.
There are no new `id()`, `name()` or `tradingName()` methods on this existing item.

`CustomerDetail` is a different type with these getters:

| Getter | Return type | Wire source |
|---|---|---|
| `id()` | `CustomerId` | `uuid` |
| `name()` | `Name` | `name` |
| `tradingName()` | `?Name` | `trading_name` |
| `agencyId()` | `?AgencyId` | `agency_uuid` |
| `externalReferences()` | `ExternalReferences` | `external_references` |
| `lengthUnit()` | `LengthUnit` | `length_unit` |
| `currency()` | `CampaignFlow\Data\Currency` | `currency` |

All these wire keys must exist. `trading_name` and `agency_uuid` are required-but-nullable, not
optional; the existing detail view returns `"CCT"` as `trading_name` when the agency has none, so it is
non-null today. `external_references` must be a list of objects, including `[]` when there are no references.
The iterable `ExternalReferences` preserves every entry, provider order and duplicates; numeric id
ascending is the provider's order, not a preferred integration. Each `ExternalReference` exposes
`id(): int`, `externalId(): string`, `externalAppId(): ?int`, `externalAppName(): ?string`.
Each wire object must contain native integer `id` and `customer_id`, string `external_id`,
integer-or-null `external_app_id` and string-or-null `external_app_name`. `customer_id` is wire-only,
with no new accessor. Integer ids have no new positive-only restriction. External ids retain exact
text, including leading zeroes; a null application name does not discard a reference.

`LengthUnit::KM = 'km'` and `LengthUnit::MI = 'mi'` are the only accepted literals. Detail currency
must be exactly three uppercase ASCII letters; the provider supplies the client's stored symbol or
agency fallback. `TYR` stays `TYR`, never `TRY`. This is syntax-only acceptance, not ISO membership,
monetary exponent/scale, catalog or FX certification. No metadata or currency conversion is added.
The shared existing `Currency` value object's maximum-length-only validation remains unchanged;
this stronger syntax rule applies only to the new customer-detail reader. Missing/malformed detail
fails rather than becoming a partial or unsupported-but-readable success. These provider additions
are view-only: campaign customer fragments and by-external-id payloads do not gain these fields.

### Product categories and upgrade compatibility

`CampaignFlowClient::list()` still returns products, not flow summaries. Each `CampaignFlowItem`
retains its constructor and public readonly `$id: CampaignFlowId`, `$name: string`, `$label: string`,
`$pricing: CampaignFlow\Data\Pricing`, `$category: Category`, `$settings: CampaignFlow\Data\Settings`
and `$periodSettings: CampaignFlow\Data\PeriodSettings`. The product name is a product key, not the
flow display name. Obtain flow name/version from `get()`.

The category-only change adds these cases without removing or changing the ten existing cases:

| Case | Backing value |
|---|---|
| `CONVERTED_SOLD` | `converted-sold` |
| `CONVERTED_BRANDING` | `converted-branding` |
| `ADVERTISE_ABROAD` | `advertise-abroad` |
| `ADS_APPROVAL` | `ads_approval` |
| `CAMPAIGN_MANAGEMENT` | `campaign_management` |
| `CLIENT_EDIT_FLOW` | `client_edit_flow` |
| `UNKNOWN` | `unknown` |

**Upgrade note:** update exhaustive `match` expressions over `Category` for these additions, including
`UNKNOWN`, before upgrading. This enum expansion does not guarantee existing exhaustive matches remain valid.

The hydrated behavior maps unknown **strings**, including empty text, to `Category::UNKNOWN`.
`$item->rawCategory(): string` retains exact wire text for known, future, empty and literal `unknown`
values, so the fallback does not erase the original category. Directly constructed legacy items derive
raw text from their enum when no wire text was recorded. No new required constructor argument or
`category()` getter is added to the existing product item.

Missing/null/non-string category remains malformed. All other product validation is unchanged:
required label/pricing/settings/period fields, pricing types (`media_spending`, `setup_fee`), native
integer prices, VAT 1–100, nested booleans and shared Currency validation remain strict. Any unreadable
product fails the whole call; there is no skip path, `skipped()` collection or partial list.

**Serialization warning:** do not call `toArray()`, `toString()`, `equals()`, `contains()` or any
serialize helper on the legacy `Customer\Response\List\Customer`, `CampaignFlow\Response\CampaignFlowItem`
or `CampaignFlow\Response\ListResponse` (or collections of them): they recurse without end at
baseline and exhaust memory. This is pre-existing and not changed here. The `toArray()`,
`toString()` / `(string)`, `equals()` and `contains()` methods of `AgencyCustomersResult` are safe, but
calling `CCT\SDK\Infrastructure\Serialization\Serializer::serialize()` (or another serialize helper) directly
on an `AgencyCustomersResult` still traverses its legacy `List\Customer` items and hits that recursion.
`ExternalReference` and `ExternalReferences` are safe with their own methods and with the Serializer.

### Complete latest flow definition

`CampaignFlowDefinition` exposes `id(): CampaignFlowId`, `name(): string`, `state(): string`,
`category(): Category`, `rawCategory(): string`, `version(): int`, `currency(): ?string`,
`raw(): array` and `toArray(): array`. Required wire keys are UUID `uuid`, string `name`,
`state` (`draft` or `published`), string `category`, native integer `version` and object `settings`
containing required `currency` (unrestricted string or explicit null). Absent currency is invalid;
this is not the customer-detail currency rule and no positive-version restriction is introduced.
Category uses the same known/unknown-string and exact raw-text rule.

The route reads the latest definition, including drafts: not a published-only or `/version/{v}`
request. Both raw accessors return the entire associative decoded JSON object array, not a
reconstruction from typed getters. Unknown keys, explicit nulls, array order, nested sections/widgets,
products/settings and decoded numeric values including floats are retained. Equality is of decoded
values, not JSON whitespace or escape spelling. No reduced widget inventory, synthetic defaults,
unit conversion, truncation or template business validation is imposed; unknown nested content is
not discarded. Returning arrays does not grant a mutable reference to stored state.

### Exceptions and old-provider overlap

For the three **new** methods only (`agencyCustomers()` and both `get()` methods):

| Received outcome | Exception |
|---|---|
| Actual HTTP 404, regardless of JSON/HTML/malformed body | `NotFoundException`, classified before reading/decoding the body |
| Any other non-200, including 204, 3xx, 400, 401, 403, 500 | `InvalidStatusCodeException` |
| Transport failure | `ApiRequestException` |
| HTTP 200 malformed JSON, missing/invalid required response fields or response-derived validation failure | `SerializationErrorException`, preserving the previous cause |

`NotFoundException` extends `ApiRequestException` and therefore implements `ApiExceptionInterface`.
No successful 204 is defined. Caller-created invalid value objects before invocation and unrelated
programming errors are outside successful-response normalization. Existing redirect behavior remains
unchanged; the SDK maps the final received status, not necessarily an intermediate redirect.

The existing product `list()`, customer `list()` and `agencies()` retain their exception behavior:
404 and other non-200 statuses still raise `InvalidStatusCodeException`, transport failures remain
`ApiRequestException`; malformed JSON still raises `\JsonException`; hydration failures raise `SerializationErrorException`.
For `CampaignFlowClient::list()`, a nested product validation failure (for example VAT outside 1–100 or an
overlong currency) surfaces as `SerializationErrorException` with
`CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException` as the root cause, not as an escaping
assertion. No claim is made that all existing SDK failures implement `ApiExceptionInterface`. Campaign Wizard error bodies are opaque;
complete provider error captures are still owed, not a new guaranteed JSON envelope.

An old provider missing the agency-customer route does **not** guarantee 404: an actual 404 maps to
`NotFoundException`, while an actual 500 maps to `InvalidStatusCodeException`. A 404 cannot distinguish
a missing route from an unknown agency. An old successful detail missing the required additions
raises `SerializationErrorException`; neither case becomes an empty list or partial detail.

### Hosts, authorization and release prerequisites

Options `customer_host` and `campaign_wizard_host` take **origins**, without `/api-v2` or any other
route prefix. Explicit non-null `campaign_wizard_host` overrides the default for **both** flow methods.
Omitted/null host uses the mode default; omitted/null mode is `Mode::SANDBOX`:

| Mode | Customer default origin | Campaign Wizard default origin |
|---|---|---|
| `Mode::LIVE` | `https://tool.cct-marketing.com` | `https://cw-api.cct.marketing` |
| `Mode::SANDBOX` (also omitted/null mode) | `https://staging.cct-marketing.com` | `https://cw-api-staging.cct.marketing` |

`Mode` is `CCT\SDK\Client\Options\Mode`. Empty-string hosts are not omission/null aliases; existing
option validation applies. No mandatory host or new option is introduced. SDK monolith requests add
one `/api-v2` prefix. OpenAPI monolith operation servers already contain that prefix, so its paths
start `/customers/...`; Campaign Wizard operations retain their own provider servers.

Requests use bearer authentication. Fresh configuration uses `cct-api`; the product-list customer
path also adds `customer_<customerUuid>`. Customer and flow-detail paths add no customer scope,
but do not promise to clear scope retained by shared middleware. SDK/integration still owes shared
versus fresh-instance scope/outcome evidence; no OAuth redesign or authorization guarantee follows.
Provider evidence for customer membership/order, protected/unchanged payloads and route/guard behavior
is separate from mocks. Remaining monolith anonymous/new-route/deployed response observations,
complete Campaign Wizard errors, target-environment reachability and authenticated SDK-token access
for both flow methods, and fresh/shared scope comparisons remain outstanding. Historical anonymous
or plain-token success is not deployed SDK authorization evidence; documentation closes none of these
obligations.

Planned rollout (not evidence that any merge, deployment or release occurred):

1. Merge the monolith provider additions and deploy them before dependent reads are enabled.
2. Merge the SDK change and publish this API/error documentation. **Both ET-7370 and ET-7371 must
   be merged before any v0.2.18 tag**, with required later Test Report and release authorization;
   both merges alone do not authorize tagging. Required verification and quality evidence must be
   completed, not inferred from this documentation.
3. Upgrade/enable the downstream consumer only after provider and SDK availability, explicit target
   configuration and authenticated product/flow release checks.

Rollback is consumer-first: disable dependent usage, return the consumer to its previous SDK, and
revert provider additions only after no enabled consumer relies on them. Never remove the provider
first while new readers remain enabled. No data migration or stored budget/reference rewrite is part
of this change. This document grants no merge, tag, publication execution or release authority.

## Development
```bash
# Create the git hooks and runs composer install
chmod +x make.sh && ./make.sh
```
