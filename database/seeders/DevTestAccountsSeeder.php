<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class DevTestAccountsSeeder extends Seeder
{
    /**
     * Seed dedicated local/testing accounts for every major role.
     * Refuses to run in production or staging.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DevTestAccountsSeeder may only run in local or testing environments.');
        }

        if (! Role::query()->where('name', 'Global Admin')->exists()) {
            $this->call(RoleSeeder::class);
        }

        $branches = Branch::query()->orderBy('id')->get();

        if ($branches->isEmpty()) {
            $this->call(AdminSeeder::class);
            $branches = Branch::query()->orderBy('id')->get();
        }

        $primaryBranch = $branches->first();
        $branchIds = $branches->pluck('id')->all();

        $accounts = [
            [
                'email' => 'test.platform@hotel.com',
                'name' => 'Test Platform Owner',
                'role' => 'Global Admin',
                'is_global_admin' => true,
                'all_branches' => false,
            ],
            [
                'email' => 'test.catalog@hotel.com',
                'name' => 'Test Catalog Manager',
                'role' => 'Catalog Manager',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.owner@hotel.com',
                'name' => 'Test Property Owner',
                'role' => 'Property Owner',
                'is_global_admin' => false,
                'all_branches' => true,
            ],
            [
                'email' => 'test.gm@hotel.com',
                'name' => 'Test Branch GM',
                'role' => 'Branch GM',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.cashier@hotel.com',
                'name' => 'Test Cashier',
                'role' => 'Cashier',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.frontdesk@hotel.com',
                'name' => 'Test Front Desk',
                'role' => 'Front Desk',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.auditor@hotel.com',
                'name' => 'Test Auditor',
                'role' => 'Auditor',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.housekeeper@hotel.com',
                'name' => 'Test Housekeeper',
                'role' => 'Housekeeper',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
            [
                'email' => 'test.kitchen@hotel.com',
                'name' => 'Test Kitchen Staff',
                'role' => 'Kitchen Staff',
                'is_global_admin' => false,
                'all_branches' => false,
            ],
        ];

        foreach ($accounts as $account) {
            $role = Role::query()->where('name', $account['role'])->first();

            if ($role === null) {
                continue;
            }

            $user = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('password'),
                    'is_global_admin' => $account['is_global_admin'],
                    'email_verified_at' => now(),
                    'gdpr_consent_at' => now(),
                    'gdpr_consent_version' => '1.0',
                ],
            );

            $user->syncRoles([$role]);

            if ($account['is_global_admin'] || $account['role'] === 'Catalog Manager') {
                continue;
            }

            if ($account['all_branches'] && $branchIds !== []) {
                $user->branches()->sync($branchIds);
                $user->update(['branch_id' => $primaryBranch?->id]);
            } elseif ($primaryBranch !== null) {
                $user->branches()->sync([$primaryBranch->id]);
                $user->update(['branch_id' => $primaryBranch->id]);
            }
        }
    }
}
