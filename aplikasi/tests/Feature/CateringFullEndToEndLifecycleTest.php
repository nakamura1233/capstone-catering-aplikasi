<?php

namespace Tests\Feature;

use App\Models\CateringDailyPackage;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CateringFullEndToEndLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const SERLOK = [
        'delivery_address' => 'Pos Proyek Jembatan Sungai Baung, Dekat Gerbang Utara',
        'delivery_map_url' => 'https://www.google.com/maps?q=-2.959434,105.250655',
        'delivery_phone' => '081200000002',
    ];

    public function test_full_five_role_lifecycle_from_persistent_catalog_through_cash_deposit_and_transfer_to_lunas(): void
    {
        Storage::fake('local');

        $admin = $this->makeAccount('admin', 'admin.e2e@example.test', 'Admin E2E');
        $mandor = $this->makeAccount('mandor', 'mandor.e2e@example.test', 'Mandor E2E');
        $dapur = $this->makeAccount('dapur', 'dapur.e2e@example.test', 'Dapur E2E');
        $pengantar = $this->makeAccount('pengantar', 'pengantar.e2e@example.test', 'Pengantar E2E');
        $direktur = $this->makeAccount('direktur', 'direktur.e2e@example.test', 'Direktur E2E');

        $slot = ['service_date' => '2030-05-20', 'meal_session' => 'siang'];
        $png = fn (string $name = 'foto.png'): UploadedFile => UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYPgPAAEDAQAIicLsAAAAASUVORK5CYII='),
        );

        // 1. Admin membuat paket menu tetap (default semua sesi, aktif setiap hari).
        $this->actingAs($admin)->post('/panel/paket', [
            'name' => 'Nasi Ayam Goreng Kremes',
            'contents' => 'Nasi putih, ayam goreng kremes, lalapan, sambal',
            'unit_price' => 12_000,
            'meal_session' => 'semua',
            'package_photo' => $png('menu.png'),
        ])->assertRedirect('/panel/paket');

        $package = CateringDailyPackage::query()->sole();
        $this->assertNull($package->service_date);
        $this->assertSame('semua', $package->meal_session);
        $this->assertTrue($package->active);

        // 2. Mandor membuka katalog pesan paket & memesan 10 porsi + Serlok GPS.
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-05-20&meal_session=siang')
            ->assertOk()
            ->assertSeeText('Nasi Ayam Goreng Kremes')
            ->assertSeeText('Rp12.000');

        $this->post('/panel/pesan-paket', $slot + self::SERLOK + [
            'items' => [[
                'package_id' => $package->id,
                'fingerprint' => $package->fingerprint(),
                'portions' => 10,
            ]],
        ])->assertRedirect('/panel');

        $order = CateringOrder::query()->sole();
        $this->assertSame(CateringOrder::SUBMITTED, $order->status);
        $this->assertSame(10, $order->portions);

        // 3. Dapur melihat rekap sementara + foto menu, TANPA harga & TANPA nama Mandor.
        $this->actingAs($dapur)->get('/panel/dapur/rekap?service_date=2030-05-20&meal_session=siang')
            ->assertOk()
            ->assertSeeText('10 porsi sementara')
            ->assertSeeText('Nasi Ayam Goreng Kremes')
            ->assertDontSeeText('Rp12.000')
            ->assertDontSeeText('Mandor E2E');
        $this->get("/panel/paket/{$package->id}/foto")->assertOk();

        // 4. Admin finalisasi sesi & terbitkan Rekap v1.
        $this->actingAs($admin)->post('/panel/rekap/finalisasi', $slot)->assertRedirect('/panel/rekap?service_date=2030-05-20&meal_session=siang');
        $this->post('/panel/rekap/terbitkan', $slot)->assertRedirect();

        $publication = CateringRecapPublication::query()->sole();
        $this->assertSame(1, $publication->version);
        $this->assertSame(10, $publication->total_portions);

        // Tombol Terbitkan rekap tidak lagi muncul karena v1 sudah terbaru.
        $this->get('/panel/rekap?service_date=2030-05-20&meal_session=siang')
            ->assertOk()
            ->assertSeeText('Terbitan 1 sudah terbaru')
            ->assertSeeText('Berangkatkan & tugaskan')
            ->assertDontSeeText('Terbitkan rekap');

        // 5. Dapur menandai Mulai Masak lalu Siap Antar.
        $this->actingAs($dapur)->post("/panel/dapur/rekap/terbitan/{$publication->id}/progres", ['stage' => 'cooking'])
            ->assertRedirect()
            ->assertSessionHas('kitchen_notice');
        $this->post("/panel/dapur/rekap/terbitan/{$publication->id}/progres", ['stage' => 'ready'])
            ->assertRedirect()
            ->assertSessionHas('kitchen_notice');

        $this->actingAs($admin)->get('/panel/rekap?service_date=2030-05-20&meal_session=siang')
            ->assertOk()
            ->assertSeeText('Dapur: Siap diantar');

        // 6. Admin memberangkatkan & menugaskan Pengantar dalam 1 klik.
        $this->post("/panel/pesanan/{$order->id}/keberangkatan", [
            'reference_version' => 1,
            'carried_packages' => [$package->id => 10],
            'courier_id' => $pengantar->id,
        ])->assertRedirect("/panel/pesanan/{$order->id}")->assertSessionHas('dispatch_notice');

        $dispatch = $order->fresh()->dispatchRecord;
        $this->assertNotNull($dispatch);
        $this->assertSame($pengantar->id, $dispatch->courier_id);

        // 7. Pengantar melihat kiriman di Panel Pengantar, mencatat 10 porsi sampai + foto bukti.
        $this->actingAs($pengantar)->get('/panel')
            ->assertOk()
            ->assertSeeText('Panel Pengantar')
            ->assertSeeText('Pos Proyek Jembatan Sungai Baung')
            ->assertSeeText('Buka peta')
            ->assertSeeText('081200000002');

        $this->post("/panel/pengantaran/{$dispatch->id}/selesai", [
            'received_packages' => [$package->id => 10],
            'delivery_photo' => $png('bukti-awal.png'),
        ])->assertRedirect('/panel')->assertSessionHas('delivery_notice');

        // 8. Pengantar mencatat uang tunai sebagian Rp50.000 di lapangan (menunggu setoran).
        $this->post("/panel/pengantaran/{$dispatch->id}/tunai-demo", ['amount' => 50_000])
            ->assertRedirect('/panel')
            ->assertSessionHas('delivery_notice');
        $this->get('/panel')->assertOk()->assertSeeText('Tunai diterima · menunggu setoran');
        $this->assertDatabaseCount('catering_demo_payments', 0);

        // 9. Admin memeriksa antrean (tab Paket lengkap (1)), lihat foto, lalu sahkan bukti penerimaan dari foto.
        $this->actingAs($admin)->get('/panel/pengantaran/pemeriksaan?status=complete')
            ->assertOk()
            ->assertSeeText('Paket lengkap (1)')
            ->assertSeeText('Nasi Ayam Goreng Kremes');

        $this->get("/panel/pesanan/{$order->id}/foto-pengantaran/awal")->assertOk();

        // Tagihan belum boleh terbit sebelum bukti penerimaan disahkan.
        $billUrl = "/panel/pesanan/{$order->id}/tagihan-demo";
        $this->post($billUrl)->assertSessionHasErrors('demo_invoice');

        $this->post("/panel/pesanan/{$order->id}/bukti-penerimaan-paket", [
            'evidence_method' => 'photos',
        ])->assertRedirect("/panel/pesanan/{$order->id}/bukti-penerimaan-paket")
            ->assertSessionHas('package_acceptance_notice');

        // 10. Admin menerbitkan tagihan Rp120.000 (10 x Rp12.000), jatuh tempo default 10/06/2030.
        $this->post($billUrl)->assertRedirect($billUrl)->assertSessionHas('demo_notice');
        $this->assertDatabaseHas('catering_demo_invoices', [
            'order_id' => $order->id,
            'total' => 120_000,
            'due_on' => '2030-06-10',
        ]);
        // Terbit ganda ditolak.
        $this->post($billUrl)->assertSessionHasErrors('demo_invoice');

        // Sebelum setoran Pengantar dikonfirmasi, saldo masih Rp120.000 dan transfer > Rp70.000 ditolak.
        $this->get($billUrl)->assertOk()
            ->assertSeeText('Sisa tagihan: Rp120.000')
            ->assertSeeText('Menunggu setoran Pengantar');
        $this->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'OVER-PENDING-001',
            'amount' => 70_001,
        ])->assertSessionHasErrors('demo_payment');

        // 11. Admin konfirmasi setoran tunai Pengantar Rp50.000 -> saldo turun jadi Rp70.000.
        $this->post("{$billUrl}/setoran")->assertRedirect($billUrl)->assertSessionHas('demo_notice');
        $this->get($billUrl)->assertOk()
            ->assertSeeText('Setoran dikonfirmasi')
            ->assertSeeText('Sisa tagihan: Rp70.000');

        // Cek simulasi plafon (melewati, tepat batas, di bawah).
        $this->get("{$billUrl}?plafon=69999")->assertOk()->assertSeeText('Saldo demo melewati plafon.');
        $this->get("{$billUrl}?plafon=70000")->assertOk()->assertSeeText('Tepat pada batas, tidak melewati plafon.');
        $this->get("{$billUrl}?plafon=100000")->assertOk()->assertSeeText('Saldo demo di bawah plafon.');

        // 12. Admin mencatat pelunasan transfer Rp70.000 -> status menjadi Lunas (Rp0).
        $this->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'TRF-E2E-001',
            'amount' => 70_000,
        ])->assertRedirect($billUrl);
        // Referensi duplikat & bayar lebih ditolak.
        $this->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'TRF-E2E-001',
            'amount' => 1,
        ])->assertSessionHasErrors('demo_payment');

        $this->get($billUrl)->assertOk()
            ->assertSeeText('Lunas')
            ->assertSeeText('Sisa tagihan: Rp0');

        // Pengantar melihat status setoran sudah dikonfirmasi Admin.
        $this->actingAs($pengantar)->get('/panel')->assertOk()->assertSeeText('Setoran dikonfirmasi Admin');

        // 13. Mandor melihat tagihan Lunas (read-only, tanpa nama Pengantar & tanpa rujukan internal).
        $this->actingAs($mandor)->get($billUrl)->assertOk()
            ->assertSeeText('Lunas')
            ->assertSeeText('Sisa tagihan: Rp0')
            ->assertDontSeeText('Catat pembayaran demo')
            ->assertDontSeeText('Pengantar E2E')
            ->assertDontSeeText('TRF-E2E-001');
        $this->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'MANDOR-HACK',
            'amount' => 1_000,
        ])->assertForbidden();

        // 14. Direktur memantau progres operasional tanpa bocor harga/tagihan & tidak bisa buka rute pembayaran.
        $this->actingAs($direktur)->get('/panel/direktur/pantau?service_date=2030-05-20&meal_session=siang')
            ->assertOk()
            ->assertSeeText('10 porsi')
            ->assertDontSeeText('Rp120.000')
            ->assertDontSeeText('Rp12.000');
        $this->get($billUrl)->assertNotFound();
        $this->get('/panel/tinjauan-tunggakan')->assertForbidden();

        // 15. Admin menonaktifkan paket menu tetap -> hilang dari katalog pesan baru, snapshot lama tetap utuh.
        $this->actingAs($admin)->patch("/panel/paket/{$package->id}/status", ['active' => '0'])
            ->assertRedirect('/panel/paket');
        $this->assertFalse($package->fresh()->active);
        $this->actingAs($mandor)->get('/panel/pesan-paket?service_date=2030-05-21&meal_session=siang')
            ->assertOk()
            ->assertDontSeeText('Nasi Ayam Goreng Kremes');
        $this->actingAs($admin)->get($billUrl)->assertOk()->assertSeeText('Nasi Ayam Goreng Kremes')->assertSeeText('Rp120.000');
    }

    public function test_shortfall_supplement_and_overdue_credit_hold_release_lifecycle(): void
    {
        Storage::fake('local');

        $admin = $this->makeAccount('admin', 'admin.hold@example.test', 'Admin Hold');
        $mandor = $this->makeAccount('mandor', 'mandor.hold@example.test', 'Mandor Hold');
        $pengantar = $this->makeAccount('pengantar', 'pengantar.hold@example.test', 'Pengantar Hold');

        $slot = ['service_date' => '2030-05-22', 'meal_session' => 'siang'];
        $png = fn (string $name): UploadedFile => UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYPgPAAEDAQAIicLsAAAAASUVORK5CYII='),
        );

        $pkgA = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Telur Balado',
            'contents' => 'Nasi, telur balado, sayur',
            'unit_price' => 10_000,
            'active' => true,
        ]);
        $pkgB = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Rendang',
            'contents' => 'Nasi, rendang sapi, sayur',
            'unit_price' => 20_000,
            'active' => true,
        ]);

        // Mandor pesan 6 x 10rb + 4 x 20rb = Rp140.000.
        $this->actingAs($mandor)->post('/panel/pesan-paket', $slot + self::SERLOK + [
            'items' => [
                ['package_id' => $pkgA->id, 'fingerprint' => $pkgA->fingerprint(), 'portions' => 6],
                ['package_id' => $pkgB->id, 'fingerprint' => $pkgB->fingerprint(), 'portions' => 4],
            ],
        ])->assertRedirect('/panel');

        $order = CateringOrder::query()->sole();

        // Finalisasi, terbitkan rekap, berangkatkan + tugaskan Pengantar.
        $this->actingAs($admin)->post('/panel/rekap/finalisasi', $slot)->assertRedirect();
        $this->post('/panel/rekap/terbitkan', $slot)->assertRedirect();
        $this->post("/panel/pesanan/{$order->id}/keberangkatan", [
            'reference_version' => 1,
            'carried_packages' => [$pkgA->id => 6, $pkgB->id => 4],
            'courier_id' => $pengantar->id,
        ])->assertRedirect();

        $dispatch = $order->fresh()->dispatchRecord;

        // Pengantar catat kurang 2 Paket Rendang (sampai 6 + 2 = 8 porsi).
        $this->actingAs($pengantar)->post("/panel/pengantaran/{$dispatch->id}/selesai", [
            'received_packages' => [$pkgA->id => 6, $pkgB->id => 2],
            'discrepancy_note' => 'Dua bungkus Paket Rendang tertinggal di dapur.',
            'delivery_photo' => $png('awal-kurang.png'),
        ])->assertRedirect('/panel');

        // Admin melihat antrean menunggu pemeriksaan; bukti penerimaan & tagihan tertahan.
        $this->actingAs($admin)->get('/panel/pengantaran/pemeriksaan')
            ->assertOk()
            ->assertSeeText('Menunggu pemeriksaan (1)')
            ->assertSeeText('Paket Rendang');
        $this->post("/panel/pesanan/{$order->id}/bukti-penerimaan-paket", ['evidence_method' => 'photos'])
            ->assertSessionHasErrors('package_acceptance');

        // Admin kirim susulan 2 Paket Rendang -> Pengantar selesaikan dengan foto ke-2.
        $this->post("/panel/pesanan/{$order->id}/susulan", ['courier_id' => $pengantar->id])
            ->assertSessionHas('delivery_notice');
        $supplement = $dispatch->fresh()->receipt->supplement;
        $this->assertNotNull($supplement);

        $this->actingAs($pengantar)->post("/panel/pengantaran/susulan/{$supplement->id}/selesai", [
            'received_packages' => [$pkgB->id => 2],
            'delivery_photo' => $png('susulan.png'),
        ])->assertRedirect('/panel');

        // Admin sahkan bukti dari foto & terbitkan tagihan Rp140.000 (jatuh tempo 10/06/2030).
        $billUrl = "/panel/pesanan/{$order->id}/tagihan-demo";
        $this->actingAs($admin)->post("/panel/pesanan/{$order->id}/bukti-penerimaan-paket", ['evidence_method' => 'photos'])
            ->assertSessionHas('package_acceptance_notice');
        $this->post($billUrl)->assertRedirect($billUrl);

        // Cicilan Rp40.000 -> sisa Rp100.000 (cicilan tidak mereset umur tunggakan).
        $this->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'CICIL-001',
            'amount' => 40_000,
        ])->assertRedirect($billUrl);

        // Maju ke 10/07/2030 (tepat 1 bulan lewat jatuh tempo 10/06/2030).
        $this->travelTo(Carbon::parse('2030-07-10 09:00:00'));

        $this->post('/panel/tinjauan-tunggakan/kebijakan', ['months' => 1])->assertRedirect('/panel/tinjauan-tunggakan');
        $this->get('/panel/tinjauan-tunggakan')->assertOk()
            ->assertSeeText('Perlu tinjauan')
            ->assertSeeText('Mandor Hold')
            ->assertSeeText('Rp100.000');

        // Admin tahan izin pesan Mandor secara manual.
        $this->post("/panel/tinjauan-tunggakan/mandor/{$mandor->id}", [
            'action' => 'hold',
            'reason' => 'Sisa tagihan Rp100.000 melewati batas 1 bulan.',
        ])->assertRedirect('/panel/tinjauan-tunggakan');

        // Mandor ditahan: tetap bisa lihat /panel & /tagihan-demo, tapi TIDAK BISA buat pesanan baru.
        $this->actingAs($mandor->fresh())->get('/panel')->assertOk()->assertSeeText('Pemesanan sementara ditahan.');
        $this->get($billUrl)->assertOk()->assertSeeText('Sisa tagihan: Rp100.000');
        $this->post('/panel/pesan-paket', [
            'service_date' => '2030-07-12',
            'meal_session' => 'siang',
            'items' => [['package_id' => $pkgA->id, 'fingerprint' => $pkgA->fingerprint(), 'portions' => 2]],
        ] + self::SERLOK)->assertSessionHasErrors('order');

        // Admin catat pelunasan Rp100.000 -> tagihan Lunas, namun izin pesan TETAP ditahan sampai dibuka Admin.
        $this->actingAs($admin)->post("{$billUrl}/pembayaran", [
            'method' => 'transfer',
            'reference' => 'LUNAS-002',
            'amount' => 100_000,
        ])->assertRedirect($billUrl);
        $this->get($billUrl)->assertOk()->assertSeeText('Lunas')->assertSeeText('Sisa tagihan: Rp0');

        $this->actingAs($mandor->fresh())->postJson('/api/v1/pesanan', [
            'service_date' => '2030-07-12',
            'meal_session' => 'sore',
            'portions' => 2,
        ])->assertConflict();

        // Admin buka kembali izin pesan -> Mandor bisa pesan lagi.
        $this->actingAs($admin)->post("/panel/tinjauan-tunggakan/mandor/{$mandor->id}", [
            'action' => 'release',
            'reason' => 'Tunggakan sudah dilunasi penuh.',
        ])->assertRedirect('/panel/tinjauan-tunggakan');

        $this->actingAs($mandor->fresh())->post('/panel/pesan-paket', [
            'service_date' => '2030-07-12',
            'meal_session' => 'siang',
            'items' => [['package_id' => $pkgA->id, 'fingerprint' => $pkgA->fingerprint(), 'portions' => 2]],
        ] + self::SERLOK)->assertRedirect('/panel');

        $this->assertDatabaseCount('catering_orders', 2);
    }

    private function makeAccount(string $role, string $email, string $name): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'catering_role' => $role,
            'catering_active' => true,
            'catering_enabled_at' => now(),
        ]);
    }
}
