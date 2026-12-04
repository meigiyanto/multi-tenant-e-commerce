<?php

namespace Tests\\Feature\\Storefront;

use App\\Models\\Customer;
use App\\Models\\Store;
use App\\Models\\Team;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Http\\UploadedFile;
use Illuminate\\Support\\Facades\\Storage;
use Tests\\TestCase;

class CustomerProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_and_avatar_upload_redirect_to_the_same_storefront_host(): void
    {
        Storage::fake('public');

        $team = Team::factory()->create();
        $store = $team->stores()->create(['name' => 'Nuvora', 'slug' => 'nuvora', 'status' => 'active']);
        $store->domains()->create([
            'domain' => 'nuvora-1.localhost',
            'type' => 'custom',
            'status' => 'active',
            'is_primary' => true,
            'verified_at' => now(),
        ]);
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Customer',
            'email' => 'customer@example.com',
            'password' => 'StrongPassword123!',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($customer, 'customer')
            ->patch('http://nuvora-1.localhost/account/profile', [
                'name' => 'Updated Customer',
                'email' => 'customer@example.com',
                'avatar' => UploadedFile::fake()->image('avatar.png'),
            ])
            ->assertRedirect('http://nuvora-1.localhost/account/profile');

        $customer->refresh();
        $this->assertSame('Updated Customer', $customer->name);
        $this->assertNotNull($customer->avatar_path);
        Storage::disk('public')->assertExists($customer->avatar_path);
    }
}
