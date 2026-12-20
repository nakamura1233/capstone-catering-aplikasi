<?php

namespace Tests\Feature;

use App\Models\CateringDailyPackage;
use App\Models\CateringDemoCashCollection;
use App\Models\CateringDemoInvoice;
use App\Models\CateringDemoPayment;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CateringDemoInvoiceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_all_invoices_filters_per_mandor_summary_and_panel_badges(): void
    {
        $this->travelTo(Carbon::parse('2030-06-15 10:00:00', 'Asia/Jakarta'));

        $admin = $this->makeUser('admin', 'Admin Ledger');
        $mandorA = $this->makeUser('mandor', 'Mandor Alfa');
        $mandorB = $this->makeUser('mandor', 'Mandor Beta');
        $courier = $this->makeUser('pengantar', 'Kurir Demo');
        $pkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Ayam Demo',
            'contents' => 'Nasi dan ayam',
            'unit_price' => 12_000,
            'active' => true,
        ]);

        // 1) Mandor Alfa: tagihan lewat jatuh tempo > 1 bulan (Rp120.000, terbayar Rp40.000 -> sisa Rp80.000)
        $invOverdue = $this->seedInvoice($mandorA, $admin, $courier, $pkg, '2030-04-10', 'siang', 10, '2030-05-01');
        CateringDemoPayment::query()->create([
            'invoice_id' => $invOverdue->id,
            'recorded_by' => $admin->id,
            'reference' => 'TRF-ALFA-01',
            'method' => 'transfer',
            'amount' => 40_000,
            'recorded_at' => now(),
        ]);

        // 2) Mandor Alfa: tagihan berjalan (belum jatuh tempo, Rp180.000) + setoran tunai Pengantar Rp50.000 menunggu
        $invRunning = $this->seedInvoice($mandorA, $admin, $courier, $pkg, '2030-06-10', 'sore', 15, '2030-07-10');
        CateringDemoCashCollection::query()->create([
            'order_id' => $invRunning->order_id,
            'courier_id' => $courier->id,
            'amount' => 50_000,
            'collected_at' => now(),
            'payment_id' => null,
        ]);

        // 3) Mandor Beta: tagihan sudah lunas (Rp60.000)
        $invPaid = $this->seedInvoice($mandorB, $admin, $courier, $pkg, '2030-06-05', 'siang', 5, '2030-07-10');
        CateringDemoPayment::query()->create([
            'invoice_id' => $invPaid->id,
            'recorded_by' => $admin->id,
            'reference' => 'TRF-BETA-LUNAS',
            'method' => 'transfer',
            'amount' => 60_000,
            'recorded_at' => now(),
        ]);

        $this->actingAs($admin);

        // Panel Admin menampilkan kartu Daftar tagihan & piutang + badge per pesanan
        $this->get('/panel')
            ->assertOk()
            ->assertSeeText('Daftar tagihan & piutang')
            ->assertSeeText('2 belum lunas · Rp260.000 · 1 setoran menunggu')
            ->assertSeeText('Jatuh tempo · sisa Rp80.000')
            ->assertSeeText('Belum lunas · Rp180.000')
            ->assertSeeText('Setoran tunai Rp50.000 menunggu')
            ->assertSeeText('Tagihan Lunas');

        // Halaman /panel/tagihan default (semua)
        $this->get('/panel/tagihan')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText('Total piutang belum lunas')
            ->assertSeeText('Rp260.000')
            ->assertSeeText('Ringkasan sisa utang per Mandor')
            ->assertSeeText('Mandor Alfa')
            ->assertSeeText('Mandor Beta')
            ->assertSeeText('DEMO-'.str_pad((string) $invOverdue->id, 5, '0', STR_PAD_LEFT))
            ->assertSeeText('DEMO-'.str_pad((string) $invRunning->id, 5, '0', STR_PAD_LEFT))
            ->assertSeeText('DEMO-'.str_pad((string) $invPaid->id, 5, '0', STR_PAD_LEFT));

        // Filter lewat jatuh tempo hanya memunculkan tagihan jatuh tempo
        $this->get('/panel/tagihan?status=jatuh-tempo')
            ->assertOk()
            ->assertSeeText('DEMO-'.str_pad((string) $invOverdue->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('DEMO-'.str_pad((string) $invRunning->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('DEMO-'.str_pad((string) $invPaid->id, 5, '0', STR_PAD_LEFT));

        // Filter menunggu setoran hanya memunculkan tagihan dengan setoran tunai tertunda
        $this->get('/panel/tagihan?status=menunggu-setoran')
            ->assertOk()
            ->assertSeeText('DEMO-'.str_pad((string) $invRunning->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('DEMO-'.str_pad((string) $invOverdue->id, 5, '0', STR_PAD_LEFT));

        // Filter lunas hanya memunculkan tagihan lunas
        $this->get('/panel/tagihan?status=lunas')
            ->assertOk()
            ->assertSeeText('DEMO-'.str_pad((string) $invPaid->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('DEMO-'.str_pad((string) $invOverdue->id, 5, '0', STR_PAD_LEFT));

        // Halaman Tinjauan Tunggakan menampilkan total sisa tagihan berjalan Mandor Alfa (Rp260.000) & tagihan perlu tinjauan
        $this->get('/panel/tinjauan-tunggakan')
            ->assertOk()
            ->assertSeeText('Total sisa tagihan berjalan: Rp260.000 (2 tagihan belum lunas)')
            ->assertSeeText('Tagihan demo #'.$invOverdue->id);
    }

    public function test_mandor_only_sees_own_invoices_and_non_eligible_roles_are_forbidden(): void
    {
        $this->travelTo(Carbon::parse('2030-06-15 10:00:00', 'Asia/Jakarta'));

        $admin = $this->makeUser('admin', 'Admin Isolasi');
        $mandorA = $this->makeUser('mandor', 'Mandor Satu');
        $mandorB = $this->makeUser('mandor', 'Mandor Dua');
        $dapur = $this->makeUser('dapur', 'Staf Dapur');
        $courier = $this->makeUser('pengantar', 'Staf Kurir');
        $direktur = $this->makeUser('direktur', 'Direktur Pantau');
        $pkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Telur Demo',
            'contents' => 'Nasi dan telur',
            'unit_price' => 10_000,
            'active' => true,
        ]);

        $invA = $this->seedInvoice($mandorA, $admin, $courier, $pkg, '2030-06-08', 'siang', 10, '2030-07-10');
        $invB = $this->seedInvoice($mandorB, $admin, $courier, $pkg, '2030-06-09', 'siang', 8, '2030-07-10');

        // Mandor Satu ditahan izin pesannya tetap bisa lihat ringkasan & daftar tagihan miliknya sendiri, tanpa melihat Mandor Dua
        $mandorA->forceFill(['catering_order_held' => true])->save();
        $this->actingAs($mandorA);
        $this->get('/panel')
            ->assertOk()
            ->assertSeeText('Sisa tagihan saya: Rp100.000')
            ->assertSeeText('Lihat tagihan & sisa utang')
            ->assertSeeText('Pemesanan sementara ditahan');

        $this->get('/panel/tagihan')
            ->assertOk()
            ->assertSeeText('Tagihan & sisa utang saya')
            ->assertSeeText('DEMO-'.str_pad((string) $invA->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('DEMO-'.str_pad((string) $invB->id, 5, '0', STR_PAD_LEFT))
            ->assertDontSeeText('Mandor Dua');

        // Dapur, Pengantar, dan Direktur ditolak 403
        $this->actingAs($dapur)->get('/panel/tagihan')->assertForbidden();
        $this->actingAs($courier)->get('/panel/tagihan')->assertForbidden();
        $this->actingAs($direktur)->get('/panel/tagihan')->assertForbidden();
    }

    public function test_credit_review_shows_running_debt_even_before_overdue_threshold_without_hold_button(): void
    {
        $this->travelTo(Carbon::parse('2030-06-15 10:00:00', 'Asia/Jakarta'));

        $admin = $this->makeUser('admin', 'Admin Credit');
        $mandor = $this->makeUser('mandor', 'Mandor Berjalan');
        $courier = $this->makeUser('pengantar', 'Kurir Credit');
        $pkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Berjalan',
            'contents' => 'Nasi ayam',
            'unit_price' => 15_000,
            'active' => true,
        ]);

        $this->seedInvoice($mandor, $admin, $courier, $pkg, '2030-06-12', 'siang', 10, '2030-07-10');

        $this->actingAs($admin)->get('/panel/tinjauan-tunggakan')
            ->assertOk()
            ->assertSeeText('Total sisa tagihan berjalan: Rp150.000 (1 tagihan belum lunas)')
            ->assertSeeText('Belum melewati batas 1 bulan dari jatuh tempo')
            ->assertDontSeeText('Tahan pemesanan');
    }

    public function test_uninvoiced_courier_cash_is_visible_in_ledger_and_filter_without_reducing_balance_or_allowing_early_deposit(): void
    {
        $this->travelTo(Carbon::parse('2030-06-15 10:00:00', 'Asia/Jakarta'));

        $admin = $this->makeUser('admin', 'Admin Tunai Awal');
        $mandor = $this->makeUser('mandor', 'Mandor Tunai Awal');
        $otherMandor = $this->makeUser('mandor', 'Mandor Lain');
        $courier = $this->makeUser('pengantar', 'Kurir Tunai Awal');
        $pkg = CateringDailyPackage::query()->create([
            'service_date' => null,
            'meal_session' => 'semua',
            'name' => 'Paket Tunai Awal',
            'contents' => 'Nasi ayam',
            'unit_price' => 12_000,
            'active' => true,
        ]);

        // Pesanan sudah sampai & Pengantar mencatat tunai Rp12.000, TETAPI tagihan demo BELUM diterbitkan.
        $order = CateringOrder::query()->create([
            'mandor_id' => $mandor->id,
            'service_date' => '2030-06-14',
            'meal_session' => 'siang',
            'portions' => 1,
            'status' => CateringOrder::FINALIZED,
            'final_version' => 1,
            'finalized_at' => now(),
            'dispatched_at' => now(),
            'delivery_address' => 'Pos Tunai Awal',
            'delivery_phone' => '081234567890',
        ]);
        $order->packageLines()->create([
            'package_id' => $pkg->id,
            'name' => $pkg->name,
            'contents' => $pkg->contents,
            'unit_price' => $pkg->unit_price,
            'portions' => 1,
        ]);
        CateringDemoCashCollection::query()->create([
            'order_id' => $order->id,
            'courier_id' => $courier->id,
            'amount' => 12_000,
            'collected_at' => now(),
            'payment_id' => null,
        ]);

        // Panel Admin menampilkan badge & hitungan setoran menunggu.
        $this->actingAs($admin)->get('/panel')
            ->assertOk()
            ->assertSeeText('1 setoran tunai menunggu')
            ->assertSeeText('Tunai diterima Rp12.000 · tagihan belum terbit');

        // /panel/tagihan default & filter Menunggu setoran menampilkan Rp12.000 tanpa memotong saldo atau membuka konfirmasi setoran.
        $this->get('/panel/tagihan')
            ->assertOk()
            ->assertSeeText('1 · Rp12.000')
            ->assertSeeText('Menunggu setoran (1)')
            ->assertSeeText('Tunai diterima · tagihan belum terbit')
            ->assertSeeText('Mandor Tunai Awal')
            ->assertSeeText('Periksa & terbitkan tagihan')
            ->assertDontSeeText('Konfirmasi setoran diterima');

        $this->get('/panel/tagihan?status=menunggu-setoran')
            ->assertOk()
            ->assertSeeText('Tunai diterima · tagihan belum terbit')
            ->assertSeeText('Rp12.000')
            ->assertDontSeeText('Belum ada tagihan pada filter ini.');

        // Filter belum-lunas tidak memasukkan pesanan yang tagihannya belum terbit; konfirmasi setoran tetap ditolak server.
        $this->get('/panel/tagihan?status=belum-lunas')
            ->assertOk()
            ->assertDontSeeText('Tunai diterima · tagihan belum terbit');
        $this->post("/panel/pesanan/{$order->id}/tagihan-demo/setoran")
            ->assertSessionHasErrors('demo_cash');
        $this->assertDatabaseHas('catering_demo_cash_collections', ['order_id' => $order->id, 'payment_id' => null]);

        // Mandor pemilik melihat status tunai miliknya sendiri; Mandor lain tidak melihatnya.
        $this->actingAs($mandor)->get('/panel/tagihan')
            ->assertOk()
            ->assertSeeText('Tunai diterima · tagihan belum terbit')
            ->assertSeeText('Rp12.000')
            ->assertDontSeeText('Periksa & terbitkan tagihan');
        $this->actingAs($otherMandor)->get('/panel/tagihan')
            ->assertOk()
            ->assertDontSeeText('Rp12.000')
            ->assertDontSeeText('Tunai diterima · tagihan belum terbit');
    }

    private function makeUser(string $role, string $name): User
    {
        return User::factory()->create([
            'name' => $name,
            'catering_role' => $role,
            'catering_active' => true,
            'catering_enabled_at' => now(),
            'catering_order_held' => false,
        ]);
    }

    private function seedInvoice(
        User $mandor,
        User $admin,
        User $courier,
        CateringDailyPackage $pkg,
        string $serviceDate,
        string $session,
        int $portions,
        string $dueOn,
    ): CateringDemoInvoice {
        DB::table('catering_meal_sessions')->updateOrInsert(
            ['service_date' => $serviceDate, 'meal_session' => $session],
            ['closed_by' => $admin->id, 'closed_at' => now()]
        );
        $pubId = DB::table('catering_recap_publications')->insertGetId([
            'service_date' => $serviceDate,
            'meal_session' => $session,
            'version' => (int) DB::table('catering_recap_publications')->where('service_date', $serviceDate)->where('meal_session', $session)->max('version') + 1,
            'total_portions' => $portions,
            'snapshot' => json_encode([]),
            'published_by' => $admin->id,
            'published_at' => now(),
        ]);
        $order = CateringOrder::query()->create([
            'mandor_id' => $mandor->id,
            'service_date' => $serviceDate,
            'meal_session' => $session,
            'portions' => $portions,
            'status' => CateringOrder::FINALIZED,
            'final_version' => 1,
            'finalized_at' => now(),
            'dispatched_at' => now(),
            'delivery_address' => 'Pos Demo',
            'delivery_phone' => '081234567890',
        ]);
        $order->packageLines()->create([
            'package_id' => $pkg->id,
            'name' => $pkg->name,
            'contents' => $pkg->contents,
            'unit_price' => $pkg->unit_price,
            'portions' => $portions,
        ]);
        $dispatchId = DB::table('catering_order_dispatches')->insertGetId([
            'catering_order_id' => $order->id,
            'publication_id' => $pubId,
            'reference_version' => 1,
            'reference_portions' => $portions,
            'carried_portions' => $portions,
            'package_snapshot' => json_encode([[
                'package_id' => $pkg->id,
                'name' => $pkg->name,
                'contents' => $pkg->contents,
                'portions' => $portions,
                'carried_portions' => $portions,
            ]]),
            'dispatched_by' => $admin->id,
            'courier_id' => $courier->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);
        $receiptId = DB::table('catering_delivery_receipts')->insertGetId([
            'dispatch_id' => $dispatchId,
            'recorded_by' => $courier->id,
            'received_portions' => $portions,
            'received_packages' => json_encode([$pkg->id => $portions]),
            'recorded_at' => now(),
        ]);
        $acceptanceId = DB::table('catering_package_acceptances')->insertGetId([
            'receipt_id' => $receiptId,
            'recorded_by' => $admin->id,
            'evidence_method' => 'photos',
            'recipient_label' => 'Mandor di lokasi',
            'source_note' => 'Foto bukti demo',
            'packages' => json_encode([['package_id' => $pkg->id, 'portions' => $portions]]),
            'recorded_at' => now(),
        ]);

        return CateringDemoInvoice::query()->create([
            'order_id' => $order->id,
            'acceptance_id' => $acceptanceId,
            'issued_by' => $admin->id,
            'lines' => [['name' => $pkg->name, 'portions' => $portions, 'unit_price' => $pkg->unit_price, 'subtotal' => $portions * $pkg->unit_price]],
            'total' => $portions * $pkg->unit_price,
            'issued_at' => now(),
            'due_on' => $dueOn,
        ]);
    }
}
