<?php

declare(strict_types=1);

use Beziworld\DhlParcel\DhlParcelClient;
use Beziworld\DhlParcel\DhlParcelConfig;
use Beziworld\DhlParcel\Exceptions\ApiException;
use Beziworld\DhlParcel\Facades\DhlParcel;
use Beziworld\DhlParcel\Support\HttpLogger;
use Beziworld\DhlParcel\Support\RetryPolicy;
use Beziworld\DhlParcel\Testing\DhlParcelFake;
use Beziworld\DhlParcel\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('dhl-parcel.retry.sleep', 1);
});

it('retries transient failures of read-only operations', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push('Bad gateway', 502)
        ->push(TestCase::soap('<ns1:getPriceResponse><getPriceResult><price>18.5</price><fuelSurcharge>2.1</fuelSurcharge></getPriceResult></ns1:getPriceResponse>'))]);

    expect(DhlParcel::price(['service' => ['product' => 'AH']])['price'])->toBe(18.5);

    Http::assertSentCount(2);
});

it('does not retry SOAP faults', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<SOAP-ENV:Fault><faultcode>101</faultcode><faultstring>Brak przesyłki</faultstring></SOAP-ENV:Fault>'), 500)]);

    expect(fn() => DhlParcel::tracking('1'))->toThrow(ApiException::class, 'Brak przesyłki');

    Http::assertSentCount(1);
});

it('never retries operations that create, book, cancel or delete', function (string $operation): void {
    Http::fake([TestCase::ENDPOINT => Http::response('Service unavailable', 503)]);

    expect(fn() => DhlParcel::call($operation))->toThrow(ApiException::class);

    Http::assertSentCount(1);
})->with(['createShipments', 'bookCourier', 'cancelCourierBooking', 'deleteShipments']);

it('gives up after the configured attempts', function (): void {
    config()->set('dhl-parcel.retry.attempts', 2);
    Http::fake([TestCase::ENDPOINT => Http::response('Bad gateway', 502)]);

    expect(fn() => DhlParcel::label('1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('dhl-parcel.retry.attempts', 1);
    Http::fake([TestCase::ENDPOINT => Http::response('Bad gateway', 502)]);

    expect(fn() => DhlParcel::tracking('1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    expect(fn() => DhlParcel::tracking('1'))->toThrow(ApiException::class, 'Could not connect to DHL24')
        ->and($attempts)->toBe(3);
});

it('classifies transient failures', function (): void {
    $response = fn(string $body, int $status): RequestException => new RequestException(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response($status, [], $body)));

    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('', 503)))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('', 429)))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('<SOAP-ENV:Fault>x</SOAP-ENV:Fault>', 500)))->toBeFalse()
        ->and(RetryPolicy::isTransient($response('', 400)))->toBeFalse()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('dhl-parcel.log.channel', 'dhl-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'DHL24 API request'
        && $context['method'] === 'POST'
        && $context['url'] === TestCase::ENDPOINT
        && $context['status'] === 200
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'API_PASS'));
    Log::shouldReceive('channel')->with('dhl-test')->andReturn($logger);
    DhlParcel::fake();

    app()->forgetInstance(DhlParcelClient::class);
    DhlParcel::clearResolvedInstances();

    expect(DhlParcel::tracking('1')->isDelivered())->toBeTrue();
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/x?password=abc&ws=1'))
        ->toBe('https://api.test/x?password=***&ws=1');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'dhl_parcel', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['d_h_l_parcel'])->toMatchArray(['environment' => 'sandbox', 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and($about['d_h_l_parcel']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('API_PASS');
});

it('pings the API', function (): void {
    DhlParcel::fake();

    $this->artisan('dhl-parcel:ping')->expectsOutputToContain('for postal code 00-001')->assertSuccessful();

    DhlParcel::assertSent(fn(Request $request): bool => DhlParcelFake::operation($request) === 'getPostalCodeServices');
});

it('reports a failed ping', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('<SOAP-ENV:Fault><faultcode>100</faultcode><faultstring>Błędny login lub hasło</faultstring></SOAP-ENV:Fault>'), 500)]);

    $this->artisan('dhl-parcel:ping')->expectsOutputToContain('Błędny login lub hasło')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    DhlParcel::fake();

    $created = DhlParcel::createShipment(shipment('ORDER-7'));
    $orders = DhlParcel::bookCourier('2026-11-05', '10:00', '15:00', [$created->shipmentId]);

    expect($created->shipmentId)->toBe(DhlParcelFake::SHIPMENT_ID)
        ->and(DhlParcel::label($created->shipmentId)->content)->toStartWith('%PDF')
        ->and(DhlParcel::tracking($created->shipmentId)->latest()?->status)->toBe('DOR')
        ->and($orders)->toBe(['ORD-1'])
        ->and(DhlParcel::cancelCourierBooking($orders)['ORD-1']['result'])->toBeTrue()
        ->and(DhlParcel::deleteShipments([$created->shipmentId])[DhlParcelFake::SHIPMENT_ID]['result'])->toBeTrue()
        ->and(DhlParcel::servicePoints('30-001')[0]->sap)->toBe('1234567')
        ->and(DhlParcel::postalCodeServices('30-001', '2026-11-05')['exPickupFrom'])->toBe('09:00')
        ->and(DhlParcel::price([])['price'])->toBe(18.5)
        ->and(DhlParcel::call('getVersion')['getVersionResult'])->toBe('4.20.64');

    DhlParcel::assertShipmentCreated(fn(string $body): bool => str_contains($body, 'ORDER-7'));
    DhlParcel::assertLabelRequested(DhlParcelFake::SHIPMENT_ID);
    DhlParcel::assertPickupOrdered();
    DhlParcel::assertSentCount(10);
    expect(DhlParcel::recorded())->toHaveCount(10);
});

