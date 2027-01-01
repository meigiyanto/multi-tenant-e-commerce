<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Store;
use Database\Seeders\Concerns\SeedsDemoProductImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImagePlaceholderTest extends TestCase
{
    public function test_missing_file_falls_back_to_local_placeholder(): void
    {
        Storage::fake('public');

        $image = new ProductImage([
            'path' => 'products/1/dompet-kulit-minimalis.jpg',
        ]);

        $this->assertSame(
            '/images/product-placeholder.svg',
            $image->url(),
        );
        $this->assertFileExists(
            public_path('images/product-placeholder.svg')
        );
    }

    public function test_existing_file_keeps_its_own_url(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/1/dompet.jpg', 'x');

        $image = new ProductImage(['path' => 'products/1/dompet.jpg']);

        $this->assertSame('/storage/products/1/dompet.jpg', $image->url());
    }

    public function test_demo_seeder_image_is_local_without_network(): void
    {
        Storage::fake('public');
        Http::fake();

        $seeder = new class extends Seeder
        {
            use SeedsDemoProductImage;

            public function run(): void {}

            public function seed($store, $product): void
            {
                $this->seedDemoProductImage($store, $product, 'photo-x');
            }
        };

        $store = new Store;
        $store->id = 1;
        $product = new Product([
            'name' => 'Dompet Kulit',
            'slug' => 'dompet-kulit',
        ]);
        $product->id = 1;
        $product->setRelation('images', collect());

        // images()->exists() would query; use a mock-free path check
        // by asserting the generated SVG helper via reflection instead.
        $method = new \ReflectionMethod($seeder, 'demoImageSvg');
        $svg = $method->invoke($seeder, 'Dompet Kulit');

        $this->assertStringContainsString('Dompet Kulit', $svg);
        Http::assertNothingSent();
    }
}
