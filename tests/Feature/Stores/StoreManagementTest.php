<?php

namespace Tests\Feature\Stores;

use App\Enums\TeamRole;
use App\Models\MerchantApplication;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_members_can_view_their_stores_page(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $team->stores()->create(['name' => 'Main Store', 'slug' => 'main-store']);

        $response = $this->actingAs($user)->get(route('teams.stores.index', $team));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('stores/index')
            ->where('team.slug', $team->slug)
            ->where('canManageStores', true)
            ->has('stores', 1)
            ->where('stores.0.name', 'Main Store'),
        );
    }

    public function test_team_owners_can_create_a_store(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        MerchantApplication::query()->create(['user_id' => $user->id, 'business_name' => 'Test Business', 'status' => 'approved']);

        config(['storefront.root_domain' => 'platform.test']);

        $response = $this->actingAs($user)->post(route('teams.stores.store', $team), [
            'name' => 'My Online Store',
            'slug' => 'my-online-store',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $response->assertRedirect(route('teams.stores.index', $team));

        $this->assertDatabaseHas('stores', [
            'team_id' => $team->id,
            'name' => 'My Online Store',
            'slug' => 'my-online-store',
            'status' => 'draft',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $store = $team->stores()->where('slug', 'my-online-store')->firstOrFail();

        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'domain' => 'my-online-store-'.$store->id.'.platform.test',
            'type' => 'subdomain',
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->assertNotNull($store->domains()->where('type', 'subdomain')->value('verified_at'));
    }

    public function test_team_members_without_update_permission_cannot_create_stores(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Member->value]);

        $response = $this->actingAs($user)->post(route('teams.stores.store', $team), [
            'name' => 'Blocked Store',
            'slug' => 'blocked-store',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('stores', ['slug' => 'blocked-store']);
    }

    public function test_users_outside_the_team_cannot_view_its_stores(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();

        $response = $this->actingAs($user)->get(route('teams.stores.index', $team));

        $response->assertForbidden();
    }

    public function test_store_slug_must_be_unique_within_the_team(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        MerchantApplication::query()->create(['user_id' => $user->id, 'business_name' => 'Test Business', 'status' => 'approved']);
        $team->stores()->create(['name' => 'Existing Store', 'slug' => 'same-slug']);

        $response = $this->actingAs($user)->from(route('teams.stores.index', $team))
            ->post(route('teams.stores.store', $team), [
                'name' => 'Duplicate Store',
                'slug' => 'same-slug',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
            ]);

        $response->assertSessionHasErrors('slug');
        $this->assertDatabaseMissing('stores', ['name' => 'Duplicate Store']);
    }

    public function test_team_members_can_view_store_details_and_domains(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Member->value]);
        $store = $team->stores()->create(['name' => 'Main Store', 'slug' => 'main-store']);
        $store->domains()->create([
            'domain' => 'shop.example.test',
            'type' => 'custom',
            'status' => 'active',
            'is_primary' => true,
            'verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('teams.stores.show', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/show')
                ->where('team.slug', $team->slug)
                ->where('store.name', 'Main Store')
                ->has('store.domains', 1)
                ->where('store.domains.0.domain', 'shop.example.test')
                ->where('canManageStore', false),
            );
    }

    public function test_store_details_uses_only_the_active_verified_platform_domain_url(): void
    {
        config(['storefront.scheme' => 'http', 'storefront.port' => '8000']);
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'Main Store', 'slug' => 'main-store']);
        $store->domains()->create([
            'domain' => 'aaa-old.localhost',
            'type' => 'subdomain',
            'status' => 'disabled',
            'is_primary' => true,
        ]);
        $store->domains()->create([
            'domain' => 'main-store-'.$store->id.'.localhost',
            'type' => 'subdomain',
            'status' => 'active',
            'is_primary' => false,
            'verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('teams.stores.show', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('store.storefront_url', 'http://main-store-'.$store->id.'.localhost:8000'),
            );
    }

    public function test_team_owners_can_view_and_update_store_settings(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create([
            'name' => 'Main Store',
            'slug' => 'main-store',
            'settings' => ['checkout' => ['guest_enabled' => true]],
        ]);

        $this->actingAs($user)
            ->get(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('stores/settings')
                ->where('store.slug', 'main-store'),
            );

        $this->actingAs($user)
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), [
                'name' => 'Updated Store',
                'slug' => 'updated-store',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
                'primary_color' => '#111111',
                'accent_color' => '#f5f5f5',
            ])
            ->assertRedirect(route('teams.stores.show', ['team' => $team, 'store' => $store]));

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'team_id' => $team->id,
            'name' => 'Updated Store',
            'slug' => 'updated-store',
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ]);

        $settings = $store->fresh()->settings;
        $this->assertTrue(data_get($settings, 'checkout.guest_enabled'));
        $this->assertSame('#111111', data_get($settings, 'storefront.primary_color'));
        $this->assertSame('#f5f5f5', data_get($settings, 'storefront.accent_color'));
    }

    public function test_team_members_without_update_permission_cannot_edit_store_settings(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Member->value]);
        $store = $team->stores()->create(['name' => 'Main Store', 'slug' => 'main-store']);

        $this->actingAs($user)
            ->get(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), [
                'name' => 'Changed Store',
                'slug' => 'changed-store',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => 'Main Store']);
    }

    public function test_store_must_belong_to_the_team_in_the_url(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $otherTeam->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $otherTeam->stores()->create(['name' => 'Other Store', 'slug' => 'other-store']);

        $this->actingAs($user)
            ->get(route('teams.stores.show', ['team' => $team, 'store' => $store]))
            ->assertNotFound();
    }

    public function test_store_slug_must_be_unique_within_the_team_when_updated(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $store = $team->stores()->create(['name' => 'First Store', 'slug' => 'first-store']);
        $team->stores()->create(['name' => 'Second Store', 'slug' => 'second-store']);

        $this->actingAs($user)
            ->from(route('teams.stores.edit', ['team' => $team, 'store' => $store]))
            ->patch(route('teams.stores.update', ['team' => $team, 'store' => $store]), [
                'name' => 'First Store',
                'slug' => 'second-store',
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
            ])
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'slug' => 'first-store']);
    }

    public function test_team_owner_can_change_store_status(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        // Activation requires a shipping origin (shipping data prerequisites).
        $store = $team->stores()->create([
            'name' => 'Draft Store',
            'slug' => 'draft-store',
            'settings' => ['shipping' => ['origin_destination_id' => 31711, 'origin_destination_name' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110']],
        ]);

        $this->actingAs($user)
            ->patch(route('teams.stores.status', ['team' => $team, 'store' => $store]), [
                'status' => 'active',
            ])
            ->assertRedirect(route('teams.stores.show', ['team' => $team, 'store' => $store]));

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'status' => 'active']);
    }

    public function test_one_team_can_create_and_activate_multiple_stores_without_custom_domains(): void
    {
        config(['storefront.root_domain' => 'platform.test']);

        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        MerchantApplication::query()->create(['user_id' => $user->id, 'business_name' => 'Test Business', 'status' => 'approved']);

        foreach (['first-shop', 'second-shop'] as $slug) {
            $this->actingAs($user)
                ->post(route('teams.stores.store', $team), [
                    'name' => ucfirst($slug),
                    'slug' => $slug,
                    'timezone' => 'Asia/Jakarta',
                    'currency' => 'IDR',
                ])
                ->assertRedirect(route('teams.stores.index', $team));

            $store = $team->stores()->where('slug', $slug)->firstOrFail();

            // Activation requires a shipping origin (shipping data prerequisites).
            $store->update(['settings' => ['shipping' => ['origin_destination_id' => 31711, 'origin_destination_name' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110']]]);

            $this->assertDatabaseHas('store_domains', [
                'store_id' => $store->id,
                'domain' => $slug.'-'.$store->id.'.platform.test',
                'type' => 'subdomain',
                'status' => 'active',
                'is_primary' => true,
            ]);

            $this->patch(route('teams.stores.status', ['team' => $team, 'store' => $store]), [
                'status' => 'active',
            ])->assertRedirect(route('teams.stores.show', ['team' => $team, 'store' => $store]));

            $this->assertDatabaseHas('stores', ['id' => $store->id, 'status' => 'active']);
            $this->assertSame(0, $store->domains()->where('type', 'custom')->count());
        }

        $this->assertSame(2, $team->stores()->count());
    }

    public function test_team_member_without_update_permission_cannot_change_store_status(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user, ['role' => TeamRole::Member->value]);
        $store = $team->stores()->create(['name' => 'Draft Store', 'slug' => 'draft-store']);

        $this->actingAs($user)
            ->patch(route('teams.stores.status', ['team' => $team, 'store' => $store]), [
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'status' => 'draft']);
    }
}
