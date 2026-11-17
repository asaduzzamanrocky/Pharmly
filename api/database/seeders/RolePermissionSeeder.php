<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = ['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'];

        foreach ($roles as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $admin = User::firstOrCreate(
            ['email' => 'admin@pharmaflow.test'],
            [
                'name' => 'PharmaFlow Admin',
                'password' => Hash::make('password123'),
            ]
        );

        $admin->syncRoles('Admin');
    }
}
