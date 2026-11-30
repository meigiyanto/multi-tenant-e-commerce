<?php

namespace App\Services\Stores;

use App\Enums\StoreDomainStatus;
use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreDomainLifecycleService
{
    public function transition(StoreDomain $domain, StoreDomainStatus $target): StoreDomain
    {
        return DB::transaction(function () use ($domain, $target): StoreDomain {
            $lockedDomain = $this->lockStoreDomain($domain);
            $current = StoreDomainStatus::tryFrom($lockedDomain->status);

            if ($current === null || ! $current->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => __('The requested domain status transition is not allowed.'),
                ]);
            }

            if ($target === StoreDomainStatus::Active && $lockedDomain->verified_at === null) {
                throw ValidationException::withMessages([
                    'status' => __('A domain must be verified before it can be activated.'),
                ]);
            }

            if (in_array($target, [StoreDomainStatus::Pending, StoreDomainStatus::Disabled, StoreDomainStatus::Expired], true)) {
                $lockedDomain->verified_at = null;
                $lockedDomain->verification_token = null;
                $lockedDomain->verification_expires_at = null;
            }

            $lockedDomain->status = $target->value;
            $lockedDomain->save();
            $this->synchronizePrimaryDomain((int) $lockedDomain->store_id);

            return $lockedDomain;
        });
    }

    public function startVerification(StoreDomain $domain): StoreDomain
    {
        return DB::transaction(function () use ($domain): StoreDomain {
            $lockedDomain = StoreDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            $current = StoreDomainStatus::tryFrom($lockedDomain->status);

            if ($current === null || ! $current->canTransitionTo(StoreDomainStatus::Verifying)) {
                throw ValidationException::withMessages([
                    'status' => __('Only pending or expired domains can start verification.'),
                ]);
            }

            $lockedDomain->status = StoreDomainStatus::Verifying->value;
            $lockedDomain->verified_at = null;
            $lockedDomain->verification_token = Str::random(48);
            $lockedDomain->verification_expires_at = now()->addMinutes(
                (int) config('storefront.domain_verification_minutes', 1),
            );
            $lockedDomain->save();
            $this->synchronizePrimaryDomain((int) $lockedDomain->store_id);

            return $lockedDomain;
        });
    }

    /**
     * Expire a challenge atomically when a verification request reaches the application.
     */
    public function expireIfOverdue(StoreDomain $domain): bool
    {
        return DB::transaction(function () use ($domain): bool {
            $lockedDomain = StoreDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();

            if (
                $lockedDomain->status !== StoreDomainStatus::Verifying->value
                || $lockedDomain->verification_expires_at === null
                || $lockedDomain->verification_expires_at->isFuture()
            ) {
                return false;
            }

            $lockedDomain->status = StoreDomainStatus::Expired->value;
            $lockedDomain->verified_at = null;
            $lockedDomain->verification_token = null;
            $lockedDomain->verification_expires_at = null;
            $lockedDomain->save();
            $this->synchronizePrimaryDomain((int) $lockedDomain->store_id);

            return true;
        });
    }

    /**
     * This trusted operation must only be called after DomainOwnershipVerifier succeeds.
     */
    public function markVerified(StoreDomain $domain): StoreDomain
    {
        return DB::transaction(function () use ($domain): StoreDomain {
            $lockedDomain = StoreDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            $current = StoreDomainStatus::tryFrom($lockedDomain->status);

            if (
                $current !== StoreDomainStatus::Verifying
                || $lockedDomain->verification_token === null
                || $lockedDomain->verification_expires_at === null
                || $lockedDomain->verification_expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'status' => __('The domain verification challenge is missing or has expired. Generate a new challenge to continue.'),
                ]);
            }

            $lockedDomain->status = StoreDomainStatus::Verified->value;
            $lockedDomain->verified_at = now();
            $lockedDomain->verification_token = null;
            $lockedDomain->verification_expires_at = null;
            $lockedDomain->save();
            $this->synchronizePrimaryDomain((int) $lockedDomain->store_id);

            return $lockedDomain;
        });
    }

    /** Lock the Store before its domain so concurrent domain changes serialize safely. */
    private function lockStoreDomain(StoreDomain $domain): StoreDomain
    {
        $storeId = StoreDomain::query()->whereKey($domain->getKey())->value('store_id');
        $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();

        return StoreDomain::query()
            ->where('store_id', $store->getKey())
            ->whereKey($domain->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function synchronizePrimaryDomain(int $storeId): void
    {
        $domains = StoreDomain::query()
            ->where('store_id', $storeId)
            ->orderByRaw("CASE WHEN type = 'subdomain' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $primary = $domains->first(
            fn (StoreDomain $candidate): bool => $candidate->is_primary
                && $candidate->status === StoreDomainStatus::Active->value
                && $candidate->verified_at !== null,
        );

        $primary ??= $domains->first(
            fn (StoreDomain $candidate): bool => $candidate->status === StoreDomainStatus::Active->value
                && $candidate->verified_at !== null,
        );

        foreach ($domains as $candidate) {
            $shouldBePrimary = $primary !== null && $candidate->is($primary);

            if ($candidate->is_primary !== $shouldBePrimary) {
                $candidate->is_primary = $shouldBePrimary;
                $candidate->save();
            }
        }
    }
}
