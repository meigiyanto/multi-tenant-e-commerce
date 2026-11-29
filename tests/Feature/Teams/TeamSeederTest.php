<?php

namespace Tests\Feature\Teams;

use App\Models\Team;
use App\Models\User;
use Database\Seeders\TeamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_seeder_creates_a_business_team_with_an_owner(): void
    {
        $this->seed(TeamSeeder::class);

        $owner = User::query()->where('email', 'test@example.com')->firstOrFail();
        $team = Team::query()->where('slug', 'demo-commerce-team')->firstOrFail();

        $this->assertFalse($team->is_personal);
        $this->assertTrue($team->members()->whereKey($owner->id)->exists());
        $this->assertDatabaseHas('team_members', [
            'team_id' => $team->id,
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);
    }

    public function test_team_seeder_is_safe_to_run_more_than_once(): void
    {
        $this->seed(TeamSeeder::class);
        $this->seed(TeamSeeder::class);

        $owner = User::query()->where('email', 'test@example.com')->firstOrFail();
        $team = Team::query()->where('slug', 'demo-commerce-team')->firstOrFail();

        $this->assertSame(1, Team::query()->where('slug', 'demo-commerce-team')->count());
        $this->assertSame(1, $team->memberships()->where('user_id', $owner->id)->count());
    }

    public function test_it_creates_five_demo_stores_with_fifteen_role_accounts(): void
    {
        $this->seed(TeamSeeder::class);

        $slugs = ['belanjaku', 'velora', 'kataloka', 'ravelle', 'tokoraya'];
        $this->assertSame(5, Team::query()->whereIn('slug', $slugs)->count());
        $this->assertSame(5, \App\Models\Store::query()->whereIn('slug', $slugs)->count());

        foreach ($slugs as $slug) {
            $team = Team::query()->where('slug', $slug)->firstOrFail();
            $this->assertSame(3, $team->members()->count());
            $this->assertDatabaseHas('team_members', ['team_id' => $team->id, 'role' => 'owner']);
            $this->assertDatabaseHas('team_members', ['team_id' => $team->id, 'role' => 'admin']);
            $this->assertDatabaseHas('team_members', ['team_id' => $team->id, 'role' => 'member']);
            $this->assertDatabaseHas('store_domains', ['store_id' => $team->stores()->firstOrFail()->id, 'status' => 'active']);
        }

        $this->assertSame(15, User::query()->where('email', 'like', '%@%.test')->count());
    }

    public function test_demo_team_seeder_is_idempotent(): void
    {
        $this->seed(TeamSeeder::class);
        $this->seed(TeamSeeder::class);

        $this->assertSame(5, Team::query()->whereIn('slug', ['belanjaku', 'velora', 'kataloka', 'ravelle', 'tokoraya'])->count());
        $this->assertSame(5, \App\Models\Store::query()->whereIn('slug', ['belanjaku', 'velora', 'kataloka', 'ravelle', 'tokoraya'])->count());
        $this->assertSame(15, User::query()->where('email', 'like', '%@%.test')->count());
        $this->assertSame(15, \Illuminate\Support\Facades\DB::table('team_members')
            ->whereIn('team_id', Team::query()->whereIn('slug', ['belanjaku', 'velora', 'kataloka', 'ravelle', 'tokoraya'])->select('id'))
            ->count());
    }

}
