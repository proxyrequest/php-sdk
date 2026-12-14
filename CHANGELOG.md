# Changelog

All notable changes follow [Keep a Changelog](https://keepachangelog.com/) and
the package uses [Semantic Versioning](https://semver.org/).

## [Unreleased]


## [4.7.0] - 2026-12-14

- Expose the optional ISP credential capability on checkout quotes. Administrators can supply a username and password for each IP when recording a paid manual checkout.
- Allow administrators to set a password for one ISP endpoint with `resetProxyPassword()`. Existing positional reset arguments and the named checkout quote argument keep their original meaning.


## [4.6.0] - 2026-12-10

- Support independently managed ISP credentials with either unique initial passwords or one shared initial password. The reservation returns the child orders and their lines.
- Support administrator checkout and renewal for payments collected externally. Renewal quotes include projected ISP expiry dates when available.
- Add an optional idempotency key for password rotation and include country codes in static connection responses.


## [4.5.0] - 2026-12-07

- Add ZIP-code lookup by package and postal targeting in proxy generation. ZIP codes remain strings to preserve leading zeros.
- Add typed static and ISP rental workflows for catalog discovery, availability, checkout, renewal, and credential management. Reserve several ISP rental terms in one cart with `orders()->reserveIspCart()` and pay with the existing checkout method.
- Refresh the public API contract and reference to cover 124 customer operations, including invoice quotes, KYC, login history, and static webhook events.
- Existing PHP positional arguments retain their positions. See [backend compatibility and MFA](docs/backend-compatibility.md) for response-model changes.
- Set the base URI to your deployment’s API URL ending in `/api/v1`. The new operations require a compatible backend.


## [4.4.2] - 2026-11-15

- Correct the independent-customer traffic guide in the README: support was documented in SDK 4.4.1 and requires the corresponding PapaProxy API update.
- Consolidate the pending documentation branch with the latest SDK main, retaining per-request reseller impersonation and all existing request and response contracts.
- Synchronize package, client and generated reference version metadata for this patch release.


## [4.4.1] - 2026-11-12

- Document administrative traffic grants and debits for independent customers through the existing add/subtract methods. This capability requires the corresponding PapaProxy API update.
- Refresh the bundled contract documentation while preserving request fields, response types and existing method signatures.
- Synchronize the SDK version and User-Agent with this patch release.

## [4.4.0] - 2026-10-08

- Add optional, per-call `impersonateUserId` to all generated resource operations. The SDK sends `X-Impersonate-User` only for that request, so one `Client` can make ordinary and impersonated calls safely.
- Keep existing positional arguments in place by appending the new argument, and validate blank impersonation IDs before sending a request.
- Add the same option to raw requests and invoice PDF downloads. Synchronize the client version and User-Agent with this release.

## [4.3.0] - 2026-10-07

- Add the optional `includeGeo` argument to `locations()->listAsns()`. Set it to `true` to request country, region, and city scopes in each ASN's `geo` list; the API returns an empty list by default.
- Expose the always-present `country_codes` summary through `LocationASNRecord::getCountryCodes()`.
- Regenerate the SDK and reference from the latest public API contract. Existing positional arguments retain their positions; pass `includeGeo` by name.

## [4.2.1] - 2026-10-05

- Allow an explicit zero invoice total for free product purchases; setting any explicit total requires superuser authorization.
- Restore PostgreSQL integer bounds and int64 formats in the bundled OpenAPI contract and regenerate the SDK.

## [4.2.0] - 2026-10-05

- Add priceTotal to invoice creation requests for an explicit final invoice total.
- Regenerate the PHP SDK from the current public API contract.

## [4.1.0] - 2026-09-25

- Add provider data balances with typed pagination, byte strings, calculation status, and checkpoint history. Access requires a superuser JWT or a superuser-owned API key.
- Add optional `include_asns` to country, region, and city methods. Request `true` to include nested ASNs; the current API returns empty nested ASN arrays by default.
- Preserve existing public methods and argument compatibility, and regenerate SDK reference documentation from the latest public API contract.

## [4.0.0] - 2026-09-22

- **Breaking:** deserialize nested response objects into the concrete DTOs used by the API contract.
- Type order packages as `PackageShort`, order ledgers as `DataLedger[]`, coupon packages and stats as `PackageShort[]` and `CouponStats`, and user coupons and currency as `CouponShort[]` and `UserCurrency`.
- Regenerate the SDK Reference from backend contract commit `a2d7245`, including expandable nested model fields.
- Start the synchronized JavaScript, Python, and PHP SDK release train at version 4.0.0.

## [3.0.0] - 2026-09-21

- Keep the client version and User-Agent synchronized with the package release.
- Install dependencies before the generated-contract CI check.

- Synchronize the public OpenAPI contract from backend commit `2c4505a`.
- Accept Unix seconds and all documented date strings while preserving existing date inputs.
- Keep the legacy logs hostname argument and existing response contracts.
- Cover feed/domains pagination, nullable feed timestamps, and UInt64 IDs with regression tests.
- **Breaking:** return every feed ID as an exact decimal string; see [migration notes](docs/analytics.md).
- Serialize analytics include_sub_users booleans as documented true/false values.

## [2.1.0] - 2026-09-17

- Add atomic per-package data reset with typed requests, response metadata, and idempotent retries.
- Refresh the public API contract and document root balances versus child allocations.

## [2.0.0] - 2026-09-16

### Changed

- Replace the incorrect webhook verifier with the actual `X-Signature`
  Base64 HMAC-SHA256 format over exact raw bytes.

- Regenerated from the public backend contract (81 operations, 130 schemas),
  excluding the two disabled sessions-management operations from the SDK.
- Added the optional `pending`/`paid` status to invoice creation requests.
- Corrected OTP login response selection, MFA bodies, nullable and variant models,
  payment fields, and forward-compatible payment gateway values.
- Unified sync/async HTTP and JSON error handling, retaining raw response metadata,
  original exceptions, and actual idempotency keys.
- Preserved unknown DTO properties and fixed default/per-request language precedence.
- Replaced fixed contract-size gates and added backend-serializer regression fixtures.

- Expanded the README with the ProxyRequest platform model and added practical
  invoice-purchase and reseller-provisioning guides.

### Added

- Automatic and explicit idempotency keys with bounded ambiguous-outcome retries.
- Response metadata variants and explicit ETag/`If-Match` optimistic concurrency support.

## [1.0.0] - 2026-08-21

### Added

- Complete typed coverage of the 82-operation ProxyRequest public API.
- Static API-key, manual Bearer token, and Telegram service authentication.
- Pagination, invoice download, normalized API errors, and webhook signature verification.
- Reproducible OpenAPI generation and PHP 8.5 quality gates.
