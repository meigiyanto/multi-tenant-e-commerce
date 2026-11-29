<?php

namespace Tests\Feature\Stores;

use App\Models\Inventory;
use App\Models\Team;
use Database\Seeders\NuvoraCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NuvoraCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_ten_categories_and_fifty_store_scoped_products_with_metadata_and_stock(): void
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create([
            'name' => 'Nuvora',
            'slug' => 'nuvora-1',
            'status' => 'draft',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        app(NuvoraCatalogSeeder::class)->run();

        $this->assertDatabaseCount('categories', 10);
        $this->assertDatabaseCount('products', 50);
        $this->assertDatabaseCount('product_variants', 50);
        $this->assertDatabaseCount('inventories', 50);
        $this->assertDatabaseHas('categories', ['store_id' => $store->id, 'slug' => 'fashion-pria']);
        $this->assertDatabaseHas('categories', ['store_id' => $store->id, 'slug' => 'aksesori-lifestyle']);
        $this->assertDatabaseHas('products', [
            'store_id' => $store->id,
            'slug' => 'kaos-basic-premium',
            'price' => 89000,
            'weight_grams' => 220,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'store_id' => $store->id,
            'sku' => 'FPR-001',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'store_id' => $store->id,
            'reference' => 'nuvora-demo-catalog-seeder',
            'type' => 'initial',
        ]);
    }

    public function test_it_is_idempotent_and_preserves_existing_stock(): void
    {
        $team = Team::factory()->create();
        $store = $team->stores()->create([
            'name' => 'Nuvora',
            'slug' => 'nuvora-1',
            'status' => 'draft',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $seeder = app(NuvoraCatalogSeeder::class);
        $seeder->run();
        $inventory = Inventory::query()->where('store_id', $store->id)->firstOrFail();
        $inventory->update(['quantity' => 3]);
        $seeder->run();

        $this->assertDatabaseCount('categories', 10);
        $this->assertDatabaseCount('products', 50);
        $this->assertDatabaseCount('product_variants', 50);
        $this->assertDatabaseCount('inventories', 50);
        $this->assertSame(3, (int) $inventory->fresh()->quantity);
    }
}
