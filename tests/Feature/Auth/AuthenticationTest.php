<?php

namespace Tests\Feature\Auth;

use App\Enums\TeamRole;
use App\Models\PlatformAdmin;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_login_screen_includes_team_invitation_context()
    {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['name' => 'Laravel Team']);
        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this->get(route('login', ['invitation' => $invitation->code]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('teamInvitation.code', $invitation->code)
            ->where('teamInvitation.teamName', 'Laravel Team')
            ->where('teamInvitation.email', 'invited@example.com'),
        );
    }

    public function test_login_returns_user_to_the_pending_team_invitation(): void
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'admin@nuvora.test']);
        $team = Team::factory()->create(['name' => 'Nuvora']);
        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
        $invitation = TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'email' => 'admin@nuvora.test',
            'invited_by' => $owner->id,
        ]);

        $this->get(route('login', ['invitation' => $invitation->code]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('teamInvitation.email', 'admin@nuvora.test'),
            );

        $response = $this->post(route('login.store'), [
            'email' => $invitedUser->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($invitedUser);
        $response->assertRedirect(route('invitations.show', $invitation));
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $user->forceFill(['current_team_id' => null])->save();
        $team?->members()->detach($user);
        $team?->delete();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
        $freshUser = $user->fresh();

        $this->assertNull($freshUser->current_team_id);
        $this->assertCount(0, $freshUser->teams);
        $this->assertDatabaseMissing('team_members', ['user_id' => $user->id]);
    }

    public function test_authenticated_users_without_a_team_are_redirected_safely_from_login(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $user->forceFill(['current_team_id' => null])->save();
        $team?->members()->detach($user);
        $team?->delete();

        $response = $this->actingAs($user)->get(route('login'));

        $response->assertRedirect(route('home'));
    }

    public function test_authenticated_platform_admins_are_redirected_from_customer_login(): void
    {
        $user = User::factory()->create();
        PlatformAdmin::query()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('login'));

        $response->assertRedirect(route('platform.admin.teams.index'));
    }

    public function test_passkey_login_response_redirects_to_home_without_a_team(): void
    {
        $user = User::factory()->create();

        $request = Request::create(route('login', absolute: false), 'GET', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $request->setLaravelSession($this->app['session.store']);
        $request->setUserResolver(fn () => $user);

        $jsonResponse = app(PasskeyLoginResponse::class)->toResponse($request);

        $this->assertSame(
            route('home'),
            $jsonResponse->getData()->redirect,
        );
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        if (! Features::canManageTwoFactorAuthentication()) {
            $this->markTestSkipped('Two-factor authentication is not enabled.');
        }

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $this->assertGuest();
        $response->assertRedirect(route('home'));
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    public function test_platform_login_screen_is_separate_from_customer_login(): void
    {
        $response = $this->get(route('platform.login'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/platform-login')
            ->where('canResetPassword', Features::enabled(Features::resetPasswords())),
        );
    }

    public function test_customer_login_clears_stale_platform_login_intent(): void
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $this->get(route('platform.login'));
        $this->get(route('login'));

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', ['current_team' => $team->slug]));
    }

    public function test_non_platform_users_cannot_sign_in_through_platform_login(): void
    {
        $user = User::factory()->create();
        $this->get(route('platform.login'));

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('platform.login'));
        $response->assertSessionHasErrors('email');
    }

    public function test_platform_admins_are_redirected_to_platform_management_after_login(): void
    {
        $user = User::factory()->create();
        PlatformAdmin::query()->create(['user_id' => $user->id]);
        $this->get(route('platform.login'));

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('platform.admin.teams.index'));
    }

    public function test_platform_admins_cannot_use_the_customer_login_page(): void
    {
        $user = User::factory()->create();
        PlatformAdmin::query()->create(['user_id' => $user->id]);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('platform.login'));
        $response->assertSessionHasErrors('email');
    }
}
