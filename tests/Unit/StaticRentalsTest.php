<?php

declare(strict_types=1);

namespace ProxyRequest\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use ProxyRequest\ApiException;
use ProxyRequest\Client;
use ProxyRequest\Dto\CartLineRequest;
use ProxyRequest\Dto\IspCartGroupRequest;
use ProxyRequest\Dto\IspCartPurchaseRequest;
use ProxyRequest\Dto\IspCartReservation;
use ProxyRequest\Dto\IspCredentialRequest;
use ProxyRequest\Dto\LocationSelectionRequest;
use ProxyRequest\Dto\PasswordModeEnum;
use ProxyRequest\Dto\PurchaseMutationRequest;
use ProxyRequest\Dto\RenewalCheckoutRequest;
use ProxyRequest\Dto\RenewalRequestRequest;
use ProxyRequest\Dto\RenewalSelectionRequest;
use ProxyRequest\Dto\ResetPasswordRequest;
use ProxyRequest\Dto\StaticCheckoutQuoteRequest;
use ProxyRequest\Dto\StaticCheckoutRequest;
use ProxyRequest\Dto\StaticPasswordResetRequest;

final class StaticRentalsTest extends TestCase
{
    public function testExportPreservesPlainTextAndQueryParametersSyncAndAsync(): void
    {
        $text = "socks5://proxy-user:proxy-password@192.0.2.1:1080\n";
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'], $text),
            new Response(200, ['Content-Type' => 'text/plain'], ''),
        ]);
        $resource = self::client(HandlerStack::create($mock))->staticProxies();

        $response = $resource->exportUrlsWithResponse(orderId: 'rental-id', protocol: 'socks5');
        self::assertSame($text, $response->data);
        self::assertSame(200, $response->statusCode);
        self::assertSame('order_id=rental-id&protocol=socks5', $mock->getLastRequest()->getUri()->getQuery());
        self::assertStringContainsString('text/plain', $mock->getLastRequest()->getHeaderLine('Accept'));
        self::assertSame('', $resource->exportUrlsAsync()->wait());
    }

    public function testReserveRetriesWithTheSameKeyAcrossBothTransports(): void
    {
        foreach ([false, true] as $async) {
            foreach ([null, 'legacy-key'] as $legacyKey) {
                $history = [];
                $mock = new MockHandler([
                    new ConnectException('connection lost', new Request('POST', '/orders/purchase')),
                    new Response(201, ['Idempotency-Replayed' => 'true'], '{"id":"rental-1","order_id":"rental-1","status":"reserved"}'),
                ]);
                $stack = HandlerStack::create($mock);
                $stack->push(Middleware::history($history));
                $resource = self::client($stack)->orders();
                $request = new PurchaseMutationRequest(['offerId' => 'offer-1', 'idempotencyKey' => $legacyKey]);
                if ($async) {
                    $order = $resource->reserveAsync(purchaseMutationRequest: $request)->wait();
                } else {
                    $response = $resource->reserveWithResponse(purchaseMutationRequest: $request);
                    self::assertTrue($response->idempotencyReplayed());
                    $order = $response->data;
                }
                self::assertSame('rental-1', $order->getOrderId());
                self::assertCount(2, $history);
                $key = $history[0]['request']->getHeaderLine('Idempotency-Key');
                self::assertNotSame('', $key);
                self::assertSame($key, $history[1]['request']->getHeaderLine('Idempotency-Key'));
                self::assertSame((string) $history[0]['request']->getBody(), (string) $history[1]['request']->getBody());
                if (null !== $legacyKey) {
                    self::assertSame($legacyKey, $key);
                    self::assertSame($legacyKey, json_decode((string) $history[0]['request']->getBody(), true)['idempotency_key']);
                }
            }
        }
    }

    public function testLegacyResetPasswordStillAcceptsTheOrderModel(): void
    {
        $request = Client::withApiKey('key')->orders()->resetPasswordRequest(new ResetPasswordRequest(['orderId' => 'order-1']));

        self::assertSame('/api/v1/reset-password', $request->getUri()->getPath());
        self::assertSame('Static key', $request->getHeaderLine('Authorization'));
        self::assertSame(['order_id' => 'order-1'], json_decode((string) $request->getBody(), true));
    }

    public function testIspCartRetriesTheSameMultiTermReservationAndExposesConflicts(): void
    {
        $firstTerm = '00000000-0000-4000-8000-000000000001';
        $secondTerm = '00000000-0000-4000-8000-000000000002';
        $orderId = '00000000-0000-4000-8000-000000000003';
        $key = 'reserve-isp-cart';
        $line = new CartLineRequest([
            'quantity' => 2,
            'location' => new LocationSelectionRequest(['countryCode' => 'us']),
        ]);
        $request = new IspCartPurchaseRequest([
            'independentCredentials' => true,
            'groups' => [
                new IspCartGroupRequest(['termId' => $firstTerm, 'items' => [$line]]),
                new IspCartGroupRequest(['termId' => $secondTerm, 'items' => [$line]]),
            ],
            'idempotencyKey' => $key,
        ]);
        $history = [];
        $mock = new MockHandler([
            new ConnectException('connection lost', new Request('POST', '/orders/isp-cart/purchase')),
            new Response(201, ['Idempotency-Replayed' => 'true'], json_encode([
                'order_id' => $orderId,
                'reserved_until' => '2026-07-01T12:30:00Z',
                'independent_credentials' => true,
                'orders' => [[
                    'order_id' => $orderId,
                    'term_id' => $firstTerm,
                    'quantity' => 2,
                    'items' => [[
                        'quantity' => 2,
                        'location' => ['country_code' => 'us'],
                        'unit_price_cents' => 150,
                    ]],
                ]],
            ], JSON_THROW_ON_ERROR)),
            new Response(409, [], '{"code":"idempotency_conflict"}'),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $orders = self::client($stack)->orders();

        $response = $orders->reserveIspCartWithResponse($request);
        self::assertSame(201, $response->statusCode);
        self::assertTrue($response->idempotencyReplayed());
        self::assertInstanceOf(IspCartReservation::class, $response->data);
        self::assertTrue($response->data->getIndependentCredentials());
        self::assertSame($orderId, $response->data->getOrderId());
        self::assertSame('2026-07-01T12:30:00+00:00', $response->data->getReservedUntil()->format(DATE_ATOM));
        $reservedOrder = $response->data->getOrders()[0];
        self::assertSame($orderId, $reservedOrder->getOrderId());
        self::assertSame($firstTerm, $reservedOrder->getTermId());
        self::assertSame(150, $reservedOrder->getItems()[0]->getUnitPriceCents());
        self::assertSame('us', $reservedOrder->getItems()[0]->getLocation()->getCountryCode());
        self::assertCount(2, $history);

        $initial = $history[0]['request'];
        $retried = $history[1]['request'];
        self::assertSame('POST', $initial->getMethod());
        self::assertSame('/api/v1/orders/isp-cart/purchase', $initial->getUri()->getPath());
        self::assertSame($key, $initial->getHeaderLine('Idempotency-Key'));
        self::assertSame($key, $retried->getHeaderLine('Idempotency-Key'));
        self::assertSame((string) $initial->getBody(), (string) $retried->getBody());
        $body = json_decode((string) $initial->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($key, $body['idempotency_key']);
        self::assertTrue($body['independent_credentials']);
        self::assertSame([$firstTerm, $secondTerm], array_column($body['groups'], 'term_id'));
        self::assertSame(['quantity' => 2, 'location' => ['country_code' => 'us']], $body['groups'][0]['items'][0]);

        $changedRequest = clone $request;
        $changedRequest->setGroups([$request->getGroups()[0]]);
        try {
            $orders->reserveIspCartAsync($changedRequest)->wait();
            self::fail('Expected a conflict exception.');
        } catch (ApiException $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertSame('idempotency_conflict', $exception->getErrorPayload()['code']);
            self::assertSame($key, $exception->getIdempotencyKey());
        }
        self::assertCount(3, $history);
    }

    public function testCheckoutSerializesBothPasswordModesAndExternalPayment(): void
    {
        $orders = Client::withApiKey('key')->orders();

        foreach ([PasswordModeEnum::UNIQUE, PasswordModeEnum::SHARED] as $mode) {
            $request = $orders->checkoutRequest('order-1', new StaticCheckoutRequest([
                'gateway' => 'manual',
                'status' => 'paid',
                'expectedTotal' => 300,
                'passwordMode' => $mode,
            ]), idempotencyKey: 'checkout-key');
            self::assertSame('checkout-key', $request->getHeaderLine('Idempotency-Key'));
            self::assertEquals([
                'gateway' => 'manual',
                'status' => 'paid',
                'expected_total' => 300,
                'password_mode' => $mode,
            ], json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
        }

        $request = $orders->checkoutRequest('order-1', new StaticCheckoutRequest(['gateway' => 'wallet']));
        self::assertSame(['gateway' => 'wallet'], json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
        $cart = new IspCartPurchaseRequest(['groups' => [], 'idempotencyKey' => 'cart-key']);
        $request = $orders->reserveIspCartRequest($cart);
        self::assertArrayNotHasKey('independent_credentials', json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testExplicitCredentialsAreAdvertisedOnTheQuoteAndSentInCheckoutOrder(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{"total":300,"currency":"USD","groups":[],"supports_explicit_credentials":true}'),
            new Response(200, [], '{"total":300,"currency":"USD","groups":[]}'),
        ]);
        $orders = self::client(HandlerStack::create($mock))->orders();
        $quote = $orders->quoteCheckout(
            id: 'order-1',
            staticCheckoutRequest: new StaticCheckoutQuoteRequest(['gateway' => 'manual']),
        );
        self::assertTrue($quote->getSupportsExplicitCredentials());
        self::assertSame(['gateway' => 'manual'], json_decode((string) $mock->getLastRequest()->getBody(), true, flags: JSON_THROW_ON_ERROR));

        $legacy = $orders->quoteCheckoutAsync(
            id: 'order-1',
            staticCheckoutRequest: new StaticCheckoutRequest(['gateway' => 'wallet']),
        )->wait();
        self::assertNull($legacy->getSupportsExplicitCredentials());

        foreach ([PasswordModeEnum::UNIQUE, PasswordModeEnum::SHARED] as $mode) {
            $pairs = [
                ['username' => str_repeat('a', 24), 'password' => str_repeat('1', 24)],
                ['username' => str_repeat('b', 24), 'password' => str_repeat(PasswordModeEnum::SHARED === $mode ? '1' : '2', 24)],
            ];
            $checkout = new StaticCheckoutRequest([
                'gateway' => 'manual',
                'status' => 'paid',
                'expectedTotal' => $quote->getTotal(),
                'passwordMode' => $mode,
                'credentials' => array_map(static fn(array $pair): IspCredentialRequest => new IspCredentialRequest($pair), $pairs),
            ]);
            $request = $orders->checkoutRequest('order-1', $checkout, idempotencyKey: 'payment-key', impersonateUserId: 'customer-1');
            self::assertSame('payment-key', $request->getHeaderLine('Idempotency-Key'));
            self::assertSame('customer-1', $request->getHeaderLine('X-Impersonate-User'));
            self::assertSame([
                'gateway' => 'manual', 'status' => 'paid', 'expected_total' => 300,
                'password_mode' => $mode, 'credentials' => $pairs,
            ], json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
        }
    }

    public function testOptionalResetBodyPreservesPositionalArgumentsAndSupportsNamedCalls(): void
    {
        $mock = new MockHandler([
            new Response(202, [], '{"success":true,"message":"Password rotation queued."}'),
            new Response(202, [], '{"success":true,"message":"Password rotation queued."}'),
        ]);
        $orders = self::client(HandlerStack::create($mock))->orders();
        $orders->resetProxyPassword('order-1', 'fr', 'application/json', 'customer-1', 'endpoint-1', 'key-1');
        $old = $mock->getLastRequest();
        self::assertSame('', (string) $old->getBody());
        self::assertSame('endpoint_id=endpoint-1', $old->getUri()->getQuery());
        self::assertSame('key-1', $old->getHeaderLine('Idempotency-Key'));
        self::assertSame('customer-1', $old->getHeaderLine('X-Impersonate-User'));

        $body = ['password' => str_repeat('f', 24)];
        $orders->resetProxyPasswordAsync(
            'order-1',
            endpointId: 'endpoint-2',
            idempotencyKey: 'key-2',
            staticPasswordResetRequest: new StaticPasswordResetRequest($body),
        )->wait();
        $request = $mock->getLastRequest();
        self::assertSame('endpoint_id=endpoint-2', $request->getUri()->getQuery());
        self::assertSame('key-2', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame($body, json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testRenewalExposesProjectedDatesAndSerializesExternalPayment(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{"total":150,"currency":"USD","extended_until":"2026-12-31T12:00:00Z","extended_until_latest":"2027-01-01T12:00:00Z"}'),
        ]);
        $orders = self::client(HandlerStack::create($mock))->orders();
        $selection = ['termId' => 'term-1', 'endpointIds' => ['endpoint-1']];
        $quote = $orders->quoteRenewal('order-1', new RenewalSelectionRequest([
            ...$selection,
            'invoice' => new RenewalCheckoutRequest(['gateway' => 'manual']),
        ]));
        self::assertSame('2026-12-31T12:00:00+00:00', $quote->getExtendedUntil()->format(DATE_ATOM));
        self::assertSame('2027-01-01T12:00:00+00:00', $quote->getExtendedUntilLatest()->format(DATE_ATOM));

        $request = $orders->renewRequest('order-1', new RenewalRequestRequest([
            ...$selection,
            'invoice' => new RenewalCheckoutRequest(['gateway' => 'manual', 'status' => 'paid']),
            'expectedTotal' => $quote->getTotal(),
        ]), idempotencyKey: 'renewal-key');
        $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('renewal-key', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame(['gateway' => 'manual', 'status' => 'paid'], $body['invoice']);
        self::assertSame(150, $body['expected_total']);
    }

    public function testRotateAnEndpointCredentialGroupAndReadItsStatus(): void
    {
        $mock = new MockHandler([
            new Response(200, [], '{"success":true,"message":"Password reset successfully."}'),
            new Response(202, [], '{"success":true,"message":"Password rotation queued."}'),
            new Response(200, [], '{"id":"endpoint-1","password_rotation_status":"succeeded"}'),
        ]);
        $client = self::client(HandlerStack::create($mock));
        $orders = $client->orders();

        $done = $orders->resetProxyPassword('order-1', 'fr', 'application/json', 'user-1');
        self::assertTrue($done->getSuccess());
        self::assertSame('', $mock->getLastRequest()->getUri()->getQuery());
        self::assertSame('fr', $mock->getLastRequest()->getHeaderLine('Accept-Language'));
        self::assertSame('user-1', $mock->getLastRequest()->getHeaderLine('X-Impersonate-User'));

        $queued = $orders->resetProxyPasswordWithResponse('order-1', endpointId: 'endpoint-1', idempotencyKey: 'rotate-key');
        self::assertSame(202, $queued->statusCode);
        self::assertTrue($queued->data->getSuccess());
        self::assertSame('endpoint_id=endpoint-1', $mock->getLastRequest()->getUri()->getQuery());
        self::assertSame('rotate-key', $mock->getLastRequest()->getHeaderLine('Idempotency-Key'));

        $endpoint = $client->staticProxies()->getEndpointAsync('endpoint-1')->wait();
        self::assertSame('succeeded', $endpoint->getPasswordRotationStatus());
    }

    private static function client(HandlerStack $stack): Client
    {
        return Client::builder()->withApiKey('key')->withHttpClient(new GuzzleClient(['handler' => $stack]))->build();
    }
}
