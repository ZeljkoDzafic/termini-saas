<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class CreatePlatformAdminCommandTest extends TestCase
{
    use DatabaseTransactions;

    public function test_creates_an_admin_with_a_hidden_password_that_is_stored_hashed(): void
    {
        $this->artisanCommand('platform-admin:create', ['email' => 'Prvi.Admin@Example.test'])
            ->expectsQuestion('Lozinka (najmanje 12 znakova)', 'tajna-lozinka-123')
            ->expectsQuestion('Ponovi lozinku', 'tajna-lozinka-123')
            ->assertSuccessful();

        $user = User::query()->where('email', 'prvi.admin@example.test')->first();
        $this->assertInstanceOf(User::class, $user);
        $this->assertTrue($user->is_platform_admin);
        $this->assertNotSame('tajna-lozinka-123', $user->password_hash);
        $this->assertTrue(Hash::check('tajna-lozinka-123', (string) $user->password_hash));
    }

    public function test_rejects_short_or_mismatched_passwords_and_creates_nothing(): void
    {
        $this->artisanCommand('platform-admin:create', ['email' => 'kratak@example.test'])
            ->expectsQuestion('Lozinka (najmanje 12 znakova)', 'kratka')
            ->assertFailed();

        $this->artisanCommand('platform-admin:create', ['email' => 'razlicit@example.test'])
            ->expectsQuestion('Lozinka (najmanje 12 znakova)', 'tajna-lozinka-123')
            ->expectsQuestion('Ponovi lozinku', 'druga-lozinka-123')
            ->assertFailed();

        $this->assertSame(0, User::query()->whereIn('email', ['kratak@example.test', 'razlicit@example.test'])->count());
    }

    public function test_existing_account_is_untouched_without_promote_and_keeps_its_password_with_it(): void
    {
        $user = User::query()->create(['email' => 'postoji@example.test', 'password_hash' => Hash::make('stara-lozinka-123'), 'locale' => 'sr']);

        $this->artisanCommand('platform-admin:create', ['email' => 'postoji@example.test'])->assertFailed();
        $this->assertFalse($user->refresh()->is_platform_admin);

        $this->artisanCommand('platform-admin:create', ['email' => 'postoji@example.test', '--promote' => true])->assertSuccessful();
        $user->refresh();
        $this->assertTrue($user->is_platform_admin);
        $this->assertTrue(Hash::check('stara-lozinka-123', (string) $user->password_hash));
    }

    public function test_invalid_email_is_rejected(): void
    {
        $this->artisanCommand('platform-admin:create', ['email' => 'nije-email'])->assertFailed();
    }
}