it('fakes production hosts and unknown operations', function (): void {
    config()->set('dhl-parcel.sandbox', false);
    app()->forgetInstance(DhlParcelConfig::class);
    app()->forgetInstance(DhlParcelClient::class);
    DhlParcel::clearResolvedInstances();
    DhlParcel::fake();

    expect(DhlParcel::tracking('1')->isDelivered())->toBeTrue()
        ->and(fn() => DhlParcel::call('getMyShipments'))->toThrow(ApiException::class, 'No fake response for getMyShipments');

    DhlParcel::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://dhl24.com.pl/'));
});

it('accepts response overrides', function (): void {
    DhlParcel::fake([
        'getTrackAndTraceInfo' => '<ns1:getTrackAndTraceInfoResponse><getTrackAndTraceInfoResult><shipmentId>1</shipmentId><events><item><status>SORT</status><timestamp>2026-11-03 18:00:00</timestamp></item></events></getTrackAndTraceInfoResult></ns1:getTrackAndTraceInfoResponse>',
        'getVersion' => fn(Request $request) => Http::response(TestCase::soap('<ns1:getVersionResponse><getVersionResult>9</getVersionResult></ns1:getVersionResponse>')),
    ]);

    expect(DhlParcel::tracking('1')->isDelivered())->toBeFalse()
        ->and(DhlParcel::call('getVersion')['getVersionResult'])->toBe('9');
});

it('fails assertions when nothing matches', function (): void {
    DhlParcel::fake();
    DhlParcel::assertNothingSent();
    DhlParcel::assertNotSent();

    DhlParcel::label('OTHER');

    expect(fn() => DhlParcel::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => DhlParcel::assertLabelRequested(DhlParcelFake::SHIPMENT_ID))->toThrow(AssertionFailedError::class)
        ->and(fn() => DhlParcel::assertPickupOrdered())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    DhlParcel::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    DhlParcel::assertNothingSent();
});
