<?php

namespace Tests\Feature\Stores;

use App\Enums\StoreDomainStatus;
use App\Models\Team;
use App\Services\Stores\PlatformStorefrontDomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformStorefrontDomainServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_gets_one_active_verified_primary_platform_domain(): void
    {
        config([
            'storefront.root_domain' => 'localhost',
        ]);

        $store = Team::factory()->create()->stores()->create([
            'name' => 'Nuvora',
            'slug' => 'nuvora',
        ]);

        $domain = app(PlatformStorefrontDomainService::class)->ensureFor($store);

        $this->assertSame('nuvora-'.$store->id.'.localhost', $domain->domain);
        $this->assertSame('subdomain', $domain->type);
        $this->assertSame(StoreDomainStatus::Active->value, $domain->status);
        $this->assertNotNull($domain->verified_at);
        $this->assertTrue($domain->is_primary);
        $this->assertSame(1, $store->domains()->where('type', 'subdomain')->count());
    }

    public function test_ensuring_platform_domain_preserves_valid_custom_primary_and_retires_duplicate_subdomains(): void
    {
        $store = Team::factory()->create()->stores()->create([
            'name' => 'Long Name Store',
            'slug' => 'long-name-store',
        ]);
        $custom = $store->domains()->create([
            'domain' => 'shop.example.test',
            'type' => 'custom',
            'status' => StoreDomainStatus::Active->value,
            'is_primary' => true,
            'verified_at' => now(),
        ]);
        $oldPlatform = $store->domains()->create([
            'domain' => 'old-platform.localhost',
            'type' => 'subdomain',
            'status' => StoreDomainStatus::Active->value,
            'verified_at' => now(),
        ]);
        $duplicatePlatform = $store->domains()->create([
            'domain' => 'duplicate-platform.localhost',
            'type' => 'subdomain',
            'status' => StoreDomainStatus::Active->value,
            'verified_at' => now(),
        ]);

        $domain = app(PlatformStorefrontDomainService::class)->ensureFor($store);

        $this->assertSame('long-name-store-'.$store->id.'.localhost', $domain->domain);
        $this->assertFalse($domain->is_primary);
        $this->assertTrue($custom->fresh()->is_primary);
        $this->assertSame(StoreDomainStatus::Disabled->value, $duplicatePlatform->fresh()->status);
        $this->assertNull($duplicatePlatform->fresh()->verified_at);
        $this->assertSame(StoreDomainStatus::Active->value, $oldPlatform->fresh()->status);
        $this->assertSame(1, $store->domains()->where('type', 'subdomain')->where('status', 'active')->count());
    }

    public function test_generated_platform_domain_respects_dns_label_length(): void
    {
        $slug = str_repeat('a', 60);
        $store = Team::factory()->create()->stores()->create([
            'name' => 'Long Store',
            'slug' => $slug,
        ]);

        $domain = app(PlatformStorefrontDomainService::class)->ensureFor($store);

        $label = explode('.', $domain->domain)[0];

        $this->assertLessThanOrEqual(63, strlen($label));
        $this->assertLessThanOrEqual(253, strlen($domain->domain));
    }
}
