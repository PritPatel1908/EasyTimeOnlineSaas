<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Central\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_configured_central_administrator(): void
    {
        Config::set('app.central_admin', [
            'name' => 'Setup Admin',
            'email' => 'setup-admin@example.com',
            'password' => 'strong-setup-password',
        ]);

        app(AdminUserSeeder::class)->run();

        $user = User::query()->where('email', 'setup-admin@example.com')->firstOrFail();
        $this->assertSame('Setup Admin', $user->name);
        $this->assertTrue(Hash::check('strong-setup-password', $user->password));
    }

    public function test_it_requires_a_password_when_creating_a_new_central_administrator(): void
    {
        Config::set('app.central_admin', [
            'name' => 'Setup Admin',
            'email' => 'setup-admin@example.com',
            'password' => '',
        ]);

        $this->expectException(RuntimeException::class);
        app(AdminUserSeeder::class)->run();
    }

    public function test_it_does_not_reset_an_existing_central_administrator_password(): void
    {
        Config::set('app.central_admin', [
            'name' => 'Setup Admin',
            'email' => 'setup-admin@example.com',
            'password' => 'new-setup-password',
        ]);
        $user = User::query()->create([
            'name' => 'Old Admin Name',
            'email' => 'setup-admin@example.com',
            'password' => Hash::make('existing-password'),
        ]);

        app(AdminUserSeeder::class)->run();

        $this->assertSame('Setup Admin', $user->fresh()->name);
        $this->assertTrue(Hash::check('existing-password', $user->fresh()->password));
    }
}
