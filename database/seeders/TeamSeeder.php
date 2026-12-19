<?php

namespace Database\Seeders;

use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Models\Team;
use App\Models\User;
use App\Services\Stores\PlatformStorefrontDomainService;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    /**
     * Seed the original demo team and five additional demo stores with test members.
     */
    public function run(PlatformStorefrontDomainService $platformDomains): void
    {
        // $owner = User::query()->where('email', 'test@example.com')->first()
        //     ?? User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);

        // $team = Team::query()->firstOrCreate(
        //     ['slug' => 'demo-commerce-team'],
        //     ['name' => 'Demo Commerce Team', 'is_personal' => false, 'status' => TeamStatus::Active->value],
        // );
        // $team->members()->syncWithoutDetaching([$owner->id => ['role' => TeamRole::Owner->value]]);

        foreach ($this->demoStores() as $demo) {
            $demoTeam = Team::query()->firstOrCreate(
                ['slug' => $demo['slug']],
                ['name' => $demo['name'], 'is_personal' => false, 'status' => TeamStatus::Active->value],
            );

            foreach ($demo['members'] as $role => [$name, $email]) {
                $user = User::query()->firstOrNew(['email' => $email]);
                if (! $user->exists) {
                    $user->forceFill([
                        'name' => $name,
                        'password' => 'DemoStore2026!',
                        'email_verified_at' => now(),
                    ]);
                }
                $user->forceFill(['current_team_id' => $demoTeam->id])->save();
                $demoTeam->members()->syncWithoutDetaching([$user->id => ['role' => $role]]);
            }

            $store = $demoTeam->stores()->firstOrCreate(
                ['slug' => $demo['store_slug']],
                [
                    'name' => $demo['name'],
                    'status' => 'draft',
                    'timezone' => 'Asia/Jakarta',
                    'currency' => 'IDR',
                    // Demo shipping origin (Gambir, Jakarta Pusat) so the
                    // seeded store can be activated and quote rates once a
                    // real RajaOngkir API key is configured. Verify or
                    // change it in store settings before real use.
                    'settings' => [
                        'shipping' => [
                            'origin_destination_id' => 31711,
                            'origin_destination_name' => 'Gambir, Jakarta Pusat, DKI Jakarta 10110',
                        ],
                    ],
                ],
            );
            if ((int) data_get($store->settings ?? [], 'shipping.origin_destination_id', 0) < 1) {
                $settings = $store->settings ?? [];
                data_set($settings, 'shipping.origin_destination_id', 31711);
                data_set($settings, 'shipping.origin_destination_name', 'Gambir, Jakarta Pusat, DKI Jakarta 10110');
                $store->update(['settings' => $settings]);
            }
            $platformDomains->ensureFor($store);
        }
    }

    /**
     * @return list<array{
     *     name: string,
     *     slug: string,
     *     store_slug: string,
     *     members: array<string, array{string, string}>
     * }>
     */
    private function demoStores(): array
    {
        return [
            ['name' => 'Nuvora', 'slug' => 'Nuvora', 'store_slug' => 'nuvora', 'members' => [
                TeamRole::Owner->value => ['Mei Giyanto', 'denmasgie0@gmail.com'],
                TeamRole::Admin->value => ['Nuvora Admin', 'admin@nuvora.test'],
                TeamRole::Member->value => ['Nuvora Member', 'member@nuvora.test'],
            ]],
            ['name' => 'BelanjaKu', 'slug' => 'belanjaku', 'store_slug' => 'belanjaku', 'members' => [
                TeamRole::Owner->value => ['BelanjaKu Owner', 'owner@belanjaku.test'],
                TeamRole::Admin->value => ['BelanjaKu Admin', 'admin@belanjaku.test'],
                TeamRole::Member->value => ['BelanjaKu Member', 'member@belanjaku.test'],
            ]],
            ['name' => 'Velora', 'slug' => 'velora', 'store_slug' => 'velora', 'members' => [
                TeamRole::Owner->value => ['Velora Owner', 'owner@velora.test'],
                TeamRole::Admin->value => ['Velora Admin', 'admin@velora.test'],
                TeamRole::Member->value => ['Velora Member', 'member@velora.test'],
            ]],
            ['name' => 'Kataloka', 'slug' => 'kataloka', 'store_slug' => 'kataloka', 'members' => [
                TeamRole::Owner->value => ['Kataloka Owner', 'owner@kataloka.test'],
                TeamRole::Admin->value => ['Kataloka Admin', 'admin@kataloka.test'],
                TeamRole::Member->value => ['Kataloka Member', 'member@kataloka.test'],
            ]],
            ['name' => 'Ravelle', 'slug' => 'ravelle', 'store_slug' => 'ravelle', 'members' => [
                TeamRole::Owner->value => ['Ravelle Owner', 'owner@ravelle.test'],
                TeamRole::Admin->value => ['Ravelle Admin', 'admin@ravelle.test'],
                TeamRole::Member->value => ['Ravelle Member', 'member@ravelle.test'],
            ]],
            ['name' => 'TokoRaya', 'slug' => 'tokoraya', 'store_slug' => 'tokoraya', 'members' => [
                TeamRole::Owner->value => ['TokoRaya Owner', 'owner@tokoraya.test'],
                TeamRole::Admin->value => ['TokoRaya Admin', 'admin@tokoraya.test'],
                TeamRole::Member->value => ['TokoRaya Member', 'member@tokoraya.test'],
            ]],
        ];
    }
}
