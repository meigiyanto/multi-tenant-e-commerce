<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CustomerProfileUpdateRequest;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Store;
use App\Services\Shipping\ShippingQuoteService;
use App\Support\Stores\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerProfileController extends Controller
{
    public function edit(Request $request, StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');

        return Inertia::render('storefront/account/profile', [
            'store' => ['name' => $store->name],
            'profile' => $customer->only(['name', 'email']),
            'avatar_url' => $customer->avatar_path ? Storage::disk('public')->url($customer->avatar_path) : null,
            'addresses' => $customer->addresses()->orderByDesc('is_default')->orderBy('id')->get()
                ->map(fn (CustomerAddress $address): array => [
                    'id' => $address->id, 'label' => $address->label, 'type' => $address->type,
                    'recipient_name' => $address->recipient_name, 'phone' => $address->phone,
                    'address' => $address->address, 'city' => $address->city,
                    'province' => $address->province, 'postal_code' => $address->postal_code,
                    'shipping_destination_id' => $address->shipping_destination_id,
                    'shipping_destination_label' => $address->shipping_destination_label,
                    'is_default' => $address->is_default,
                ]),
        ]);
    }

    public function update(CustomerProfileUpdateRequest $request, StoreContext $context): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $validated = $request->validated();
        $emailChanged = $customer->email !== $validated['email'];
        unset($validated['current_password'], $validated['password_confirmation']);
        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }
        $avatar = $request->file('avatar');
        unset($validated['avatar']);
        $oldAvatar = $customer->avatar_path;
        if ($avatar) {
            $validated['avatar_path'] = $avatar->store('customers/avatars/'.$store->id, 'public');
        }
        $customer->fill($validated);
        if ($emailChanged) {
            $customer->email_verified_at = null;
        }
        $customer->save();
        if ($avatar && $oldAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }
        if ($emailChanged) {
            $customer->sendEmailVerificationNotification();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $emailChanged
                ? __('Profile updated. A verification link has been sent to your new email address.')
                : __('Profile updated.'),
        ]);

        // Keep the response on the exact host that received the upload/update.
        // Generating a named subdomain URL here can fall back to the store slug or APP_URL
        // in local multi-domain setups, causing Inertia to follow a cross-origin redirect.
        $destination = $emailChanged ? '/account/verify-email' : '/account/profile';

        return redirect()->to($request->getSchemeAndHttpHost().$destination);
    }

    public function storeAddress(Request $request, StoreContext $context): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['home', 'office'])],
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:2000'],
            'city' => ['required', 'string', 'max:120'],
            'province' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'shipping_destination_id' => ['nullable', 'integer', 'min:1', 'required_with:shipping_destination_label'],
            'shipping_destination_label' => ['nullable', 'string', 'max:180', 'required_with:shipping_destination_id'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $data = $this->withVerifiedDestination($data, $store);
        DB::transaction(function () use ($customer, $store, $data): void {
            $makeDefault = (bool) ($data['is_default'] ?? false) || ! $customer->addresses()->exists();
            if ($makeDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }
            $address = $customer->addresses()->create([...$data, 'store_id' => $store->id, 'is_default' => $makeDefault]);
            if ($makeDefault) {
                $this->syncLegacyCustomerAddress($customer, $address);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Address added successfully.')]);

        return back();
    }

    public function updateAddress(Request $request, StoreContext $context, string $storeSubdomain, string $address): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $record = $customer->addresses()->where('store_id', $store->id)->whereKey($address)->firstOrFail();
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['home', 'office'])],
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:2000'],
            'city' => ['required', 'string', 'max:120'],
            'province' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'shipping_destination_id' => ['nullable', 'integer', 'min:1', 'required_with:shipping_destination_label'],
            'shipping_destination_label' => ['nullable', 'string', 'max:180', 'required_with:shipping_destination_id'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $data = $this->withVerifiedDestination($data, $store);
        DB::transaction(function () use ($customer, $record, $data): void {
            $makeDefault = (bool) ($data['is_default'] ?? false) || $record->is_default;
            if ($makeDefault) {
                $customer->addresses()->where('id', '!=', $record->id)->update(['is_default' => false]);
            }
            $record->update([...$data, 'is_default' => $makeDefault]);
            if ($makeDefault) {
                $this->syncLegacyCustomerAddress($customer, $record->fresh());
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Address updated successfully.')]);

        return back();
    }

    public function setDefaultAddress(Request $request, StoreContext $context, string $storeSubdomain, string $address): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $record = $customer->addresses()->where('store_id', $store->id)->whereKey($address)->firstOrFail();
        DB::transaction(function () use ($customer, $record): void {
            $customer->addresses()->update(['is_default' => false]);
            $record->update(['is_default' => true]);
            $this->syncLegacyCustomerAddress($customer, $record);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Default shipping address updated.')]);

        return back();
    }

    /**
     * When a courier destination is supplied, replace the client-sent label
     * with the provider's canonical record so stored labels cannot be
     * forged. Addresses without a destination stay valid; checkout asks
     * for one and stores it back.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withVerifiedDestination(array $data, Store $store): array
    {
        if (empty($data['shipping_destination_id'])) {
            $data['shipping_destination_id'] = null;
            $data['shipping_destination_label'] = null;

            return $data;
        }

        $destination = app(ShippingQuoteService::class)->verifiedDestination(
            (int) $data['shipping_destination_id'],
            $data['shipping_destination_label'] ?? null,
            $store,
        );
        $data['shipping_destination_label'] = $destination['label'];
        if ($destination['city_name'] !== '') {
            $data['city'] = $destination['city_name'];
        }
        if ($destination['province_name'] !== '') {
            $data['province'] = $destination['province_name'];
        }
        if (empty($data['postal_code']) && $destination['zip_code'] !== '') {
            $data['postal_code'] = $destination['zip_code'];
        }

        return $data;
    }

    private function syncLegacyCustomerAddress(Customer $customer, CustomerAddress $address): void
    {
        // Keep legacy customer columns in sync for existing integrations and checkout fallback.
        $customer->forceFill([
            'phone' => $address->phone,
            'shipping_address' => $address->address,
            'shipping_city' => $address->city,
            'shipping_province' => $address->province,
            'shipping_postal_code' => $address->postal_code,
        ])->save();
    }

    public function destroyAddress(Request $request, StoreContext $context, string $storeSubdomain, string $address): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $customer = $request->user('customer');
        $record = $customer->addresses()->where('store_id', $store->id)->whereKey($address)->firstOrFail();
        DB::transaction(function () use ($customer, $record): void {
            $wasDefault = $record->is_default;
            $record->delete();
            if ($wasDefault) {
                $next = $customer->addresses()->orderBy('id')->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                    $this->syncLegacyCustomerAddress($customer, $next);
                } else {
                    $customer->forceFill([
                        'phone' => null,
                        'shipping_address' => null,
                        'shipping_city' => null,
                        'shipping_province' => null,
                        'shipping_postal_code' => null,
                    ])->save();
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Address deleted successfully.')]);

        return back();
    }
}
