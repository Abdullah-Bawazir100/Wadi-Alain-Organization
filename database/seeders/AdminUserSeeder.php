<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::query()->firstOrCreate(
            ['user_name' => 'admin'],
            [
                'department_id' => null,
                'name' => 'مدير النظام',
                'phone' => '770000000',
                'email' => 'admin@wadialain.org',
                'password' => 'Admin@12345',
                'is_active' => true,
                'must_change_password' => false,
                'email_verified_at' => now(),
            ]
        );
    }
}
