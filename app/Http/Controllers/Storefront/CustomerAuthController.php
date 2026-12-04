<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Customer;
use App\Services\Storefront\CartSessionService;
use App\Support\Stores\StoreContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CustomerAuthController extends Controller
{
    public function showLoginPage(StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);

        return Inertia::render('storefront/account/login', [
            'store' => ['name' => $store->name],
            'status' => request()->session()->get('status'),
        ]);
    }

    public function showRegistrationPage(StoreContext $context): Response
    {
        $store = $context->store();
        abort_if($store === null, 404);

        return Inertia::render('storefront/account/register', ['store' => ['name' => $store->name]]);
    }

    public function login(Request $request, StoreContext $context, CartSessionService $cartSessions): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $email = mb_strtolower($credentials['email']);
        $customer = Customer::query()->where('store_id', $store->id)
            ->where('email', $email)->first();

        if (! $customer || ! Hash::check($credentials['password'], $customer->password)) {
            return to_route('storefront.account.login', [
                'storeSubdomain' => $request->route('storeSubdomain'),
            ])->withErrors(['email' => __('The provided credentials are incorrect.')])->onlyInput('email');
        }

        Auth::guard('customer')->login($customer, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();
        $cartConflict = $this->linkActiveCart($store->id, $cartSessions->id($request), $customer);
        $response = to_route('storefront.account.index', ['storeSubdomain' => $request->route('storeSubdomain')]);

        return $cartConflict ? $cartSessions->rotateAndAttach($response, $request) : $response;
    }

    public function register(Request $request, StoreContext $context, CartSessionService $cartSessions): RedirectResponse
    {
        $store = $context->store();
        abort_if($store === null, 404);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255',
                Rule::unique('customers', 'email')->where('store_id', $store->id)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
        ]);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        $verificationEmailSent = true;
        try {
            $customer->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            $verificationEmailSent = false;
            Log::warning('Customer verification email could not be sent during registration.', [
                'customer_id' => $customer->id,
                'store_id' => $store->id,
                'exception' => $exception->getMessage(),
            ]);
        }

        $cartConflict = $this->linkActiveCart($store->id, $cartSessions->id($request), $customer);
        $response = to_route('storefront.account.verification', ['storeSubdomain' => $request->route('storeSubdomain')])
            ->with('status', $verificationEmailSent ? 'verification-link-sent' : 'verification-email-failed');

        return $cartConflict ? $cartSessions->rotateAndAttach($response, $request) : $response;
    }

    private function linkActiveCart(int $storeId, string $sessionId, Customer $customer): bool
    {
        $cartQuery = Cart::query()->where('store_id', $storeId)
            ->where('session_id', $sessionId)->where('status', 'active');

        $hasForeignOwner = (clone $cartQuery)->whereNotNull('customer_id')
            ->where('customer_id', '!=', $customer->id)->exists();

        $cartQuery->where(function ($query) use ($customer): void {
            $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
        })->update(['customer_id' => $customer->id]);

        return $hasForeignOwner;
    }

    public function logout(Request $request, StoreContext $context, CartSessionService $cartSessions): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $response = redirect()->route('storefront.home', [
            'storeSubdomain' => $request->route('storeSubdomain'),
        ]);

        return $cartSessions->rotateAndAttach($response, $request);
    }
}
