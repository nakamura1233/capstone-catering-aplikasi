<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringCompanyProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_learn_about_the_catering_and_start_registration(): void
    {
        $this->get('/')->assertOk()
            ->assertSeeText('PT Idha Boga Pangan Mandiri')
            ->assertSeeText('Sungai Baung')
            ->assertSeeText('Contoh paket')
            ->assertSeeText('bukan menu atau harga resmi')
            ->assertSeeText('Admin mengaktifkan akun')
            ->assertSee('/daftar')->assertSee('/masuk');

        foreach (['/masuk', '/daftar'] as $path) {
            $this->get($path)->assertOk()
                ->assertSeeText('Profil PT Idha Boga Pangan Mandiri')
                ->assertDontSeeText('Kantin Bu Ida');
        }
    }

    public function test_guests_can_see_real_catering_photos_without_a_catalogue_claim(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('catering/company-meal-box.webp')
            ->assertSee('catering/company-meal-batch.webp')
            ->assertSeeText('Dokumentasi sajian PT Idha Boga Pangan Mandiri')
            ->assertDontSeeText('Kantin Bu Ida')
            ->assertSeeText('Isi paket dapat berbeda.');

        foreach (['company-meal-box.webp', 'company-meal-batch.webp'] as $photo) {
            $this->assertFileExists(public_path('catering/'.$photo));
        }
    }

    public function test_guests_can_see_operational_photos(): void
    {
        $this->get('/')->assertOk()
            ->assertSeeText('Lokasi operasional')
            ->assertSeeText('Tampak depan PT Idha Boga Pangan Mandiri')
            ->assertSeeText('Area dapur katering')
            ->assertSee('catering/company-front.webp')
            ->assertSee('catering/company-kitchen.webp');

        foreach (['company-front.webp', 'company-kitchen.webp'] as $photo) {
            $this->assertFileExists(public_path('catering/'.$photo));
        }
    }

    public function test_signed_in_mandor_can_read_the_same_public_profile_and_return_to_the_panel(): void
    {
        $mandor = User::factory()->create(['name' => 'Nama Privat Uji', 'catering_role' => 'mandor']);
        $this->actingAs($mandor)->get('/')->assertOk()->assertSeeText('Buka panel')
            ->assertSee('/panel')->assertDontSeeText($mandor->name)->assertDontSee($mandor->email);
        $this->get('/panel')->assertOk()
            ->assertSeeText('Profil PT Idha Boga Pangan Mandiri')
            ->assertDontSeeText('Kantin Bu Ida');
    }
}
