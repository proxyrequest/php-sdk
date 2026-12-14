# StaticCheckoutQuoteRequest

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

[[Back to Model list]](../../README.md#models) [[Back to API list]](../../README.md#endpoints) [[Back to README]](../../README.md)
