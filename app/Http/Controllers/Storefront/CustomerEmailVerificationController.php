<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Store;
use App\Support\Stores\StoreContext;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CustomerEmailVerificationController extends Controller
{
    public function show(Request $request, StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $request->session()->put('url.intended', url('/account'));

        return Inertia::render('storefront/account/verify-email', [
            'store' => ['name' => $store->name],
            'status' => $request->session()->get('status'),
            'email' => $request->user('customer')->email,
        ]);
    }

    public function verify(Request $request, string $storeSubdomain, string $id, string $hash): RedirectResponse
    {
        $store = $request->attributes->get('store');
        abort_unless($store instanceof Store, 404);
        abort_unless(ctype_digit($id), 404);

        $customer = Customer::query()->where('store_id', $store->id)->find($id);
        abort_if($customer === null, 404);
        abort_unless(hash_equals(sha1($customer->getEmailForVerification()), $hash), 403);

        if ($customer->markEmailAsVerified()) {
            event(new Verified($customer));
        }

        return to_route('storefront.account.login', [
            'storeSubdomain' => $storeSubdomain,
        ])->with('status', 'customer-email-verified');
    }

    public function send(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');

        if ($customer->hasVerifiedEmail()) {
            return to_route('storefront.account.index', [
                'storeSubdomain' => $request->route('storeSubdomain'),
            ]);
        }

        try {
            $customer->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::warning('Customer verification email could not be resent.', [
                'customer_id' => $customer->id,
                'store_id' => $customer->store_id,
                'exception' => $exception->getMessage(),
            ]);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('We could not send the verification email. Please try again shortly.')]);

            return back()->with('status', 'verification-email-failed');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('A new verification link has been sent to your email address.')]);

        return back()->with('status', 'verification-link-sent');
    }
}
