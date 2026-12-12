<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\MerchantApplication;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $user = User::factory()->create();
        $team = $user->currentTeam;

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->activateMerchantWorkspace($user);

        $response = $this
            ->actingAs($user)
            ->get(route('dashboard'));

        $response->assertOk();
    }

    public function test_dashboard_shows_aggregated_metrics_and_stores_for_current_team(): void
    {
        $user = User::factory()->create();
        $team = $this->activateMerchantWorkspace($user);
        $firstStore = $team->stores()->create(['name' => 'Store One', 'slug' => 'store-one', 'currency' => 'IDR', 'status' => 'active']);
        $secondStore = $team->stores()->create(['name' => 'Store Two', 'slug' => 'store-two', 'currency' => 'IDR', 'status' => 'draft']);
        $otherTeam = Team::factory()->create();
        $otherStore = $otherTeam->stores()->create(['name' => 'Outside Store', 'slug' => 'outside-store', 'currency' => 'IDR']);

        foreach ([[$firstStore, 'ORD-ONE', 'paid', 'paid', '120000.00'], [$secondStore, 'ORD-TWO', 'pending', 'pending', '50000.00'], [$otherStore, 'ORD-OUTSIDE', 'paid', 'paid', '999999.00']] as [$store, $number, $status, $payment, $total]) {
            Order::query()->create([
                'store_id' => $store->id, 'order_number' => $number, 'status' => $status, 'payment_status' => $payment,
                'customer_name' => 'Customer', 'customer_email' => 'customer@example.test', 'customer_phone' => '08123456789',
                'shipping_address' => 'Jalan Merdeka 1', 'shipping_city' => 'Jakarta', 'shipping_province' => 'DKI Jakarta',
                'shipping_postal_code' => '10110', 'currency' => 'IDR', 'subtotal' => $total, 'shipping_amount' => '0.00',
                'discount_amount' => '0.00', 'total' => $total, 'placed_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('stats.total_stores', 2)
            ->where('stats.active_stores', 1)
            ->where('stats.total_orders', 2)
            ->where('stats.pending_orders', 1)
            ->where('stats.paid_orders', 1)
            ->where('stats.paid_revenue_by_currency.0.currency', 'IDR')
            ->where('stats.paid_revenue_by_currency.0.amount', '120000.00')
            ->has('stores', 2)
            ->has('recentOrders', 2)
            ->where('recentOrders.0.store_name', 'Store Two')
        );
    }

    public function test_dashboard_includes_pending_invitations_for_the_authenticated_user()
    {
        $owner = User::factory()->create(['name' => 'Taylor Otwell']);
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $this->activateMerchantWorkspace($invitedUser);
        $team = Team::factory()->create(['name' => 'Laravel Team']);

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 1)
            ->where('pendingInvitations.0.code', $invitation->code)
            ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
            ->where('pendingInvitations.0.team.name', 'Laravel Team')
            ->where('pendingInvitations.0.team.slug', $team->slug)
            ->missing('pendingInvitations.0.teamName'),
        );
    }

    public function test_dashboard_does_not_include_accepted_invitations()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $this->activateMerchantWorkspace($invitedUser);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        TeamInvitation::factory()->accepted()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );
    }

    public function test_dashboard_excludes_expired_invitations_without_deleting_them()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $this->activateMerchantWorkspace($invitedUser);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->expired()->create([
            'team_id' => $team->id,
            'email' => 'invited@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );

        $this->assertDatabaseHas('team_invitations', [
            'id' => $invitation->id,
        ]);
    }

    public function test_dashboard_does_not_include_or_delete_other_users_invitations()
    {
        $owner = User::factory()->create();
        $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
        $this->activateMerchantWorkspace($invitedUser);
        $team = Team::factory()->create();

        $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

        $invitation = TeamInvitation::factory()->expired()->create([
            'team_id' => $team->id,
            'email' => 'someone@example.com',
            'invited_by' => $owner->id,
        ]);

        $response = $this
            ->actingAs($invitedUser)
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pendingInvitations', 0),
        );

        $this->assertDatabaseHas('team_invitations', [
            'id' => $invitation->id,
        ]);
    }

    private function activateMerchantWorkspace(User $user): Team
    {
        MerchantApplication::query()->create([
            'user_id' => $user->id,
            'business_name' => 'Test Business '.$user->id,
            'status' => 'approved',
        ]);

        $team = Team::factory()->create(['name' => 'Merchant Workspace '.$user->id]);
        $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
        $user->switchTeam($team);

        return $team;
    }
}
