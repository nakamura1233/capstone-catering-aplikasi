<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringDailyPackage;
use App\Models\CateringKitchenProgress;
use App\Models\CateringOrder;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CateringBugAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private const SLOT = ['service_date' => '2030-06-10', 'meal_session' => 'siang'];

    public function test_serlok_gps_maps_coordinate_url_and_14_digit_phone_are_accepted(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $todayWib = now('Asia/Jakarta')->toDateString();

        $this->actingAs($mandor)->get('/panel')
            ->assertOk()
            ->assertSee('value="'.$todayWib.'"', false)
            ->assertSee('data-serlok-gps', false)
            ->assertSee('data-serlok-viewport', false);

        $serlok = [
            'delivery_address' => 'Pos dekat Jembatan Baung',
            'delivery_map_url' => 'https://www.google.com/maps?q=-2.992000,105.335000',
            'delivery_phone' => '+62 859-1234-567890',
        ];

        $this->post('/panel/pesanan', self::SLOT + ['portions' => 12] + $serlok)
            ->assertRedirect('/panel')
            ->assertSessionHas('order_notice');

        $order = CateringOrder::query()->sole();
        $this->assertSame('08591234567890', $order->delivery_phone);
        $this->assertSame('https://www.google.com/maps?q=-2.992000,105.335000', $order->delivery_map_url);
    }

    public function test_deactivated_admin_and_mandor_are_blocked_across_policies_and_workflows(): void
    {
        $inactiveAdmin = User::factory()->create(['catering_role' => 'admin', 'catering_active' => false]);
        $inactiveMandor = User::factory()->create(['catering_role' => 'mandor', 'catering_active' => false]);
        $activeMandor = User::factory()->create(['catering_role' => 'mandor', 'catering_active' => true]);
        $order = CateringOrder::factory()->create(['mandor_id' => $activeMandor->id] + self::SLOT);

        $this->actingAs($inactiveAdmin)->get('/panel')->assertForbidden();
        $this->actingAs($inactiveAdmin)->get('/panel/rekap')->assertForbidden();
        $this->actingAs($inactiveAdmin)->post('/panel/rekap/finalisasi', self::SLOT)->assertForbidden();
        $this->actingAs($inactiveAdmin)->post('/panel/rekap/terbitkan', self::SLOT)->assertForbidden();
        $this->actingAs($inactiveAdmin)->get('/panel/pesanan/'.$order->id)->assertForbidden();
        $this->actingAs($inactiveAdmin)->post('/panel/pesanan/'.$order->id.'/keberangkatan', [
            'reference_version' => 1,
            'carried_portions' => 10,
        ])->assertForbidden();

        $this->actingAs($inactiveMandor)->get('/panel')->assertForbidden();
    }

    public function test_persistent_package_appears_across_multiple_days_and_both_sessions_until_deactivated(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Paket Ayam Tetap',
            'contents' => 'Nasi ayam goreng kremes',
            'unit_price' => 15_000,
        ])->assertRedirect('/panel/paket')->assertSessionHas('menu_notice');

        $package = CateringDailyPackage::query()->sole();
        $this->assertNull($package->service_date);
        $this->assertSame(CateringDailyPackage::SESSION_ALL, $package->meal_session);

        // Paket aktif otomatis tampil di Siang, Sore, dan tanggal besok tanpa input ulang.
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-10&meal_session=siang')
            ->assertOk()->assertSeeText('Paket Ayam Tetap');
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-10&meal_session=sore')
            ->assertOk()->assertSeeText('Paket Ayam Tetap');
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-11&meal_session=siang')
            ->assertOk()->assertSeeText('Paket Ayam Tetap');

        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, '2030-06-10', 'siang', [[
            'package_id' => $package->id,
            'fingerprint' => $package->fingerprint(),
            'portions' => 5,
        ]], self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, '2030-06-10', 'siang', app(CateringOrderWorkflow::class));

        // Admin menonaktifkan paket karena besok tidak dimasak; pesanan lama tetap menyimpan salinan lama.
        $this->actingAs($admin)->patch('/panel/paket/'.$package->id.'/status', ['active' => '0'])
            ->assertRedirect('/panel/paket')
            ->assertSessionHas('menu_notice');
        $this->assertFalse($package->fresh()->active);

        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-10&meal_session=sore')
            ->assertOk()->assertDontSeeText('Paket Ayam Tetap');
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-11&meal_session=siang')
            ->assertOk()->assertDontSeeText('Paket Ayam Tetap');
        $this->actingAs($mandor)->get('/panel/pesanan/'.$order->id)
            ->assertOk()->assertSeeText('Paket Ayam Tetap')->assertSeeText('Rp75.000');
    }

    public function test_serlok_rejects_spoofed_non_google_maps_urls(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);

        $this->actingAs($mandor)->from('/panel')->post('/panel/pesanan', self::SLOT + [
            'portions' => 5,
            'delivery_address' => 'Pos uji',
            'delivery_map_url' => 'https://evil.example.com/maps?q=-2.99,105.33',
            'delivery_phone' => '081234567890',
        ])->assertRedirect('/panel')->assertSessionHasErrors('delivery_map_url');

        $this->assertDatabaseCount('catering_orders', 0);
    }

    public function test_admin_accounts_page_lists_and_toggles_registered_accounts_except_self(): void
    {
        $admin = User::factory()->create(['name' => 'Admin Utama', 'email' => 'admin.utama@example.test', 'catering_role' => 'admin']);
        $staff = User::factory()->create(['name' => 'Dapur Satu', 'email' => 'dapur.satu@example.test', 'catering_role' => 'dapur', 'phone' => '081200000001']);
        User::factory()->create(['name' => 'Mandor Satu', 'email' => 'mandor.satu@example.test', 'catering_role' => 'mandor']);

        $this->actingAs($admin)->get('/panel/akun')
            ->assertOk()
            ->assertSeeText('Daftar akun terdaftar')
            ->assertSeeText('admin.utama@example.test')
            ->assertSeeText('dapur.satu@example.test')
            ->assertSeeText('081200000001')
            ->assertSeeText('mandor.satu@example.test');

        $this->patch('/panel/akun/'.$admin->id.'/status', ['active' => '0'])
            ->assertRedirect('/panel/akun')
            ->assertSessionHasErrors('account');
        $this->assertTrue($admin->fresh()->catering_active);

        $this->patch('/panel/akun/'.$staff->id.'/status', ['active' => '0'])
            ->assertRedirect('/panel/akun')
            ->assertSessionHas('account_notice');
        $this->assertFalse($staff->fresh()->catering_active);

        $this->patch('/panel/akun/'.$staff->id.'/status', ['active' => '1'])
            ->assertRedirect('/panel/akun')
            ->assertSessionHas('account_notice');
        $this->assertTrue($staff->fresh()->catering_active);
    }

    public function test_session_specific_package_only_appears_in_matching_session(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Paket Khusus Siang',
            'contents' => 'Nasi soto ayam',
            'unit_price' => 14_000,
            'meal_session' => 'siang',
        ])->assertSessionHas('menu_notice');

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Paket Khusus Sore',
            'contents' => 'Nasi rendang',
            'unit_price' => 18_000,
            'meal_session' => 'sore',
        ])->assertSessionHas('menu_notice');

        $siangOnly = CateringDailyPackage::query()->where('name', 'Paket Khusus Siang')->sole();

        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-11&meal_session=siang')
            ->assertOk()->assertSeeText('Paket Khusus Siang')->assertDontSeeText('Paket Khusus Sore');
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-11&meal_session=sore')
            ->assertOk()->assertSeeText('Paket Khusus Sore')->assertDontSeeText('Paket Khusus Siang');

        // Server menolak pemesanan paket khusus Siang pada sesi Sore.
        $this->actingAs($mandor)->post('/panel/pesan-paket', [
            'service_date' => '2030-06-11',
            'meal_session' => 'sore',
            'items' => [['package_id' => $siangOnly->id, 'fingerprint' => $siangOnly->fingerprint(), 'portions' => 3]],
        ] + self::DELIVERY_FIXTURE)->assertSessionHasErrors('order');
    }

    public function test_mandor_can_see_ordered_package_photo_even_after_session_closes_or_package_deactivated(): void
    {
        Storage::fake('local');
        $photo = UploadedFile::fake()->createWithContent('ayam.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4sAAAAASUVORK5CYII='));
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $otherMandor = User::factory()->create(['catering_role' => 'mandor']);

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Nasi Ayam Kremes',
            'contents' => 'Nasi, ayam kremes',
            'unit_price' => 12_000,
            'package_photo' => $photo,
        ])->assertSessionHas('menu_notice');
        $package = CateringDailyPackage::query()->sole();

        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, self::SLOT['service_date'], 'siang', [[
            'package_id' => $package->id,
            'fingerprint' => $package->fingerprint(),
            'portions' => 5,
        ]], self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        $this->actingAs($admin)->patch('/panel/paket/'.$package->id.'/status', ['active' => '0']);

        $line = $order->packageLines()->sole();
        $linePhotoUrl = '/panel/pesanan/'.$order->id.'/paket/'.$line->id.'/foto';
        $photoUrl = '/panel/paket/'.$package->id.'/foto';
        $this->actingAs($mandor)->get('/panel/pesanan/'.$order->id)->assertOk()->assertSee($linePhotoUrl);
        $this->actingAs($mandor)->get($linePhotoUrl)->assertOk();
        $this->actingAs($mandor)->get($photoUrl)->assertOk();
        $this->actingAs($otherMandor)->get($linePhotoUrl)->assertForbidden();
        $this->actingAs($otherMandor)->get($photoUrl)->assertNotFound();
    }

    public function test_complete_package_delivery_is_visible_in_complete_queue_tab(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Lengkap']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $package = CateringDailyPackage::query()->create(self::SLOT + [
            'name' => 'Paket Lengkap',
            'contents' => 'Nasi lengkap',
            'unit_price' => 15_000,
            'active' => true,
        ]);

        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, self::SLOT['service_date'], 'siang', [[
            'package_id' => $package->id,
            'fingerprint' => $package->fingerprint(),
            'portions' => 4,
        ]], self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, [$package->id => 4], 1);
        app(CateringDeliveries::class)->assign($admin, $order->id, $courier->id);
        app(CateringDeliveries::class)->complete($courier, $order->dispatchRecord()->sole()->id, [$package->id => 4]);

        $this->actingAs($admin)->get('/panel/pengantaran/pemeriksaan?status=complete')
            ->assertOk()
            ->assertSeeText('Paket lengkap (1)')
            ->assertSeeText('Mandor Lengkap')
            ->assertSeeText('Paket Lengkap')
            ->assertSeeText('Menunggu pengesahan bukti penerimaan');
    }

    public function test_admin_recap_hides_republish_when_unchanged_and_reappears_after_approved_addition(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Rekap']);
        $order = app(CateringOrderSubmissions::class)->submit($mandor, self::SLOT['service_date'], 'siang', 10, self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));

        $recapUrl = '/panel/rekap?'.http_build_query(self::SLOT);
        $this->actingAs($admin)->get($recapUrl)->assertOk()->assertSeeText('Terbitkan rekap');

        app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');
        $this->actingAs($admin)->get($recapUrl)->assertOk()
            ->assertSeeText('Terbitan 1 sudah terbaru.')
            ->assertSeeText('Berangkatkan & tugaskan')
            ->assertDontSeeText('Terbitkan rekap');

        $workflow = app(CateringOrderWorkflow::class);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambah dua porsi.');
        $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Dapur siap.');

        $this->actingAs($admin)->get($recapUrl)->assertOk()
            ->assertSeeText('Terbitkan rekap')
            ->assertSeeText('Ada perubahan porsi/pesanan sejak Terbitan 1');
    }

    public function test_admin_dispatches_and_assigns_phone_only_courier_in_one_click_with_prefilled_portions(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Satu Klik']);
        $courier = User::factory()->create(['catering_role' => 'pengantar', 'name' => 'Kurir HP', 'email' => null, 'phone' => '081234567890']);

        $order = app(CateringOrderSubmissions::class)->submit($mandor, self::SLOT['service_date'], 'siang', 12, self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');

        $detail = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->get($detail)->assertOk()
            ->assertSee('id="carried-portions" type="number" name="carried_portions" min="1" max="'.CateringOrder::MAX_PORTIONS.'" step="1" inputmode="numeric" value="12"', false)
            ->assertSeeText('Kurir HP · 081234567890');

        $this->post("$detail/keberangkatan", [
            'reference_version' => 1,
            'carried_portions' => 12,
            'courier_id' => $courier->id,
        ])->assertRedirect($detail)->assertSessionHas('dispatch_notice');

        $this->assertDatabaseHas('catering_order_dispatches', [
            'catering_order_id' => $order->id,
            'carried_portions' => 12,
            'courier_id' => $courier->id,
        ]);

        $this->actingAs($courier)->get('/panel')->assertOk()
            ->assertSeeText('Mandor Satu Klik');
    }

    public function test_admin_credit_review_page_renders_cleanly_with_zero_active_mandors(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);

        $this->actingAs($admin)->get('/panel/tinjauan-tunggakan')
            ->assertOk()
            ->assertSeeText('Belum ada Mandor aktif.');
    }

    public function test_mandor_cannot_submit_new_order_for_past_date_via_packages_web_or_api(): void
    {
        $this->travelTo(Carbon::parse('2030-06-10 07:00:00', 'Asia/Jakarta'));
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $today = now('Asia/Jakarta')->toDateString();
        $pastDate = now('Asia/Jakarta')->subMonth()->toDateString();

        $pkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Anti Mundur',
            'contents' => 'Nasi, ayam, sayur',
            'unit_price' => 15_000,
            'active' => true,
        ]);

        // GET katalog tanggal lampau menampilkan pemberitahuan & menyembunyikan form pesan.
        $this->actingAs($mandor)->get("/panel/pesan-paket?service_date={$pastDate}&meal_session=siang")
            ->assertOk()
            ->assertSeeText('Tanggal layanan sudah lewat.')
            ->assertDontSeeText('Kirim pesanan Siang');

        // POST pesan paket tanggal lampau ditolak.
        $this->post('/panel/pesan-paket', [
            'service_date' => $pastDate,
            'meal_session' => 'siang',
            'items' => [['package_id' => $pkg->id, 'fingerprint' => $pkg->fingerprint(), 'portions' => 5]],
        ] + self::DELIVERY_FIXTURE)->assertSessionHasErrors('service_date');

        // POST pesan jumlah-saja (Web) & API tanggal lampau ditolak.
        $this->post('/panel/pesanan', [
            'service_date' => $pastDate,
            'meal_session' => 'siang',
            'portions' => 5,
        ] + self::DELIVERY_FIXTURE)->assertSessionHasErrors('service_date');

        $this->postJson('/api/v1/pesanan', [
            'service_date' => $pastDate,
            'meal_session' => 'siang',
            'portions' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors('service_date');

        // Domain service langsung juga menolak tanggal lampau.
        try {
            app(CateringOrderSubmissions::class)->submitPackages($mandor, $pastDate, 'siang', [
                ['package_id' => $pkg->id, 'fingerprint' => $pkg->fingerprint(), 'portions' => 5],
            ], self::DELIVERY_FIXTURE);
            $this->fail('submitPackages seharusnya melempar DomainException untuk tanggal lampau.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah lewat', $e->getMessage());
        }

        $this->assertDatabaseCount('catering_orders', 0);

        // Hari ini tetap diterima normal.
        $this->post('/panel/pesan-paket', [
            'service_date' => $today,
            'meal_session' => 'siang',
            'items' => [['package_id' => $pkg->id, 'fingerprint' => $pkg->fingerprint(), 'portions' => 5]],
        ] + self::DELIVERY_FIXTURE)->assertRedirect('/panel');

        $this->assertDatabaseCount('catering_orders', 1);
    }

    public function test_old_order_detail_keeps_original_photo_snapshot_when_catalog_photo_is_replaced_or_removed(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $otherMandor = User::factory()->create(['catering_role' => 'mandor']);
        $dapur = User::factory()->create(['catering_role' => 'dapur']);

        $pngA = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYPgPAAEDAQAIicLsAAAAASUVORK5CYII=');
        $pngB = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==');

        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Paket Foto Beku',
            'contents' => 'Nasi, ayam, sambal',
            'unit_price' => 14_000,
            'meal_session' => 'semua',
            'package_photo' => UploadedFile::fake()->createWithContent('foto-a.png', $pngA),
        ])->assertRedirect('/panel/paket');

        $pkg = CateringDailyPackage::query()->sole();
        $origPath = $pkg->photo_path;
        $this->assertNotNull($origPath);

        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, self::SLOT['service_date'], 'siang', [
            ['package_id' => $pkg->id, 'fingerprint' => $pkg->fingerprint(), 'portions' => 4],
        ], self::DELIVERY_FIXTURE);
        $line = $order->packageLines()->sole();
        $this->assertSame($origPath, $line->photo_path);

        // Admin mengganti foto katalog menjadi pngB.
        $this->actingAs($admin)->patch("/panel/paket/{$pkg->id}", [
            'name' => 'Paket Foto Beku',
            'contents' => 'Nasi, ayam, sambal baru',
            'unit_price' => 16_000,
            'meal_session' => 'semua',
            'package_photo' => UploadedFile::fake()->createWithContent('foto-b.png', $pngB),
        ])->assertRedirect('/panel/paket');

        // Foto lama tetap aman di disk dan halaman detail pesanan menyajikan foto lama (pngA), bukan foto baru (pngB).
        Storage::disk('local')->assertExists($origPath);
        $linePhotoUrl = "/panel/pesanan/{$order->id}/paket/{$line->id}/foto";

        $this->actingAs($mandor)->get("/panel/pesanan/{$order->id}")
            ->assertOk()
            ->assertSee($linePhotoUrl, false);
        $this->assertSame($pngA, $this->get($linePhotoUrl)->assertOk()->streamedContent());
        $this->assertSame($pngA, $this->actingAs($admin)->get($linePhotoUrl)->assertOk()->streamedContent());

        // Mandor lain dan Dapur ditolak mengakses foto baris pesanan ini.
        $this->actingAs($otherMandor)->get($linePhotoUrl)->assertForbidden();
        $this->actingAs($dapur)->get($linePhotoUrl)->assertForbidden();

        // Rekap Dapur juga menyajikan foto snapshot beku (pngA) lewat endpoint khusus Dapur, bukan foto katalog baru (pngB).
        $kitchenPhotoUrl = "/panel/dapur/paket-foto/{$line->id}";
        $kitchenRecapUrl = '/panel/dapur/rekap?service_date='.self::SLOT['service_date'].'&meal_session=siang';
        $this->actingAs($dapur)->get($kitchenRecapUrl)
            ->assertOk()
            ->assertSee($kitchenPhotoUrl, false)
            ->assertDontSee("/panel/paket/{$pkg->id}/foto", false);
        $this->assertSame($pngA, $this->actingAs($dapur)->get($kitchenPhotoUrl)->assertOk()->streamedContent());
        $this->actingAs($mandor)->get($kitchenPhotoUrl)->assertForbidden();

        // Admin menghapus foto katalog sama sekali -> foto pesanan lama (Mandor & Dapur) tetap utuh.
        $this->actingAs($admin)->patch("/panel/paket/{$pkg->id}", [
            'name' => 'Paket Foto Beku',
            'contents' => 'Nasi, ayam, sambal baru',
            'unit_price' => 16_000,
            'meal_session' => 'semua',
            'remove_package_photo' => '1',
        ])->assertRedirect('/panel/paket');

        $this->assertNull($pkg->fresh()->photo_path);
        Storage::disk('local')->assertExists($origPath);
        $this->assertSame($pngA, $this->actingAs($mandor)->get($linePhotoUrl)->assertOk()->streamedContent());
        $this->assertSame($pngA, $this->actingAs($dapur)->get($kitchenPhotoUrl)->assertOk()->streamedContent());
        $this->actingAs($dapur)->get($kitchenRecapUrl)->assertOk()->assertSee($kitchenPhotoUrl, false);
    }

    public function test_admin_dispatch_detail_warns_before_kitchen_marks_ready_and_shows_ready_badge_after(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $dapur = User::factory()->create(['catering_role' => 'dapur', 'name' => 'Chef Uji']);

        $order = app(CateringOrderSubmissions::class)->submit($mandor, self::SLOT['service_date'], 'siang', 8, self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        $pub = app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');

        $detail = "/panel/pesanan/{$order->id}";
        $this->actingAs($admin)->get($detail)->assertOk()
            ->assertSeeText('Dapur belum mengonfirmasi')
            ->assertSeeText('Tandai sedang diantar');

        $progress = CateringKitchenProgress::query()->create([
            'publication_id' => $pub->id,
            'status' => CateringKitchenProgress::STATUS_COOKING,
            'started_by' => $dapur->id,
            'started_at' => now('Asia/Jakarta'),
        ]);
        $this->actingAs($admin)->get($detail)->assertOk()
            ->assertSeeText('Status Dapur masih Sedang dimasak');

        $progress->update([
            'status' => CateringKitchenProgress::STATUS_READY,
            'ready_by' => $dapur->id,
            'ready_at' => now('Asia/Jakarta'),
        ]);
        $this->actingAs($admin)->get($detail)->assertOk()
            ->assertSeeText('Dapur sudah menandai Siap diantar')
            ->assertSeeText('Chef Uji');
    }

    public function test_deactivated_demo_packages_cannot_be_ordered_on_any_date_or_session(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $demoPkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket 1 — Nasi Uduk · Demo',
            'contents' => 'Nasi uduk',
            'unit_price' => 10_000,
            'active' => false,
        ]);

        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-06-10&meal_session=siang')
            ->assertOk()
            ->assertDontSeeText('Paket 1 — Nasi Uduk · Demo');

        $this->post('/panel/pesan-paket', [
            'service_date' => '2030-06-10',
            'meal_session' => 'siang',
            'items' => [['package_id' => $demoPkg->id, 'fingerprint' => $demoPkg->fingerprint(), 'portions' => 3]],
        ] + self::DELIVERY_FIXTURE)->assertSessionHasErrors('order');

        $this->assertDatabaseCount('catering_orders', 0);
    }

    public function test_quantity_only_addition_and_approval_are_blocked_after_wib_cutoff_on_panel_and_api_while_rejection_stays_allowed(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandorA = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Siang A']);
        $mandorB = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Siang B']);
        $mandorSore = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Sore']);
        $submissions = app(CateringOrderSubmissions::class);
        $workflow = app(CateringOrderWorkflow::class);
        $sessions = app(CateringMealSessions::class);
        $publications = app(CateringRecapPublications::class);

        // 08:30 WIB: dua pesanan Siang (jumlah saja) dibuat & difinalkan sebelum cutoff 09.00 WIB.
        $this->travelTo(Carbon::parse('2030-05-21 08:30:00', 'Asia/Jakarta'));
        $orderA = $submissions->submit($mandorA, '2030-05-21', 'siang', 10, self::DELIVERY_FIXTURE);
        $orderB = $submissions->submit($mandorB, '2030-05-21', 'siang', 10, self::DELIVERY_FIXTURE);
        $sessions->finalize($admin, '2030-05-21', 'siang', $workflow);
        $publications->publish($admin, '2030-05-21', 'siang');

        // 08:45 WIB (masih sebelum cutoff): Mandor A mengajukan tambahan +2 porsi yang masih menunggu keputusan.
        $this->travelTo(Carbon::parse('2030-05-21 08:45:00', 'Asia/Jakarta'));
        $pendingRes = $this->actingAs($mandorA)->postJson("/api/v1/pesanan/{$orderA->id}/tambahan", [
            'additional_portions' => 2,
            'reason' => 'Dua pekerja datang jam 08.45 WIB.',
        ])->assertCreated();
        $additionId = (int) $pendingRes->json('data.id');

        // 10:15 WIB (lewat cutoff Siang 09.00 WIB):
        $this->travelTo(Carbon::parse('2030-05-21 10:15:00', 'Asia/Jakarta'));

        // 1. Mandor B tidak bisa mengajukan tambahan lewat Panel maupun API.
        $this->actingAs($mandorB)->get("/panel/pesanan/{$orderB->id}")
            ->assertOk()
            ->assertSeeText('Batas tambahan sesi Siang sudah lewat (09.00 WIB)')
            ->assertDontSeeText('Kirim tambahan');
        $this->post("/panel/pesanan/{$orderB->id}/tambahan", [
            'additional_portions' => 2,
            'reason' => 'Coba tambah jam 10.15 lewat panel.',
        ])->assertSessionHasErrors('addition');
        $this->postJson("/api/v1/pesanan/{$orderB->id}/tambahan", [
            'additional_portions' => 2,
            'reason' => 'Coba tambah jam 10.15 lewat API.',
        ])->assertConflict();
        $this->assertDatabaseHas('catering_orders', ['id' => $orderB->id, 'portions' => 10, 'final_version' => 1]);
        $this->assertDatabaseCount('catering_order_additions', 1);

        // 2. Pengajuan lama Mandor A yang masih menunggu TIDAK BOLEH disetujui Admin lewat Panel maupun API.
        $this->actingAs($admin)->get("/panel/pesanan/{$orderA->id}")
            ->assertOk()
            ->assertSeeText('Tambahan hanya dapat ditolak')
            ->assertDontSeeText('Setujui tambahan')
            ->assertSeeText('Tolak tambahan');
        $this->patch("/panel/pesanan/{$orderA->id}/tambahan/{$additionId}/keputusan", [
            'decision' => 'approve',
            'reason' => 'Coba setujui lewat cutoff di panel.',
        ])->assertSessionHasErrors('addition');
        $this->patchJson("/api/v1/pesanan/{$orderA->id}/tambahan/{$additionId}/keputusan", [
            'decision' => 'approve',
            'reason' => 'Coba setujui lewat cutoff di API.',
        ])->assertConflict();
        $this->assertDatabaseHas('catering_orders', ['id' => $orderA->id, 'portions' => 10, 'final_version' => 1]);
        $this->assertDatabaseHas('catering_order_additions', ['id' => $additionId, 'status' => 'pending']);

        // 3. Admin TETAP BOLEH menolak pengajuan lama agar antrean bersih tanpa mengubah porsi final.
        $this->patch("/panel/pesanan/{$orderA->id}/tambahan/{$additionId}/keputusan", [
            'decision' => 'reject',
            'reason' => 'Lewat batas 09.00 WIB.',
        ])->assertRedirect("/panel/pesanan/{$orderA->id}")->assertSessionHas('addition_notice');
        $this->assertDatabaseHas('catering_orders', ['id' => $orderA->id, 'portions' => 10, 'final_version' => 1]);
        $this->assertDatabaseHas('catering_order_additions', ['id' => $additionId, 'status' => 'rejected', 'result_portions' => 10]);

        // 4. Cek batas Sore (14.00 WIB): tepat 13:59:59 boleh ajukan; tepat 14:00:00 tolak ajukan & tolak approve, tetap boleh reject.
        $this->travelTo(Carbon::parse('2030-05-21 13:30:00', 'Asia/Jakarta'));
        $orderSore = $submissions->submit($mandorSore, '2030-05-21', 'sore', 8, self::DELIVERY_FIXTURE);
        $sessions->finalize($admin, '2030-05-21', 'sore', $workflow);

        $this->travelTo(Carbon::parse('2030-05-21 13:59:59', 'Asia/Jakarta'));
        $soreAddId = (int) $this->actingAs($mandorSore)->postJson("/api/v1/pesanan/{$orderSore->id}/tambahan", [
            'additional_portions' => 3,
            'reason' => 'Pengajuan 1 detik sebelum 14.00 WIB.',
        ])->assertCreated()->json('data.id');

        $this->travel(1)->seconds(); // Tepat 14:00:00 WIB
        $this->actingAs($admin)->patchJson("/api/v1/pesanan/{$orderSore->id}/tambahan/{$soreAddId}/keputusan", [
            'decision' => 'approve',
            'reason' => 'Tepat jam 14.00 WIB.',
        ])->assertConflict();
        $this->patchJson("/api/v1/pesanan/{$orderSore->id}/tambahan/{$soreAddId}/keputusan", [
            'decision' => 'reject',
            'reason' => 'Ditolak karena sudah 14.00 WIB.',
        ])->assertOk();
        $this->assertDatabaseHas('catering_orders', ['id' => $orderSore->id, 'portions' => 8, 'final_version' => 1]);
        $this->assertDatabaseHas('catering_order_additions', ['id' => $soreAddId, 'status' => 'rejected', 'result_portions' => 8]);
    }

    public function test_historical_pagi_order_detail_remains_readable_without_reopening_pagi_ordering_or_additions(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Historis Pagi']);

        // Simulasikan data pesanan historis bersesi 'pagi' yang sudah tersimpan di DB lama.
        $order = CateringOrder::query()->forceCreate([
            'mandor_id' => $mandor->id,
            'service_date' => '2030-05-21',
            'meal_session' => 'pagi',
            'portions' => 10,
            'status' => CateringOrder::FINALIZED,
            'final_version' => 1,
            'finalized_at' => now(),
            'delivery_address' => 'Pos Lama Pagi',
            'delivery_phone' => '081234567890',
        ]);

        $this->actingAs($mandor)->patch("/panel/pesanan/{$order->id}/tujuan", self::DELIVERY_FIXTURE)->assertForbidden();
        $this->assertSame('Pos Lama Pagi', $order->fresh()->delivery_address);

        // Detail pesanan lama bersesi Pagi tetap bisa dibuka (HTTP 200) oleh Mandor & Admin tanpa error.
        $this->actingAs($mandor)->get("/panel/pesanan/{$order->id}")
            ->assertOk()
            ->assertSeeText('Mandor Historis Pagi')
            ->assertSeeText('Pagi')
            ->assertSeeText('10 porsi')
            ->assertSeeText('sesi tidak aktif')
            ->assertDontSeeText('Simpan tujuan')
            ->assertDontSeeText('Kirim tambahan');
        $this->actingAs($admin)->get("/panel/pesanan/{$order->id}")
            ->assertOk()
            ->assertSeeText('Mandor Historis Pagi')
            ->assertSeeText('Pagi');

        // Pengajuan tambahan baru untuk sesi Pagi tetap ditolak di Panel & API.
        $this->actingAs($mandor)->post("/panel/pesanan/{$order->id}/tambahan", [
            'additional_portions' => 2,
            'reason' => 'Coba tambah sesi pagi.',
        ])->assertSessionHasErrors('addition');
        $this->postJson("/api/v1/pesanan/{$order->id}/tambahan", [
            'additional_portions' => 2,
            'reason' => 'Coba tambah sesi pagi via API.',
        ])->assertConflict();

        // Pemesanan baru sesi Pagi tetap ditolak.
        $this->postJson('/api/v1/pesanan', [
            'service_date' => '2030-05-22',
            'meal_session' => 'pagi',
            'portions' => 5,
        ] + self::DELIVERY_FIXTURE)->assertUnprocessable();
        $this->assertDatabaseHas('catering_orders', ['id' => $order->id, 'portions' => 10, 'final_version' => 1]);
    }
}
