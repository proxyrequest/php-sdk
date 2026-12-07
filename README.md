# ProxyRequest PHP SDK

[![Packagist Version](https://img.shields.io/packagist/v/proxyrequest/php-sdk.svg)](https://packagist.org/packages/proxyrequest/php-sdk)
[![CI](https://github.com/proxyrequest/php-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/proxyrequest/php-sdk/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/php-v/proxyrequest/php-sdk.svg)](https://packagist.org/packages/proxyrequest/php-sdk)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Official PHP 8.5 client for the [ProxyRequest public API](https://proxyrequest.com/docs/).
The package covers 81 supported operations from the current OpenAPI
contract, including users, orders, proxy generation, analytics, invoices,
packages, locations, webhooks, API keys, and Telegram integration.

See [analytics formats and compatibility](docs/analytics.md) for Unix timestamps,
reporting windows, and feed identifiers.

## What is ProxyRequest?

ProxyRequest is a white-label proxy platform for operators and resellers that
already have upstream proxy supply. It provides the product and control layer
needed to turn that supply into a customer-facing service:

- managed HTTP, HTTPS, SOCKS5, and SOCKS5h gateways;
- packages, users, orders, proxy credentials, limits, and byte accounting;
- geographic and network targeting, sticky sessions, and multi-provider routing;
- customer and reseller dashboards, invoices, coupons, and payment flows;
- analytics, signed webhooks, API keys, and operational reporting.

You can use the complete managed backend and customer dashboard, or keep your
own frontend, identity, and billing while ProxyRequest handles provisioning,
routing, accounting, and analytics headlessly. You retain your brand, pricing,
customer relationships, and upstream provider contracts.

ProxyRequest is not an upstream bandwidth plan. Provider traffic and contracts
remain separate from the platform subscription. See the
[platform overview](https://proxyrequest.com/docs/) for the complete operating
boundary.

## How this SDK fits

The REST API is the control plane around proxy traffic. This SDK provisions
resources and reads their state; customer proxy requests go to the managed
gateway servers instead of passing through the SDK or REST API.

```text
Your PHP backend ── HTTPS/JSON ──> ProxyRequest API
Customer traffic ── HTTP/SOCKS ──> Managed gateways ──> Destination
```

Keep the credentials for those paths separate: API keys belong only in trusted
backend code, while generated proxy usernames and passwords are supplied only
to the customer or workload that connects to a gateway.

The most important resource relationships are:

```text
Customer purchase:
Package -> Invoice -> Paid invoice -> Order / data ledger -> Proxy credentials

Reseller provisioning:
Eligible root order -> Sub-user + child allocation -> Proxy credentials
```

Invoices describe commercial state. Orders and data ledgers describe service
entitlement. Creating an invoice or returning from checkout is therefore not
proof that proxy access is active.

## Choose an integration path

| Scenario | Use this path |
| --- | --- |
| Built-in customer checkout | Select a package, create an invoice, obtain its payment link, confirm payment and entitlement, then generate proxy credentials. |
| Reseller-managed customer | Create a sub-user, assign a package and byte limit from an eligible root order, then generate credentials for that user. |
| Existing headless platform | Keep your own customer and billing records, persist mappings to ProxyRequest users/packages/orders, and provision through the API. |

For complete PHP examples, see [purchase a package with an invoice](docs/Guides/PurchaseFlow.md)
and [provision a reseller customer](docs/Guides/ResellerProvisioning.md).

## Installation

```bash
composer require proxyrequest/php-sdk
```

The SDK requires 64-bit PHP 8.5 or newer. It includes Guzzle as the ready-to-use
HTTP transport.

## Quick start

```php
<?php

require __DIR__.'/vendor/autoload.php';

use ProxyRequest\Client;
use ProxyRequest\Dto\UserCreateRequest;

$client = Client::withApiKey($_ENV['PROXYREQUEST_API_KEY']);

$profile = $client->profile()->get();

$user = $client->users()->create(new UserCreateRequest([
    'username' => 'customer-reference',
    'password' => bin2hex(random_bytes(32)),
]));

echo $user->getId();
```

Static API keys are sent as `Authorization: Static YOUR_API_KEY`. Never expose
them to browser code.

## Common workflows

- [Use and renew static proxy rentals](docs/Guides/StaticRentals.md) covers ISP/DC connections, reservation, checkout, fulfillment, and retries.
- [Purchase a package with an invoice](docs/Guides/PurchaseFlow.md) explains
  package selection, coupon previews, checkout, payment confirmation,
  entitlement checks, and credential generation.
- [Provision a reseller customer](docs/Guides/ResellerProvisioning.md) explains
  sub-user creation, direct allocation, root-versus-child accounting, and
  credential generation when your application owns the billing flow.

## Resource API

`Client` exposes 124 operations across 20 API groups. The pinned public schema
also lists the disabled `sessions_list` and `sessions_destroy` operations.
Sticky session options are available in proxy generation.

See [backend compatibility and MFA](docs/backend-compatibility.md) for updated
login examples and response-model migration notes.

```php
$client->authorization();
$client->users();
$client->profile();
$client->orders();
$client->staticProxies();
$client->providers();
$client->proxies();
$client->analytics();
$client->invoices();
$client->coupons();
$client->rewards();
$client->affiliates();
$client->packages();
$client->locations();
$client->apiKeys();
$client->webhooks();
$client->telegram();
$client->settings();
$client->news();
$client->kyc();
```

All operation parameters and return types are documented in the generated
[API resource reference](docs/Api/) and [DTO model reference](docs/Model/).
IDs are opaque strings and byte amounts follow the schema: provider balances use decimal strings; other byte amounts use 64-bit integers.

## ZIP code targeting

Both ZIP lookup methods require the package ID. Use the returned ZIP record
ID for detail lookups, and keep postal codes as strings to preserve leading
zeros. Proxy generation requires a concrete country when targeting a ZIP code.

```php
$zipCodes = $client->locations()->listZipcodes(
    packageId: $packageId,
    code: '02108',
    countryCode: 'us',
);

foreach ($zipCodes->getResults() as $zipCode) {
    $postal = $client->locations()->getZipcode($zipCode->getId(), $packageId);
    $proxies = $client->proxies()->generate(new \ProxyRequest\Dto\GenerateProxyRequest([
        'packageId' => $packageId,
        'quantity' => 1,
        'targeting' => new \ProxyRequest\Dto\ProxyGenerationTargetingRequest([
            'country' => $postal->getCountry()->getCode(),
            'zip' => $postal->getCode(),
        ]),
    ]));
    break;
}
```

## Automatic retries and optimistic concurrency

The SDK automatically protects supported writes during up to three total
attempts after a network failure, or after `409 Conflict` with a numeric
`Retry-After` of at most five seconds. Other HTTP errors are returned
immediately. This protection applies inside one running call. If the process
stops before saving the result, inspect the affected resource before submitting
another write:

```php
$response = $client->webhooks()->createWithResponse(
    new \ProxyRequest\Dto\WebhookCreateRequest([
        'type' => \ProxyRequest\Dto\WebhookScopeEnum::USER,
        'endpoint' => 'https://example.com/webhook',
    ]),
);

echo $response->data->getEndpoint();
var_dump($response->etag());
```

Every generated method has a `WithResponse` variant exposing `data`,
`statusCode`, `headers`, and `etag()`.

Operations that declare `If-Match` accept the latest strong ETag. A stale value
throws `ApiException` with `ErrorKind::Precondition` and exposes the current
server value through `getCurrentEtag()`. ETags are explicit response metadata
and are not cached by the SDK.

## Pagination

List endpoints return their typed OpenAPI page model. Use `paginate()` when all
pages should be followed lazily:

```php
$users = $client->paginate(
    fn (int $limit, int $offset) => $client->users()->list(
        limit: $limit,
        offset: $offset,
    ),
    limit: 100,
);

foreach ($users as $user) {
    echo $user->getUsername(), PHP_EOL;
}
```

## Errors

HTTP failures throw `ProxyRequest\ApiException`. The original body and headers
remain available, together with normalized helpers:

```php
use ProxyRequest\ApiException;
use ProxyRequest\Exception\ErrorKind;

try {
    $client->profile()->get();
} catch (ApiException $error) {
    if (ErrorKind::Authentication === $error->getErrorKind()) {
        // Replace the invalid API key or token.
    }

    $requestId = $error->getRequestId();
    $fieldErrors = $error->getFieldErrors();
}
```

Supported writes receive bounded automatic retries for transient failures.
JWTs are never refreshed automatically; applications may call
`$client->authorization()->refresh(...)` explicitly. A manual access token can
be configured with `Client::withBearerToken()`.

## Configuration and custom deployments

```php
$client = Client::builder()
    ->withApiKey($_ENV['PROXYREQUEST_API_KEY'])
    ->withBaseUri('https://customer-api.example/api/v1')
    ->withLanguage('uk')
    ->withTimeout(20, connectTimeout: 5)
    ->build();
```

An existing `GuzzleHttp\ClientInterface` can be supplied through
`withHttpClient()`. The generated resource layer forces `http_errors=true` so
documented 4xx responses follow the same exception contract with every client.

## Per-call reseller impersonation

Use the same client for ordinary and reseller-scoped calls. Pass the optional
`impersonateUserId` only to the call that needs it; the header is not stored on
the client or carried into later requests.

```php
$child = $client->users()->get($childId, impersonateUserId: $resellerId);
$admin = $client->users()->get($adminId);
```

The API key must have permission to impersonate the selected reseller.

## Invoice downloads

```php
$pdf = $client->downloadInvoicePdf($invoiceId);
$pdf->saveTo(__DIR__.'/'.$pdf->filename);
```

## Webhook verification

Verify the exact raw request body before decoding it:

```php
use ProxyRequest\Webhook\WebhookVerifier;

$payload = WebhookVerifier::decodeVerifiedJson(
    $rawBody,
    $_SERVER['HTTP_X_SIGNATURE'] ?? '',
    $_ENV['PROXYREQUEST_WEBHOOK_SECRET'],
);
```

Deliveries use standard padded Base64 HMAC-SHA256 over the raw body, without a signed timestamp. Verification accepts only this current format. It authenticates the body, but does not prevent replay: deduplicate usage events in your application. These helpers require SDK 2.0.0 or newer; version 1.0.0 does not support the current delivery format. `WebhookVerifier::SIGNATURE_HEADER` is `X-Signature`.

## Platform documentation

- [Platform documentation](https://proxyrequest.com/docs/): capabilities,
  responsibility boundaries, deployment modes, and starting points.
- [Integration overview](https://proxyrequest.com/docs/integration/overview/):
  control-plane boundary and common API flows.
- [API fundamentals](https://proxyrequest.com/docs/integration/api-fundamentals/)
  and [API resource map](https://proxyrequest.com/docs/integration/api-resource-map/):
  authentication, errors, pagination, and resource relationships.
- [Billing and growth](https://proxyrequest.com/docs/integration/billing-and-growth/):
  invoices, payment links, coupons, and entitlement reconciliation.
- [Reseller workflow](https://proxyrequest.com/docs/integration/reseller-workflow/)
  and [users and data](https://proxyrequest.com/docs/integration/users-and-data/):
  sub-user provisioning and safe byte allocation.
- [Catalog and proxy generation](https://proxyrequest.com/docs/integration/catalog-and-proxies/):
  packages, orders, locations, and credentials.
- [Webhooks](https://proxyrequest.com/docs/integration/webhooks/) and
  [usage accounting](https://proxyrequest.com/docs/proxy/usage-accounting/):
  event handling, root ledgers, child limits, and reconciliation.
- [API Reference](https://proxyrequest.com/docs/api/): exact endpoints,
  request schemas, responses, and examples.

## Development

```bash
composer install
make quality
make generate-check
```

The vendored schema is pinned in `openapi/source.json`. To synchronize a newer
canonical schema, run `make sync-openapi SOURCE=/path/to/openapi.yml`. The sync
command records the upstream Git commit automatically. Then run `make generate`
and review the public API diff.

## License

MIT

## Reset remaining data (SDK 2.1.0+)

```php
use ProxyRequest\Dto\ResetDataRequest;

$order = $client->users()->resetData(
    $userId,
    new ResetDataRequest(['packageId' => $packageId]),
    $resetOperationId,
);
```

Send only `package_id`, without `data`. A system administrator can reset any user; other accounts can reset only their direct children. The server atomically clears positive, zero, or negative remaining data for a finite package and returns the updated order. Unlimited packages are rejected. Root orders lose their remaining ledger balances; child orders lose their remaining quota without changing the parent pool. Usage history and invoices are preserved.

Persist one operation ID and reuse it when retrying the same reset, including after a process restart. This prevents a repeated request from clearing a later top-up. Use subtraction when an explicit amount should be removed from a child quota. The backend must support the reset endpoint before calling it.

Version 2.1 retains legacy user and invoice models from 2.0 for compatibility with older deployments. These compatibility types do not change the current public API contract.

## Provider data balances

Available since 4.1.0. Authenticate with a superuser JWT or an API key owned by an active superuser.

```php
$page = $client->providers()->listDataBalances(limit: 20);
foreach ($page->getResults() as $balance) {
    echo $balance->getProviderName(), ": ", $balance->getRemainingBytes() ?? "unavailable", PHP_EOL;
}
```

Provider byte amounts are exact decimal **strings**, including history entries; calculated usage and remaining amounts can be `null`. The response includes observation and calculation times, freshness, errors, and recent checkpoint history. History is limited by the server's `PROVIDER_DATA_BALANCE_HISTORY_LIMIT` setting (default 10). Standard pagination applies to providers.

Country, region, and city methods also support `includeAsns`. Set it to `true` to populate nested ASN arrays; omitted or false uses the API's empty-array default. Existing PHP positional arguments retain their positions; use the new option by name.

`$client->locations()->listAsns(packageId: $packageId, includeGeo: true)` includes country, region, and city scopes in each ASN's `geo` list. Without `includeGeo`, `geo` is empty; `getCountryCodes()` still returns the available country codes. Existing positional arguments retain their positions.

## Local independent-customer traffic extension

See [independent customer traffic](docs/independent-customer-traffic.md) for the additive backend behavior of existing data methods. SDK 4.4.1 and later document this capability; it requires the corresponding PapaProxy API update.
