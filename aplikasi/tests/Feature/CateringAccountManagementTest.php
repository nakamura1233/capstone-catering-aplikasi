<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CateringAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'UjiDemo!';

    public function test_public_registration_is_mandor_only_and_requires_admin_activation_before_login(): void
    {
        $this->get('/masuk')->assertSee('/daftar');
        $this->get('/daftar')->assertOk()->assertSeeText('Daftar sebagai Mandor');
        $data = $this->credentials('Mandor Demo', 'MANDOR@example.test');
        $this->post('/daftar', $data + ['catering_role' => 'admin', 'catering_active' => true])
            ->assertRedirect('/masuk')->assertSessionHas('account_notice');
        $account = User::query()->where('email', 'mandor@example.test')->sole();
        $this->assertSame('mandor', $account->catering_role);
        $this->assertFalse($account->catering_active);
        $this->assertTrue(Hash::check(self::PASSWORD, $account->password));
        $this->assertGuest();

        $this->from('/masuk')->post('/masuk', ['email' => 'mandor@example.test', 'password' => self::PASSWORD])
            ->assertRedirect('/masuk')->assertSessionHasErrors(['identifier' => 'Tidak bisa masuk. Periksa email atau nomor HP dan kata sandi.']);
        $this->assertGuest();
        $this->post('/daftar', $data)->assertRedirect('/masuk')->assertSessionHas('account_notice');
        $this->assertDatabaseCount('users', 1);
        $this->assertFalse($account->fresh()->catering_active);

        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->get('/panel/akun')->assertOk()->assertSeeText('Mandor Demo');
        $this->post("/panel/akun/{$account->id}/aktifkan")->assertRedirect('/panel/akun')->assertSessionHas('account_notice');
        $this->assertDatabaseHas('users', ['id' => $account->id, 'catering_enabled_by' => $admin->id, 'catering_active' => true]);
        $this->post('/keluar')->assertRedirect('/masuk');
        $this->post('/masuk', ['email' => 'mandor@example.test', 'password' => self::PASSWORD])->assertRedirect('/panel');
        $this->assertAuthenticatedAs($account);
    }

    public function test_mandor_can_register_with_phone_only_and_use_it_after_activation(): void
    {
        $data = ['name' => 'Mandor HP', 'phone' => '+62 812-3456-7890', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post('/daftar', $data)->assertRedirect('/masuk')->assertSessionHas('account_notice');
        $mandor = User::query()->where('name', 'Mandor HP')->sole();
        $this->assertNull($mandor->email);
        $this->assertSame('081234567890', $mandor->phone);
        $this->assertFalse($mandor->catering_active);

        $this->from('/masuk')->post('/masuk', ['identifier' => '081234567890', 'password' => self::PASSWORD])
            ->assertRedirect('/masuk')->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->post('/daftar', array_replace($data, ['name' => 'Duplikat', 'phone' => '6281234567890']))
            ->assertRedirect('/masuk')->assertSessionHas('account_notice');
        $this->assertDatabaseCount('users', 1);

        $this->actingAs(User::factory()->create(['catering_role' => 'admin']))->get('/panel/akun')
            ->assertOk()->assertSeeText('081234567890');
        $this->post("/panel/akun/{$mandor->id}/aktifkan")->assertRedirect('/panel/akun');
        $this->post('/keluar');
        $this->post('/masuk', ['identifier' => '62 812 3456 7890', 'password' => self::PASSWORD])->assertRedirect('/panel');
        $this->assertAuthenticatedAs($mandor);
    }

    public function test_registration_requires_a_contact_and_rejects_an_invalid_phone(): void
    {
        $data = ['name' => 'Mandor HP', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->from('/daftar')->post('/daftar', $data)->assertRedirect('/daftar')->assertSessionHasErrors('email');
        $this->from('/daftar')->post('/daftar', $data + ['phone' => '0812abc567890'])->assertRedirect('/daftar')->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_only_admin_can_provision_staff_and_each_role_lacks_order_and_account_management_access(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->get('/panel')->assertOk()->assertSee('/panel/akun');
        foreach (['dapur' => 'Dapur', 'pengantar' => 'Pengantar', 'direktur' => 'Direktur'] as $role => $label) {
            $email = "$role@example.test";
            $data = $this->credentials($label.' Demo', $email) + ['catering_role' => $role];
            $this->actingAs($admin)->post('/panel/akun/staf', $data)->assertRedirect('/panel/akun')->assertSessionHas('account_notice');
            $created = User::query()->where('email', $email)->sole();
            $this->assertSame($role, $created->catering_role);
            $this->assertSame($admin->id, $created->catering_enabled_by);
            $this->assertTrue(Hash::check(self::PASSWORD, $created->password));
            $this->post('/keluar')->assertRedirect('/masuk');
            $this->post('/masuk', ['email' => $email, 'password' => self::PASSWORD])->assertRedirect('/panel');
            $this->get('/panel')->assertOk()->assertSeeText('Panel '.$label)->assertDontSee('/panel/akun');
            $this->get('/panel/akun')->assertForbidden();
            $this->post('/panel/akun/staf', $data)->assertForbidden();
            $this->post('/panel/akun/'.$created->id.'/aktifkan')->assertForbidden();
            $this->getJson('/api/v1/pesanan')->assertForbidden();
            $this->get('/panel/rekap')->assertForbidden();
        }
    }

    public function test_invalid_staff_roles_and_duplicate_addresses_cannot_change_existing_accounts(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $director = User::factory()->create(['catering_role' => 'direktur', 'email' => 'direktur@example.test']);
        $this->post('/panel/akun/staf', [])->assertRedirect('/masuk');
        $this->actingAs($admin)->from('/panel/akun')->post('/panel/akun/staf', $this->credentials('Admin Kedua', 'baru@example.test') + ['catering_role' => 'admin'])
            ->assertRedirect('/panel/akun')->assertSessionHasErrors('catering_role');
        $this->post('/panel/akun/staf', $this->credentials('Ubah Role', 'DIREKTUR@example.test') + ['catering_role' => 'pengantar'])
            ->assertRedirect('/panel/akun')->assertSessionHasErrors('email');
        $this->post('/panel/akun/'.$director->id.'/aktifkan')->assertNotFound();
        $this->assertDatabaseCount('users', 2);
        $this->assertSame('direktur', $director->fresh()->catering_role);
    }

    public function test_password_inputs_start_hidden_and_registration_rejects_seven_characters(): void
    {
        $this->get('/daftar')->assertOk()->assertDontSeeText('Minimal 8 karakter dan maksimal 72 byte.')
            ->assertSee('minlength="8"', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-controls="password-confirmation"', false);
        $this->get('/masuk')->assertOk()->assertSee('aria-controls="password"', false);

        $this->from('/daftar')->post('/daftar', [
            'name' => 'Mandor Uji', 'email' => 'singkat@example.test',
            'password' => 'UjiDemo', 'password_confirmation' => 'UjiDemo',
        ])->assertRedirect('/daftar')->assertSessionHasErrors('password')
            ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_registration_is_limited_and_does_not_flash_passwords(): void
    {
        $password = str_repeat('é', 40);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/daftar')->post('/daftar', [
                'name' => 'Mandor Validasi', 'email' => 'validasi@example.test',
                'password' => $password, 'password_confirmation' => $password,
            ])->assertRedirect('/daftar')->assertSessionHasErrors('password')
                ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
        }
        $this->post('/daftar', $this->credentials('Mandor Baru', 'baru@example.test'))->assertTooManyRequests();
        $this->assertDatabaseCount('users', 0);
    }

    private function credentials(string $name, string $email): array
    {
        return ['name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
    }
}
