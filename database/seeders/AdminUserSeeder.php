<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Creates the initial super admin only when ADMIN_EMAIL and
     * ADMIN_PASSWORD are set in the environment. There is deliberately no
     * default/known password, and an existing admin's password is never
     * reset by re-seeding.
     */
    public function run(): void
    {
        $email = config('dscw.admin.email');
        $password = config('dscw.admin.password');

        if (! filled($email) || ! filled($password)) {
            $this->command?->warn(
                'AdminUserSeeder skipped: set ADMIN_EMAIL and ADMIN_PASSWORD in .env to create the initial admin.'
            );

            return;
        }

        $admin = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => config('dscw.admin.name') ?: 'Super Admin',
                'password' => Hash::make($password),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $superAdminRole = Role::query()->where('name', 'super_admin')->first();

        if ($superAdminRole) {
            $admin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        }
    }
}
