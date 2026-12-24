<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Central\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = Config::string('app.central_admin.email', 'prit89039@gmail.com');
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = Config::string('app.central_admin.name', 'Prit Admin');

        if (! $user->exists) {
            $password = Config::get('app.central_admin.password');
            if (! is_string($password) || $password === '') {
                throw new RuntimeException('CENTRAL_ADMIN_PASSWORD is required to create the central administrator.');
            }

            $user->password = Hash::make($password);
        }

        $user->save();
    }
}
