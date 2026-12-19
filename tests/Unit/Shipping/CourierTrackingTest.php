<?php

namespace Tests\Unit\Shipping;

use App\Services\Shipping\CourierTracking;
use PHPUnit\Framework\TestCase;

class CourierTrackingTest extends TestCase
{
    public function test_official_tracking_pages_are_returned_for_known_couriers(): void
    {
        $tracking = new CourierTracking;

        $this->assertSame('https://www.jne.co.id/id/tracking/trace', $tracking->trackingUrl('jne'));
        $this->assertSame('https://www.sicepat.com/checkAwb', $tracking->trackingUrl('sicepat'));
        $this->assertSame('https://www.jet.co.id/track', $tracking->trackingUrl('jnt'));
        $this->assertSame('https://www.posindonesia.co.id/id/tracking', $tracking->trackingUrl('pos'));
        $this->assertSame('https://www.tiki.id/id/tracking', $tracking->trackingUrl('tiki'));
        $this->assertNull($tracking->trackingUrl('other'));
        $this->assertNull($tracking->trackingUrl('unknown-courier'));
    }

    public function test_tracking_number_validation_is_lenient_but_rejects_garbage(): void
    {
        $tracking = new CourierTracking;

        $this->assertTrue($tracking->isValidTrackingNumber('jne', '123456789012345'));
        $this->assertTrue($tracking->isValidTrackingNumber('jne', 'JNE123456789'));
        $this->assertTrue($tracking->isValidTrackingNumber('sicepat', '001234567890'));
        $this->assertTrue($tracking->isValidTrackingNumber('jnt', 'JP1234567890'));
        $this->assertTrue($tracking->isValidTrackingNumber('pos', 'EE123456789ID'));
        $this->assertTrue($tracking->isValidTrackingNumber('tiki', '030123456789'));
        $this->assertTrue($tracking->isValidTrackingNumber('other', 'AWB-12345'));

        $this->assertFalse($tracking->isValidTrackingNumber('jne', 'ABC!'));
        $this->assertFalse($tracking->isValidTrackingNumber('jne', '123'));
        $this->assertFalse($tracking->isValidTrackingNumber('sicepat', ''));
        $this->assertFalse($tracking->isValidTrackingNumber('pos', 'SHORT'));
    }
}
