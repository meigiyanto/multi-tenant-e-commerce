<?php

namespace App\Services\Stores;

use App\Enums\StoreStatus;
use App\Enums\TeamStatus;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreLifecycleService
{
    public function __construct(private readonly PlatformStorefrontDomainService $platformDomains) {}

    public function transition(Store $store, StoreStatus $target): Store
    {
        return DB::transaction(function () use ($store, $target): Store {
            $lockedStore = Store::query()->with('team')->whereKey($store->getKey())->lockForUpdate()->firstOrFail();
            $current = StoreStatus::tryFrom($lockedStore->status);

            if ($current === null || ! $current->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => __('The requested Store status transition is not allowed.'),
                ]);
            }

            if ($target === StoreStatus::Active) {
                if ($lockedStore->team?->status !== TeamStatus::Active->value) {
                    throw ValidationException::withMessages([
                        'status' => __('A Store can only be activated while its Team is active.'),
                    ]);
                }

                // A store cannot start selling until its shipping origin is
                // configured; otherwise every checkout fails at the courier
                // quote. Draft/suspended stores keep full dashboard access
                // so the merchant can fix this in store settings.
                if ((int) data_get($lockedStore->settings ?? [], 'shipping.origin_destination_id', 0) < 1) {
                    throw ValidationException::withMessages([
                        'status' => __('Set the shipping origin destination in store settings before activating the store.'),
                    ]);
                }

                $this->platformDomains->ensureFor($lockedStore);
            }

            $lockedStore->status = $target->value;
            $lockedStore->save();

            return $lockedStore;
        });
    }
}
