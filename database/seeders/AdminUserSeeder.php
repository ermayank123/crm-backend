<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'admin@crm.test'],
            [
                'name' => 'CRM Administrator',
                'password' => Hash::make('Admin@12345'),
                'phone' => '9999999999',
                'designation' => 'System Administrator',
                'industry' => 'all',
                'status' => 'Active',
            ]
        );

        $user->syncRoles(['admin']);
    }
}
