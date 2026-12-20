<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateCateringAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_operator_creates_an_account_with_a_hashed_password(): void
    {
        $password = 'UjiDemo!';
        $this->artisan('catering:account')
            ->expectsQuestion('Nama akun', 'Admin Demo')
            ->expectsQuestion('Email', 'Admin@example.test')
            ->expectsChoice('Peran', 'admin', ['mandor', 'admin'])
            ->expectsQuestion('Kata sandi', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)
            ->assertSuccessful();

        $account = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->assertSame('admin', $account->catering_role);
        $this->assertNotSame($password, $account->password);
        $this->assertTrue(Hash::check($password, $account->password));
    }

    public function test_existing_account_is_not_overwritten_or_promoted(): void
    {
        $account = User::factory()->create(['catering_role' => 'mandor']);
        $previousPassword = $account->password;

        $this->artisan('catering:account')
            ->expectsQuestion('Nama akun', 'Admin Pengganti')
            ->expectsQuestion('Email', $account->email)
            ->assertFailed();

        $account->refresh();
        $this->assertSame('mandor', $account->catering_role);
        $this->assertSame($previousPassword, $account->password);
    }
}
