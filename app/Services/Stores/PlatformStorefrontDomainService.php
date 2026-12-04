<?php

namespace App\Services\Stores;

use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlatformStorefrontDomainService
{
    public function ensureFor(Store $store): StoreDomain
    {
        return DB::transaction(function () use ($store): StoreDomain {
            $lockedStore = Store::query()->whereKey($store->getKey())->lockForUpdate()->firstOrFail();
            $rootDomain = strtolower(trim((string) config('storefront.root_domain', 'localhost'), ". \t\n\r\0\x0B"));

            if (preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $rootDomain) !== 1) {
                throw ValidationException::withMessages([
                    'storefront' => __('The platform storefront root domain is not configured correctly.'),
                ]);
            }

            $storeLabel = rtrim(substr($lockedStore->slug, 0, 42), '-');
            $expectedDomain = $storeLabel.'-'.$lockedStore->getKey().'.'.$rootDomain;

            if ($storeLabel === '' || strlen($expectedDomain) > 253) {
                throw ValidationException::withMessages([
                    'storefront' => __('The generated platform storefront domain exceeds DNS length limits.'),
                ]);
            }
            $platformDomains = $lockedStore->domains()
                ->where('type', 'subdomain')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $domain = $platformDomains->firstWhere('domain', $expectedDomain) ?? $platformDomains->first();

            $domainInUse = StoreDomain::query()
                ->where('domain', $expectedDomain)
                ->where('store_id', '!=', $lockedStore->getKey())
                ->exists();

            if ($domainInUse) {
                throw ValidationException::withMessages([
                    'storefront' => __('The platform storefront domain is already assigned to another Store.'),
                ]);
            }

            if ($domain === null) {
                $domain = $lockedStore->domains()->make([
                    'domain' => $expectedDomain,
                    'type' => 'subdomain',
                    'status' => 'active',
                    'verified_at' => now(),
                ]);
            } else {
                $domain->forceFill([
                    'domain' => $expectedDomain,
                    'status' => 'active',
                    'verified_at' => $domain->verified_at ?? now(),
                    'verification_token' => null,
                    'verification_expires_at' => null,
                ]);
            }

            $domain->save();

            $otherPrimaryDomains = $lockedStore->domains()
                ->where('is_primary', true)
                ->where('id', '!=', $domain->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Preserve a valid custom primary; otherwise the platform subdomain becomes primary.
            $validPrimary = $otherPrimaryDomains->first(
                fn (StoreDomain $candidate): bool => $candidate->type === 'custom'
                    && $candidate->status === 'active'
                    && $candidate->verified_at !== null,
            );

            foreach ($otherPrimaryDomains as $candidate) {
                $candidate->is_primary = $candidate->is($validPrimary);
                $candidate->save();
            }

            $domain->is_primary = $validPrimary === null;
            $domain->save();

            // Retire duplicate platform subdomains so an old host cannot keep resolving.
            $lockedStore->domains()
                ->where('type', 'subdomain')
                ->where('id', '!=', $domain->getKey())
                ->update([
                    'status' => 'disabled',
                    'is_primary' => false,
                    'verified_at' => null,
                    'verification_token' => null,
                    'verification_expires_at' => null,
                    'updated_at' => now(),
                ]);

            return $domain->refresh();
        });
    }
}
