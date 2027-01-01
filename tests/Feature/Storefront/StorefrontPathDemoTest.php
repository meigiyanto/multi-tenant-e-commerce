<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\Store;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontPathDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_path_home_shop_and_product_detail_work_without_a_store_domain(): void
    {
        Storage::fake('public');
        [$store, $product] = $this->activeStoreWithProduct(withDomain: false);
        $product->images()->create([
            'store_id' => $store->id,
            'path' => 'products/'.$store->id.'/hilang.jpg',
            'is_primary' => true,
        ]);

        $this->get('/toko/'.$store->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/index')
                ->where('store.name', $store->name)
                ->where('storefrontBasePath', '/toko/'.$store->slug)
                // Missing file still falls back to the placeholder.
                ->where('products.0.image_url', '/images/product-placeholder.svg'),
            );

        $this->get('/toko/'.$store->slug.'/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/shop')
                ->where('products.data.0.slug', $product->slug),
            );

        $this->get('/toko/'.$store->slug.'/products/'.$product->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/product')
                ->where('product.slug', $product->slug),
            );
    }

    public function test_unknown_or_inactive_store_slug_is_404(): void
    {
        $this->get('/toko/tidak-ada')->assertNotFound();
        $this->get('/toko/tidak-ada/shop')->assertNotFound();

        [$store] = $this->activeStoreWithProduct(withDomain: false);
        $store->update(['status' => 'suspended']);

        $this->get('/toko/'.$store->slug)->assertNotFound();
    }

    public function test_product_is_isolated_between_path_stores(): void
    {
        [, $product] = $this->activeStoreWithProduct(withDomain: false);
        [$otherStore] = $this->activeStoreWithProduct(withDomain: false);

        $this->get('/toko/'.$otherStore->slug.'/products/'.$product->slug)
            ->assertNotFound();
    }

    public function test_subdomain_storefront_still_works(): void
    {
        [$store, $product] = $this->activeStoreWithProduct(withDomain: true);

        $this->get('http://'.$store->slug.'.localhost/products/'.$product->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('storefront/product')
                ->where('storefrontBasePath', ''),
            );
    }

    /** @return array{Store, Product} */
    private function activeStoreWithProduct(bool $withDomain): array
    {
        $team = Team::factory()->create(['status' => 'active']);
        $store = $team->stores()->create([
            'name' => 'Path Store '.$team->id,
            'slug' => 'path-store-'.$team->id,
            'status' => 'active',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);
        if ($withDomain) {
            $store->domains()->create([
                'domain' => $store->slug.'.localhost',
                'type' => 'subdomain',
                'status' => 'active',
                'is_primary' => true,
                'verified_at' => now(),
            ]);
        }
        $product = $store->products()->create([
            'name' => 'Path Product '.$team->id,
            'slug' => 'path-product-'.$team->id,
            'status' => 'active',
            'description' => 'A path demo product.',
            'price' => 99000,
            'track_inventory' => false,
        ]);
        $product->variants()->create([
            'store_id' => $store->id,
            'name' => 'Default',
            'sku' => 'PATH-'.$team->id,
            'price' => 99000,
            'is_active' => true,
        ]);

        return [$store, $product];
    }
}
