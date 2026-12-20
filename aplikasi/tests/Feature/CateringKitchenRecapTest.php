<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringDailyPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CateringKitchenRecapTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel/dapur/rekap';

    private const FILTER = '?service_date=2030-05-21&meal_session=siang';

    public function test_kitchen_reads_only_the_latest_published_snapshot_for_the_selected_session(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $kitchen = User::factory()->create(['catering_role' => 'dapur']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Siang']);
        $other = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Sore']);
        $submissions = app(CateringOrderSubmissions::class);
        $workflow = app(CateringOrderWorkflow::class);
        $sessions = app(CateringMealSessions::class);
        $publications = app(CateringRecapPublications::class);
        $order = $submissions->submit($mandor, '2030-05-21', 'siang', 10);
        $submissions->submit($other, '2030-05-21', 'sore', 20);
        $sessions->finalize($admin, '2030-05-21', 'siang', $workflow);
        $sessions->finalize($admin, '2030-05-21', 'sore', $workflow);
        $publications->publish($admin, '2030-05-21', 'sore');

        $this->actingAs($kitchen)->get('/panel')->assertOk()->assertSee(self::PATH);
        $this->get(self::PATH)->assertOk()->assertSeeText('Rekap sementara');
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('Belum ada rekap terbitan')->assertDontSeeText('10 porsi');
        $first = $publications->publish($admin, '2030-05-21', 'siang');
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan dua porsi.');
        $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Dapur siap.');
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('Rekap terbitan 1')->assertSeeText('10 porsi final')
            ->assertSeeText("Pesanan #{$order->id}")->assertDontSee('Mandor Siang')->assertDontSeeText('12 porsi')->assertDontSeeText('Mandor Sore')->assertDontSeeText('Terbitkan rekap');
        $publications->publish($admin, '2030-05-21', 'siang');
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('Rekap terbitan 2')->assertSeeText('12 porsi final')
            ->assertDontSeeText('Rekap terbitan 1')->assertDontSeeText('10 porsi');
        $this->get('/panel/rekap/terbitan/'.$first->id)->assertForbidden();
        $this->post('/panel/rekap/terbitan/'.$first->id.'/pemakaian', [])->assertForbidden();
        $this->assertDatabaseCount('catering_recap_uses', 0);
    }

    public function test_kitchen_opens_on_today_in_wib_and_can_switch_session_or_day(): void
    {
        $this->travelTo(Carbon::parse('2030-05-20 18:00:00', 'UTC'));
        $kitchen = User::factory()->create(['catering_role' => 'dapur']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Tidak Ditampilkan']);
        $submissions = app(CateringOrderSubmissions::class);
        $submissions->submit($mandor, '2030-05-21', 'siang', 8);
        $submissions->submit($mandor, '2030-05-21', 'sore', 11);
        $submissions->submit($mandor, '2030-05-22', 'sore', 15);

        $this->actingAs($kitchen)->get(self::PATH)->assertOk()->assertSeeText('8 porsi sementara')
            ->assertSee(self::PATH.'?service_date=2030-05-21&meal_session=sore')
            ->assertDontSeeText('Mandor Tidak Ditampilkan')->assertDontSeeText('11 porsi sementara');
        $this->get(self::PATH.'?meal_session=sore')->assertOk()->assertSeeText('11 porsi sementara')
            ->assertSee(self::PATH.'?service_date=2030-05-22&meal_session=sore');
        $this->get(self::PATH.'?service_date=2030-05-22&meal_session=sore')->assertOk()->assertSeeText('15 porsi sementara');
        $this->assertDatabaseCount('catering_recap_publications', 0);
        $this->assertDatabaseCount('catering_recap_uses', 0);
    }

    public function test_kitchen_prepares_from_published_package_contents_without_prices_or_catalog_drift(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $kitchen = User::factory()->create(['catering_role' => 'dapur']);
        $mandor = static fn (string $name) => User::factory()->create(['catering_role' => 'mandor', 'name' => $name]);
        $date = '2030-05-21';
        $slot = ['service_date' => $date, 'meal_session' => 'siang', 'active' => true];
        $submissions = app(CateringOrderSubmissions::class);
        $submissions->submit($mandor('Tujuan lama'), $date, 'siang', 2);
        $egg = CateringDailyPackage::query()->create($slot + ['name' => 'Paket Telur', 'contents' => 'Nasi dan telur rebus', 'unit_price' => 10_000]);
        $chicken = CateringDailyPackage::query()->create($slot + ['name' => 'Paket Ayam', 'contents' => 'Ayam dan sayur', 'unit_price' => 20_000]);
        $entry = static fn (CateringDailyPackage $package, int $portions): array => ['package_id' => $package->id, 'fingerprint' => $package->fingerprint(), 'portions' => $portions];
        $submissions->submitPackages($mandor('Tujuan A'), $date, 'siang', [$entry($egg, 6), $entry($chicken, 4)]);
        $egg->update(['unit_price' => 11_000]);
        $submissions->submitPackages($mandor('Tujuan B'), $date, 'siang', [$entry($egg, 2)]);
        $egg->update(['contents' => 'Nasi dan telur dadar']);
        $submissions->submitPackages($mandor('Tujuan C'), $date, 'siang', [$entry($egg, 3)]);

        $this->actingAs($kitchen)->get(self::PATH.self::FILTER)->assertOk()
            ->assertSeeText('Rekap sementara')->assertSeeText('17 porsi sementara')
            ->assertSeeText('Paket Telur: 8 porsi')->assertSeeText('Paket Telur: 3 porsi')->assertSeeText('Paket Ayam: 4 porsi')
            ->assertSeeText('Tanpa rincian paket: 2 porsi')->assertDontSeeText('Tujuan A')->assertDontSeeText('10.000')->assertDontSeeText('20.000');
        $submissions->submitPackages($mandor('Tujuan D'), $date, 'siang', [$entry($egg, 1)]);
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('18 porsi sementara');
        $this->assertDatabaseCount('catering_recap_publications', 0);
        $this->assertDatabaseCount('catering_recap_uses', 0);
        app(CateringMealSessions::class)->finalize($admin, $date, 'siang', app(CateringOrderWorkflow::class));
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('Sesi sudah ditutup.')
            ->assertDontSeeText('Rekap sementara')->assertDontSeeText('Paket Telur:');
        $this->actingAs($admin)->get('/panel/rekap'.self::FILTER)->assertOk()->assertSeeText('Paket Telur: 8 porsi');
        $publication = app(CateringRecapPublications::class)->publish($admin, $date, 'siang');
        $this->assertSame(18, $publication->total_portions);
        $this->assertSame(['package_id' => $egg->id, 'name' => 'Paket Telur', 'contents' => 'Nasi dan telur rebus', 'portions' => 6], $publication->snapshot[1]['packages'][0]);
        $this->assertArrayNotHasKey('packages', $publication->snapshot[0]);
        $egg->update(['name' => 'Paket baru', 'contents' => 'Isi baru', 'active' => false]);

        $this->post('/panel/rekap/terbitkan', ['service_date' => $date, 'meal_session' => 'siang'])
            ->assertSessionHasErrors(['publication' => 'Isi rekap belum berubah dari terbitan terakhir.']);
        $this->assertDatabaseCount('catering_recap_publications', 1);
        $this->get('/panel/rekap/terbitan/'.$publication->id)->assertOk()->assertSeeText('Paket Ayam: 4 porsi');
        $this->actingAs($kitchen)->get(self::PATH.self::FILTER)->assertOk()
            ->assertSeeText('18 porsi final')->assertSeeText('Paket Telur: 8 porsi')->assertSeeText('Nasi dan telur rebus')
            ->assertSeeText('Paket Telur: 4 porsi')->assertSeeText('Nasi dan telur dadar')->assertSeeText('Paket Ayam: 4 porsi')
            ->assertSeeText('Tanpa rincian paket: 2 porsi')->assertDontSee('Tujuan A')->assertSeeText('Pesanan #')->assertSeeText('Paket Telur: 6 porsi')
            ->assertDontSeeText('Paket baru')->assertDontSeeText('Rp10.000')->assertDontSeeText('Rp20.000');
        $this->assertDatabaseCount('catering_recap_uses', 0);
    }

    public function test_kitchen_sees_package_food_photos_and_tracks_cooking_to_ready_progress_visible_to_admin(): void
    {
        Storage::fake('local');
        $photo = UploadedFile::fake()->createWithContent('ayam.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4sAAAAASUVORK5CYII='));
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $kitchen = User::factory()->create(['catering_role' => 'dapur', 'name' => 'Staf Dapur Uji']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Foto']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Paket Ayam Kremes',
            'contents' => 'Nasi, ayam kremes, lalapan',
            'unit_price' => 15_000,
            'package_photo' => $photo,
        ])->assertSessionHas('menu_notice');
        $package = CateringDailyPackage::query()->sole();

        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, '2030-05-21', 'siang', [[
            'package_id' => $package->id,
            'fingerprint' => $package->fingerprint(),
            'portions' => 6,
        ]], self::DELIVERY_FIXTURE);
        $line = $order->packageLines()->sole();
        app(CateringMealSessions::class)->finalize($admin, '2030-05-21', 'siang', app(CateringOrderWorkflow::class));
        $publication = app(CateringRecapPublications::class)->publish($admin, '2030-05-21', 'siang');

        $catalogPhotoUrl = '/panel/paket/'.$package->id.'/foto';
        $linePhotoUrl = '/panel/dapur/paket-foto/'.$line->id;
        $progressUrl = '/panel/dapur/rekap/terbitan/'.$publication->id.'/progres';

        // Dapur melihat foto makanan snapshot & tombol Mulai Masak tanpa harga; Pengantar tetap ditolak mengakses foto paket.
        $this->actingAs($kitchen)->get(self::PATH.self::FILTER)->assertOk()
            ->assertSee($linePhotoUrl)
            ->assertSeeText('Paket Ayam Kremes: 6 porsi')
            ->assertSeeText('Mulai Masak')
            ->assertDontSeeText('Rp15.000');
        $this->get($linePhotoUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($catalogPhotoUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($courier)->get($linePhotoUrl)->assertForbidden();
        $this->actingAs($courier)->get($catalogPhotoUrl)->assertForbidden();

        // Peran selain Dapur tidak boleh mengubah progres produksi Dapur.
        foreach ([$mandor, $admin, $courier, User::factory()->create(['catering_role' => 'direktur'])] as $other) {
            $this->actingAs($other)->post($progressUrl, ['stage' => 'cooking'])->assertForbidden();
        }

        // Dapur klik Mulai Masak → tercatat di catering_kitchen_progress, tanpa menyentuh catering_recap_uses.
        $this->actingAs($kitchen)->post($progressUrl, ['stage' => 'cooking'])
            ->assertRedirect(self::PATH.self::FILTER)
            ->assertSessionHas('kitchen_notice');
        $this->assertDatabaseHas('catering_kitchen_progress', [
            'publication_id' => $publication->id,
            'status' => 'cooking',
            'started_by' => $kitchen->id,
            'ready_by' => null,
        ]);
        $this->assertDatabaseCount('catering_recap_uses', 0);
        $this->get(self::PATH.self::FILTER)->assertOk()
            ->assertSeeText('Sedang dimasak')
            ->assertSeeText('Tandai Selesai Masak & Siap Antar');

        // Dapur klik Selesai Masak & Siap Antar dengan catatan → terlihat juga oleh Admin di halaman terbitan.
        $this->post($progressUrl, ['stage' => 'ready', 'notes' => 'Semua bungkus diberi label Mandor.'])
            ->assertRedirect(self::PATH.self::FILTER)
            ->assertSessionHas('kitchen_notice');
        $this->assertDatabaseHas('catering_kitchen_progress', [
            'publication_id' => $publication->id,
            'status' => 'ready',
            'ready_by' => $kitchen->id,
            'notes' => 'Semua bungkus diberi label Mandor.',
        ]);
        $this->get(self::PATH.self::FILTER)->assertOk()->assertSeeText('Produksi selesai & siap diantar.');
        $this->actingAs($admin)->get('/panel/rekap/terbitan/'.$publication->id)->assertOk()
            ->assertSeeText('Siap diantar')
            ->assertSeeText('Staf Dapur Uji')
            ->assertSeeText('Semua bungkus diberi label Mandor.');
    }

    public function test_other_roles_cannot_open_kitchen_page_and_invalid_filters_are_handled_safely(): void
    {
        $this->get(self::PATH)->assertRedirect('/masuk');
        foreach (['mandor', 'pengantar', 'direktur', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['catering_role' => $role]))->get(self::PATH.self::FILTER)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['catering_role' => 'dapur', 'catering_active' => false]))
            ->get(self::PATH.self::FILTER)->assertForbidden();
        $this->actingAs(User::factory()->create(['catering_role' => 'dapur']))
            ->get(self::PATH.'?service_date[]=2030-05-21&meal_session=malam')->assertOk()
            ->assertViewHas('errors', fn ($errors) => $errors->has('service_date') && $errors->has('meal_session'));
    }
}
