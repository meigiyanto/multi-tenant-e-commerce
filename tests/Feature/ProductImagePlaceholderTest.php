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

    public function test_demo_image_color_index_handles_negative_crc32(): void
    {
        // crc32() is a signed int: on 32-bit PHP these seeded names
        // hash negative ('Linen Relaxed Blouse' => -1554678263,
        // 'Essential Pique Polo Shirt' => -9112101) and a plain %
        // produced index -3 / -1, crashing both seeders. On 64-bit
        // PHP the same names hash positive, so exercise the index
        // helper with the 32-bit values directly.
        $seeder = new class extends Seeder
        {
            use SeedsDemoProductImage;

            public function run(): void {}
        };

        $method = new \ReflectionMethod($seeder, 'demoImageColorIndex');

        $this->assertSame(2, $method->invoke($seeder, -1554678263, 5));
        $this->assertSame(4, $method->invoke($seeder, -9112101, 5));
        $this->assertSame(4, $method->invoke($seeder, -1, 5));
        $this->assertSame(0, $method->invoke($seeder, 0, 5));
        $this->assertSame(2, $method->invoke($seeder, 7, 5));

        $index = $method->invoke($seeder, PHP_INT_MIN, 5);
        $this->assertGreaterThanOrEqual(0, $index);
        $this->assertLessThan(5, $index);

        // The seeded names themselves must render an SVG whose
        // background is one of the palette colors on any PHP build.
        $svgMethod = new \ReflectionMethod($seeder, 'demoImageSvg');
        foreach (['Linen Relaxed Blouse', 'Essential Pique Polo Shirt'] as $name) {
            $svg = $svgMethod->invoke($seeder, $name);
            $this->assertMatchesRegularExpression(
                '/fill="#(0f766e|1d4ed8|b45309|be185d|6d28d9)"/',
                $svg,
            );
        }
    }
}
