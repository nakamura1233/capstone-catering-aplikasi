<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_form_is_available_and_panel_requires_a_session(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('Masuk ke sistem katering')->assertSeeText('Email atau nomor HP')
            ->assertSee('name="_token"', false);
        $this->get('/panel')->assertRedirect('/masuk');
    }

    public function test_mandor_can_log_in_and_access_the_orders_api_from_the_session(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->withSession(['_token' => 'previous-token'])->post('/masuk', [
            'identifier' => strtoupper($mandor->email),
            'password' => 'password', // Password sintetis bawaan UserFactory Laravel.
        ])->assertRedirect('/panel');

        $this->assertAuthenticatedAs($mandor, 'web');
        $this->assertNotSame('previous-token', session()->token());
        $this->get('/panel')->assertOk()->assertSee($mandor->name);
        $this->getJson('/api/v1/pesanan')->assertOk();
    }

    public function test_wrong_password_and_account_without_a_role_have_the_same_error(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $unassigned = User::factory()->create();

        foreach ([[$mandor, 'incorrect'], [$unassigned, 'password']] as [$user, $password]) {
            $this->from('/masuk')->post('/masuk', ['email' => $user->email, 'password' => $password])
                ->assertRedirect('/masuk')->assertSessionHasErrors(['identifier' => 'Tidak bisa masuk. Periksa email atau nomor HP dan kata sandi.']);
            $this->assertGuest('web');
        }
    }

    public function test_login_attempts_for_one_account_and_ip_are_limited(): void
    {
        $user = User::factory()->create(['catering_role' => 'admin']);
        $credentials = ['email' => $user->email, 'password' => 'incorrect'];

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->from('/masuk')->post('/masuk', $credentials)->assertRedirect('/masuk');
        }

        $this->post('/masuk', $credentials)->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_email_and_phone_aliases_share_the_same_attempt_limit(): void
    {
        $user = User::factory()->create(['catering_role' => 'mandor']);
        $user->forceFill(['phone' => '081234567890'])->save();

        foreach ([$user->email, '+62 812-3456-7890', '081234567890', $user->email, '6281234567890', $user->email] as $identifier) {
            $this->from('/masuk')->post('/masuk', ['identifier' => $identifier, 'password' => 'incorrect'])->assertRedirect('/masuk');
        }

        $this->post('/masuk', ['identifier' => '0812 3456 7890', 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_admin_can_log_out_and_lose_access_to_the_orders_api(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->post('/masuk', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/panel');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->getJson('/api/v1/pesanan')->assertOk();

        $this->withSession(['catering-test' => 'discard'])->post('/keluar')->assertRedirect('/masuk')
            ->assertSessionMissing('catering-test');
        $this->assertGuest('web');
        $this->getJson('/api/v1/pesanan')->assertUnauthorized();
    }
}
