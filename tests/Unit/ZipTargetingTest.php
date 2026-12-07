<?php

declare(strict_types=1);

namespace ProxyRequest\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use ProxyRequest\Client;
use ProxyRequest\Dto\GenerateProxyRequest;
use ProxyRequest\Dto\ProxyGenerationTargetingRequest;

final class ZipTargetingTest extends TestCase
{
    public function testPostalLookupAndProxyGenerationPreserveLeadingZeros(): void
    {
        $packageId = '00000000-0000-4000-8000-000000000001';
        $postalId = '00000000-0000-4000-8000-000000000002';
        $postal = [
            'id' => $postalId,
            'code' => '02108',
            'country' => ['id' => 'country-1', 'code' => 'us', 'name' => 'United States'],
            'regions' => [],
            'cities' => [],
            'count' => 1,
        ];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['count' => 1, 'results' => [$postal]], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($postal, JSON_THROW_ON_ERROR)),
            new Response(201, [], '{"count":0,"proxies":[]}'),
        ]);
        $client = Client::builder()
            ->withApiKey('key')
            ->withHttpClient(new GuzzleClient(['handler' => HandlerStack::create($mock)]))
            ->build();

        $page = $client->locations()->listZipcodes(packageId: $packageId, code: '02108', countryCode: 'us');
        self::assertSame('02108', $page->getResults()[0]->getCode());
        self::assertSame('/api/v1/locations/zipcodes', $mock->getLastRequest()->getUri()->getPath());
        parse_str($mock->getLastRequest()->getUri()->getQuery(), $query);
        self::assertSame('02108', $query['code']);
        self::assertSame('us', $query['country__code']);
        self::assertSame($packageId, $query['package_id']);

        $record = $client->locations()->getZipcode($page->getResults()[0]->getId(), $packageId);
        self::assertSame('02108', $record->getCode());
        self::assertSame('/api/v1/locations/zipcodes/' . $postalId, $mock->getLastRequest()->getUri()->getPath());
        self::assertSame('package_id=' . $packageId, $mock->getLastRequest()->getUri()->getQuery());

        $client->proxies()->generate(new GenerateProxyRequest([
            'packageId' => $packageId,
            'quantity' => 1,
            'targeting' => new ProxyGenerationTargetingRequest([
                'country' => $record->getCountry()->getCode(),
                'zip' => $record->getCode(),
            ]),
        ]));
        $request = $mock->getLastRequest();
        self::assertSame('/api/v1/proxies/generate', $request->getUri()->getPath());
        $body = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['country' => 'us', 'zip' => '02108'], $body['targeting']);
        self::assertSame($packageId, $body['package_id']);
    }
}
