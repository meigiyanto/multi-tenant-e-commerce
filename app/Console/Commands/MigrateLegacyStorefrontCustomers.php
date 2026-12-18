<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MigrateLegacyStorefrontCustomers extends Command
{
    protected $signature = 'customers:migrate-legacy {--apply : Apply safe mappings instead of showing a dry-run report}';

    protected $description = 'Map eligible legacy user ownership to store-scoped customers without changing legacy users or foreign keys.';

    public function handle(): int
    {
        foreach (['users', 'customers', 'orders', 'carts', 'team_members', 'platform_admins'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->error("Required table [{$table}] does not exist.");

                return self::FAILURE;
            }
        }

        foreach ([['orders', 'user_id'], ['orders', 'customer_id'], ['carts', 'user_id'], ['carts', 'customer_id']] as [$table, $column]) {
            if (! Schema::hasColumn($table, $column)) {
                $this->error("Required column [{$table}.{$column}] does not exist.");

                return self::FAILURE;
            }
        }

        $userColumns = ['id', 'name', 'email', 'password', 'email_verified_at'];
        $customerColumns = ['name', 'email', 'password', 'email_verified_at', 'created_at', 'updated_at'];
        foreach (['phone', 'shipping_address', 'shipping_city', 'shipping_province', 'shipping_postal_code'] as $column) {
            if (Schema::hasColumn('users', $column) && Schema::hasColumn('customers', $column)) {
                $userColumns[] = $column;
                $customerColumns[] = $column;
            }
        }
        if (Schema::hasColumn('users', 'created_at')) {
            $userColumns[] = 'created_at';
        }

        $legacyUsersQuery = DB::table('users')->where(function ($query): void {
            $query->whereExists(fn ($orders) => $orders->selectRaw('1')
                ->from('orders')->whereColumn('orders.user_id', 'users.id')->whereNull('orders.customer_id'))
                ->orWhereExists(fn ($carts) => $carts->selectRaw('1')
                    ->from('carts')->whereColumn('carts.user_id', 'users.id')->whereNull('carts.customer_id'));
        });

        $legacyUsers = (clone $legacyUsersQuery)->get(['users.id', 'users.email', 'users.current_team_id']);
        $usersQuery = DB::table('users')
            ->whereNull('current_team_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('platform_admins')->whereColumn('platform_admins.user_id', 'users.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('team_members')->whereColumn('team_members.user_id', 'users.id'));

        if (Schema::hasTable('merchant_applications')) {
            $usersQuery->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('merchant_applications')->whereColumn('merchant_applications.user_id', 'users.id'));
        }

        $users = $usersQuery->where(function ($query): void {
                $query->whereExists(fn ($orders) => $orders->selectRaw('1')
                    ->from('orders')->whereColumn('orders.user_id', 'users.id')->whereNull('orders.customer_id'))
                    ->orWhereExists(fn ($carts) => $carts->selectRaw('1')
                        ->from('carts')->whereColumn('carts.user_id', 'users.id')->whereNull('carts.customer_id'));
            })
            ->orderBy('users.id')
            ->get($userColumns);

        $eligibleIds = $users->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $blockedUsers = $legacyUsers->reject(fn ($user): bool => in_array((int) $user->id, $eligibleIds, true));

        foreach ($blockedUsers as $user) {
            $reasons = [];
            if ($user->current_team_id !== null) {
                $reasons[] = 'current_team_id is set';
            }
            if (DB::table('platform_admins')->where('user_id', $user->id)->exists()) {
                $reasons[] = 'platform administrator';
            }
            if (DB::table('team_members')->where('user_id', $user->id)->exists()) {
                $reasons[] = 'team membership exists';
            }
            if (Schema::hasTable('merchant_applications') && DB::table('merchant_applications')->where('user_id', $user->id)->exists()) {
                $reasons[] = 'merchant application exists';
            }
            $this->warn("Manual review required for user {$user->id} ({$user->email}): ".implode(', ', $reasons ?: ['identity is not eligible for automatic mapping']).'.');
        }

        $eligible = 0;
        $conflicts = 0;
        $linkedOrders = 0;
        $linkedCarts = 0;
        $apply = (bool) $this->option('apply');

        foreach ($users as $user) {
            $storeIds = DB::table('orders')->where('user_id', $user->id)->whereNull('customer_id')
                ->pluck('store_id')
                ->merge(DB::table('carts')->where('user_id', $user->id)->whereNull('customer_id')->pluck('store_id'))
                ->unique()->values();

            foreach ($storeIds as $storeId) {
                $email = Str::lower(trim((string) $user->email));
                if ($email === '') {
                    $conflicts++;
                    $this->warn("Skipped user {$user->id}, store {$storeId}: email is empty.");

                    continue;
                }

                $existing = DB::table('customers')->where('store_id', $storeId)
                    ->whereRaw('LOWER(email) = ?', [$email])->exists();
                if ($existing) {
                    $conflicts++;
                    $this->warn("Skipped user {$user->id}, store {$storeId}: a customer with this email already exists; manual ownership review required.");

                    continue;
                }

                $eligible++;
                if (! $apply) {
                    $this->line("Would map user {$user->id} ({$email}) to store {$storeId}.");

                    continue;
                }

                DB::transaction(function () use ($user, $storeId, $email, $customerColumns, &$linkedOrders, &$linkedCarts): void {
                    $existingCustomer = DB::table('customers')->where('store_id', $storeId)
                        ->whereRaw('LOWER(email) = ?', [$email])->first();
                    if ($existingCustomer !== null) {
                        return;
                    }

                    $customer = [
                        'store_id' => $storeId,
                        'name' => $user->name,
                        'email' => $email,
                        'password' => $user->password,
                        'email_verified_at' => $user->email_verified_at,
                        'created_at' => $user->created_at ?? now(),
                        'updated_at' => now(),
                    ];
                    foreach (['phone', 'shipping_address', 'shipping_city', 'shipping_province', 'shipping_postal_code'] as $column) {
                        if (in_array($column, $customerColumns, true)) {
                            $customer[$column] = $user->{$column} ?? null;
                        }
                    }
                    $customerId = DB::table('customers')->insertGetId($customer);

                    // Keep legacy user_id references intact until a separately reviewed retirement migration.
                    $linkedOrders += DB::table('orders')
                        ->where('store_id', $storeId)->where('user_id', $user->id)
                        ->whereNull('customer_id')
                        ->update(['customer_id' => $customerId]);
                    $linkedCarts += DB::table('carts')
                        ->where('store_id', $storeId)->where('user_id', $user->id)
                        ->whereNull('customer_id')
                        ->update(['customer_id' => $customerId]);
                });
            }
        }

        $unresolvedOrders = DB::table('orders')->whereNull('customer_id')->count();
        $orphanedOrders = DB::table('orders')->whereNull('customer_id')->whereNull('user_id')->count();
        $unresolvedLegacyCarts = DB::table('carts')->whereNull('customer_id')->whereNotNull('user_id')->count();
        $anonymousCarts = DB::table('carts')->whereNull('customer_id')->whereNull('user_id')->count();
        $this->newLine();
        $this->info($apply ? 'Legacy customer mapping completed for eligible records.' : 'Dry-run only; no database rows were changed.');
        $this->table(['Metric', 'Count'], [
            ['Eligible customer/store mappings', $eligible],
            ['Email conflicts requiring manual review', $conflicts],
            ['Blocked platform/merchant identities', $blockedUsers->count()],
            ['Orders mapped', $apply ? $linkedOrders : 'not applied'],
            ['Carts mapped', $apply ? $linkedCarts : 'not applied'],
            ['Orders still missing customer_id', $unresolvedOrders],
            ['Orders with no legacy user_id (orphaned)', $orphanedOrders],
            ['Legacy carts still missing customer_id', $unresolvedLegacyCarts],
            ['Anonymous session carts (expected)', $anonymousCarts],
        ]);

        if (! $apply) {
            $this->comment('Review every unresolved order and conflict. Back up the database before using --apply.');
        }
        $this->comment('The command never deletes users, changes team memberships, clears user_id references, or guesses ownership from email alone.');

        return $apply && ($unresolvedOrders > 0 || $unresolvedLegacyCarts > 0) ? self::FAILURE : self::SUCCESS;
    }
}