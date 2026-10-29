<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $ownerRole = Role::where('name', 'Owner')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $admin = User::updateOrCreate(
            [
                'email' => 'admin@bordersales.com',
            ],
            [
                'name' => 'BORDERSALES Owner',
                'phone' => null,
                'password' => Hash::make('ChangeThisPassword123!'),
                'is_active' => true,
            ]
        );

        $admin->syncRoles([$ownerRole]);

        $this->command->info('Admin user created successfully.');
        $this->command->info('Email: admin@bordersales.com');
        $this->command->info('Password: ChangeThisPassword123!');
        $this->command->info('Role: Owner');
    }
}