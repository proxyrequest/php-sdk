# StaticCheckoutRequest

## Properties

Name | Type | Description | Notes
------------ | ------------- | ------------- | -------------
**countryCode** | **string** |  | [optional]
**companyVatNumber** | **string** |  | [optional]
**companyName** | **string** |  | [optional]
**companyRegistrationNumber** | **string** |  | [optional]
**gateway** | [**\ProxyRequest\Dto\InvoiceCreateRequestGatewayEnum**](InvoiceCreateRequestGatewayEnum.md) |  |
**cryptoCurrency** | [**\ProxyRequest\Dto\CryptoCurrencyEnum**](CryptoCurrencyEnum.md) |  | [optional]
**paymentCurrency** | **string** |  | [optional]
**couponCode** | **string** |  | [optional]
**status** | [**\ProxyRequest\Dto\InvoiceCreateRequestStatusEnum**](InvoiceCreateRequestStatusEnum.md) | For payment only. Paid requires the Manual gateway and administrator authorization. * &#x60;pending&#x60; - pending * &#x60;paid&#x60; - paid | [optional]
**expectedTotal** | **int** |  | [optional]
**idempotencyKey** | **string** |  | [optional]
**passwordMode** | [**\ProxyRequest\Dto\PasswordModeEnum**](PasswordModeEnum.md) |  | [optional]
**credentials** | [**\ProxyRequest\Dto\IspCredentialRequest[]**](IspCredentialRequest.md) | Administrator API key only, for paid manual ISP checkout with independent credentials. Supply one unique username per IP in reservation orders/line order. Passwords must match password_mode. Both fields are 24 lowercase hex characters. | [optional]

[[Back to Model list]](../../README.md#models) [[Back to API list]](../../README.md#endpoints) [[Back to README]](../../README.md)
