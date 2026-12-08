<?php

declare(strict_types=1);

use Beziworld\DhlParcel\Events\ShipmentStatusChanged;
use Beziworld\DhlParcel\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function trackAndTrace(string ...$statuses): string
{
    $items = '';

    foreach ($statuses as $index => $status) {
        $items .= '<item><status>' . $status . '</status><description>Status ' . $status . '</description><terminal>Kraków</terminal><timestamp>2026-11-0' . ($index + 1) . ' 10:00:00</timestamp></item>';
    }

    return TestCase::soap('<ns1:getTrackAndTraceInfoResponse><getTrackAndTraceInfoResult><shipmentId>1</shipmentId><events>' . $items . '</events></getTrackAndTraceInfoResult></ns1:getTrackAndTraceInfoResponse>');
}

final class UndeliveredDhlShipments
{
    public function __invoke(): iterable
    {
        return collect(['S1', '', 'S1', 'S2']);
    }
}

beforeEach(function (): void {
    config()->set('dhl-parcel.retry.sleep', 1);
    config()->set('cache.default', 'array');
    Event::fake([ShipmentStatusChanged::class]);
});

it('dispatches the first sighting and then only changes', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(trackAndTrace('SORT'))
        ->push(trackAndTrace('SORT'))
        ->push(trackAndTrace('SORT', 'DOR'))]);

    $this->artisan('dhl-parcel:track', ['numbers' => ['S1']])->expectsOutputToContain('1 status change(s)')->assertSuccessful();
    $this->artisan('dhl-parcel:track', ['numbers' => ['S1']])->expectsOutputToContain('0 status change(s)')->assertSuccessful();
    $this->artisan('dhl-parcel:track', ['numbers' => ['S1'], '-v' => true])->expectsOutputToContain('S1: SORT → DOR')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'S1'
        && $event->previousStatus === null && $event->status() === 'SORT' && ! $event->isDelivered());
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === 'SORT'
        && $event->isDelivered() && $event->event->description === 'Status DOR');
});

it('skips shipments without events', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(trackAndTrace())]);

    $this->artisan('dhl-parcel:track', ['numbers' => ['S1']])->assertSuccessful();

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('tracks the numbers of the configured resolver', function (): void {
    config()->set('dhl-parcel.tracking.resolver', UndeliveredDhlShipments::class);
    Http::fake([TestCase::ENDPOINT => Http::response(trackAndTrace('LP'))]);

    $this->artisan('dhl-parcel:track')->expectsOutputToContain('Checked 2 shipment(s), 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
});

it('reports errors per number and keeps going', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('<SOAP-ENV:Fault><faultcode>101</faultcode><faultstring>Brak przesyłki</faultstring></SOAP-ENV:Fault>'), 500)
        ->push(trackAndTrace('DOR'))]);

    $this->artisan('dhl-parcel:track', ['numbers' => ['BAD', 'S2']])
        ->expectsOutputToContain('BAD: DHL24 getTrackAndTraceInfo failed: Brak przesyłki')
        ->expectsOutputToContain('1 status change(s)')
        ->assertFailed();

    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'S2');
});

it('requires numbers or a resolver', function (): void {
    $this->artisan('dhl-parcel:track')->expectsOutputToContain('dhl-parcel.tracking.resolver')->assertFailed();

    config()->set('dhl-parcel.tracking.resolver', stdClass::class);

    $this->artisan('dhl-parcel:track')->expectsOutputToContain('must be an invokable class')->assertFailed();
});

it('keeps the status for the next run when a listener fails', function (): void {
    Event::fake(['none']);
    Event::listen(ShipmentStatusChanged::class, fn() => throw new RuntimeException('listener failed'));
    Http::fake([TestCase::ENDPOINT => Http::response(trackAndTrace('DOR'))]);

    $this->artisan('dhl-parcel:track', ['numbers' => ['S1']])->expectsOutputToContain('S1: listener failed')->assertFailed();

    expect(cache()->get('dhl-parcel:tracking:S1'))->toBeNull();
});
