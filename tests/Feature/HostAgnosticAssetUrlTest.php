<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HostAgnosticAssetUrlTest extends TestCase
{
    public function test_product_image_url_is_relative_and_host_agnostic(): void
    {
        $url = Storage::disk('public')->url('products/1/dompet.jpg');

        $this->assertSame('/storage/products/1/dompet.jpg', $url);
        $this->assertStringNotContainsString('localhost', $url);
    }

    public function test_forwarded_https_host_is_trusted_from_loopback_proxy(): void
    {
        $response = $this->call('GET', '/', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'demo.trycloudflare.com',
        ]);

        $response->assertOk();
        $this->assertStringNotContainsString(
            'http://localhost',
            $response->getContent()
        );
    }
}
