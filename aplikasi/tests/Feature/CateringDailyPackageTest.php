<?php

namespace Tests\Feature;

use App\Models\CateringDailyPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CateringDailyPackageTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = '/panel/paket';

    private const SLOT = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    private const PACKAGE = ['name' => 'Paket Telur', 'contents' => 'Nasi dan telur', 'unit_price' => 10_000];

    public function test_only_afternoon_and_evening_sessions_are_available_across_catalogue_orders_and_recaps(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $morning = array_replace(self::SLOT, ['meal_session' => 'pagi']);

        $this->actingAs($admin)->get(self::PANEL)->assertOk()->assertDontSee('sesi=pagi', false)
            ->assertSee('sesi=semua', false)->assertSee('sesi=siang', false)->assertSee('sesi=sore', false);
        $this->get('/panel/rekap')->assertOk()->assertDontSee('meal_session=pagi', false)
            ->assertSee('meal_session=siang', false)->assertSee('meal_session=sore', false);
        $this->from(self::PANEL)->post(self::PANEL, self::PACKAGE + ['meal_session' => 'pagi'])->assertSessionHasErrors('meal_session');
        $this->from('/panel/rekap')->post('/panel/rekap/finalisasi', $morning)->assertSessionHasErrors('meal_session');
        $this->actingAs($mandor)->get('/panel/pesan-paket')->assertOk()->assertDontSee('meal_session=pagi', false)
            ->assertSee('meal_session=siang', false)->assertSee('meal_session=sore', false);
        $this->postJson('/api/v1/pesanan', $morning + ['portions' => 2])->assertUnprocessable()->assertJsonValidationErrors('meal_session');
        $this->assertDatabaseCount('catering_orders', 0);
        $this->assertDatabaseCount('catering_daily_packages', 0);
        $this->assertDatabaseCount('catering_meal_sessions', 0);
    }

    public function test_admin_creates_edits_and_toggles_a_persistent_package_without_deleting_it(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->get('/panel')->assertOk()->assertSee(self::PANEL);
        $this->get(self::PANEL)->assertOk()->assertSeeText('Belum ada paket menu.');
        $this->post(self::PANEL, self::PACKAGE + ['active' => '0'])->assertRedirect(self::PANEL)->assertSessionHas('menu_notice');
        $id = DB::table('catering_daily_packages')->sole()->id;
        $this->assertDatabaseHas('catering_daily_packages', self::PACKAGE + [
            'service_date' => null,
            'meal_session' => CateringDailyPackage::SESSION_ALL,
            'active' => true,
        ]);
        $this->get(self::PANEL)->assertOk()->assertSeeText('Paket Telur')->assertSeeText('Rp10.000')->assertSeeText('Siang & Sore (semua sesi)');
        $this->get(self::PANEL.'?sesi=semua')->assertOk()->assertSeeText('Paket Telur');
        $this->get(self::PANEL.'?sesi=sore')->assertOk()->assertDontSeeText('Paket Telur');

        $package = self::PANEL."/$id";
        $this->get("$package/ubah")->assertOk()->assertSeeText('Ubah paket menu')->assertSeeText('Nasi dan telur');
        $updated = ['name' => 'Paket Ayam', 'contents' => 'Nasi, ayam, telur, dan sayur', 'unit_price' => 20_000, 'meal_session' => 'siang'];
        $this->patch($package, $updated)->assertRedirect(self::PANEL);
        $this->assertDatabaseHas('catering_daily_packages', ['id' => $id, 'service_date' => null, 'active' => true] + $updated);
        $this->get(self::PANEL.'?sesi=siang')->assertOk()->assertSeeText('Paket Ayam');
        $this->patch("$package/status", ['active' => '0'])->assertRedirect(self::PANEL);
        $this->get(self::PANEL)->assertOk()->assertSeeText('Paket Ayam')->assertSeeText('Nonaktif');
        $this->assertDatabaseHas('catering_daily_packages', ['id' => $id, 'active' => false] + $updated);
        $this->assertDatabaseCount('catering_daily_packages', 1);
        $this->patch("$package/status", ['active' => '1'])->assertRedirect(self::PANEL);
        $this->assertDatabaseHas('catering_daily_packages', ['id' => $id, 'active' => true]);
    }

    public function test_admin_can_upload_replace_and_remove_a_private_package_photo(): void
    {
        Storage::fake('local');
        $photo = static fn () => UploadedFile::fake()->createWithContent('menu.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4sAAAAASUVORK5CYII='));
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $query = '?'.http_build_query(self::SLOT);

        $this->actingAs($admin)->from(self::PANEL)->post(self::PANEL, self::PACKAGE + [
            'package_photo' => UploadedFile::fake()->createWithContent('menu.svg', '<svg/>'),
        ])->assertSessionHasErrors('package_photo');
        $this->assertDatabaseCount('catering_daily_packages', 0);
        $this->post(self::PANEL, self::PACKAGE + ['package_photo' => $photo()])->assertSessionHas('menu_notice');
        $package = CateringDailyPackage::query()->sole();
        $firstPath = $package->photo_path;
        $this->assertNotNull($firstPath);
        Storage::disk('local')->assertExists($firstPath);
        $url = self::PANEL.'/'.$package->id;
        $photoUrl = $url.'/foto';
        $this->from(self::PANEL)->post(self::PANEL, self::PACKAGE + ['package_photo' => $photo()])->assertSessionHasErrors('name');
        $this->assertCount(1, Storage::disk('local')->allFiles('catering-package-photos'));

        $this->get(self::PANEL)->assertOk()->assertSee($photoUrl);
        $response = $this->actingAs($mandor)->get('/panel/pesan-paket'.$query)->assertOk()->assertSee($photoUrl);
        $response->assertDontSee($firstPath);
        $image = $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $image->headers->get('Cache-Control'));
        $this->assertSame($photo()->getContent(), $image->streamedContent());
        $this->post(self::PANEL, self::PACKAGE + ['package_photo' => $photo()])->assertForbidden();
        $this->actingAs(User::factory()->create(['catering_role' => 'pengantar']))->get($photoUrl)->assertForbidden();

        $this->actingAs($admin)->post($url, self::PACKAGE + ['_method' => 'PATCH', 'package_photo' => $photo()])->assertRedirect(self::PANEL);
        $replacement = $package->fresh();
        $this->assertNotSame($package->fingerprint(), $replacement->fingerprint());
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($replacement->photo_path);
        $this->patch($url.'/status', ['active' => '0']);
        $this->actingAs($mandor)->get($photoUrl)->assertNotFound();
        $this->actingAs($admin)->get($photoUrl)->assertOk();
        $this->patch($url, self::PACKAGE + ['remove_package_photo' => '1'])->assertRedirect(self::PANEL);
        $this->assertNull($package->fresh()->photo_path);
        Storage::disk('local')->assertMissing($replacement->photo_path);
        $this->get($photoUrl)->assertNotFound();
    }

    public function test_invalid_and_duplicate_packages_do_not_overwrite_prices_and_only_active_admin_can_manage(): void
    {
        $this->get(self::PANEL)->assertRedirect('/masuk');
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->from(self::PANEL)->post(self::PANEL, ['meal_session' => 'malam', 'unit_price' => 0])
            ->assertRedirect(self::PANEL)->assertSessionHasErrors(['meal_session', 'name', 'contents', 'unit_price']);
        $this->assertDatabaseCount('catering_daily_packages', 0);
        $this->post(self::PANEL, self::PACKAGE)->assertSessionHas('menu_notice');
        $this->from(self::PANEL)->post(self::PANEL, array_replace(self::PACKAGE, ['unit_price' => 20_000, 'meal_session' => 'sore']))
            ->assertRedirect(self::PANEL)->assertSessionHasErrors('name');
        $this->assertDatabaseHas('catering_daily_packages', ['unit_price' => 10_000]);
        $this->assertDatabaseCount('catering_daily_packages', 1);
        $this->post(self::PANEL, ['name' => 'Paket Sore Spesial', 'contents' => 'Nasi ayam bakar', 'unit_price' => 15_000, 'meal_session' => 'sore'])->assertSessionHas('menu_notice');
        $this->assertDatabaseCount('catering_daily_packages', 2);
        $id = DB::table('catering_daily_packages')->where('name', 'Paket Telur')->value('id');

        foreach ([['catering_role' => 'mandor'], ['catering_role' => 'direktur'], ['catering_role' => 'admin', 'catering_active' => false]] as $role) {
            $this->actingAs(User::factory()->create($role))->get(self::PANEL)->assertForbidden();
            $this->post(self::PANEL, self::PACKAGE)->assertForbidden();
            $this->patch(self::PANEL."/$id", self::PACKAGE)->assertForbidden();
            $this->patch(self::PANEL."/$id/status", ['active' => '0'])->assertForbidden();
        }
    }
}
