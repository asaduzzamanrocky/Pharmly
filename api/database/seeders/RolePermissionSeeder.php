<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    /** The well-known development password. It is refused when APP_ENV=production. */
    public const DEFAULT_PASSWORD = 'password123';

    public function run(): void
    {
        $roles = ['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'];

        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $password = (string) (env('ADMIN_SEED_PASSWORD') ?: self::DEFAULT_PASSWORD);
        $this->refuseWeakPasswordInProduction($password);

        $admin = User::firstOrNew(['email' => 'admin@pharmaflow.test']);
        if (! $admin->exists) {
            $admin->name = 'PharmaFlow Admin';
            $admin->password = Hash::make($password);
            // The seeded admin must choose a new password at the first login, before using anything else.
            $admin->must_change_password = true;
            $admin->save();
        }

        $admin->syncRoles('Admin');
    }

    private function refuseWeakPasswordInProduction(string $password): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $weak = $password === self::DEFAULT_PASSWORD || strlen($password) < 10 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password);
        if ($weak) {
            throw new \RuntimeException(
                'Refusing to seed the admin account with the default or a weak password while APP_ENV=production. '
                .'Set ADMIN_SEED_PASSWORD in .env to a password of 10 or more characters with letters and numbers, then run db:seed again.'
            );
        }
    }
}
