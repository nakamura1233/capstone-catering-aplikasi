<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringBillingPreview;
use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringDailyPackage;
use App\Models\CateringDeliveryReceipt;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CateringPackageOrderTest extends TestCase
{
    use RefreshDatabase;

    private const MENU = '/panel/pesan-paket';

    private const SLOT = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    public function test_mandor_switches_from_already_ordered_siang_to_sore_without_overwriting_siang(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin);
        $siang = $this->makePackage('Menu Siang', 'Nasi dan telur', 10_000);
        $soreSlot = array_replace(self::SLOT, ['meal_session' => 'sore']);
        $soreMenu = self::MENU.'?'.http_build_query($soreSlot);
        $siangMenu = $this->menuPath();
        $page = $this->actingAs($mandor)->get($siangMenu)->assertOk()->assertSee($soreMenu);
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$this->item($page->getContent(), $siang, 10)]])->assertRedirect('/panel');
        $this->get($siangMenu)->assertSeeText('Pesanan Siang sudah tercatat')->assertSeeText('Tambah paket ke pesanan ini');

        $this->get($soreMenu)->assertOk()->assertSeeText('Belum ada paket aktif untuk sesi Sore')
            ->assertDontSeeText('Menu Siang')->assertDontSee('data-package-order', false);
        $this->actingAs($admin);
        $sore = $this->makePackage('Menu Sore', 'Nasi dan ayam', 15_000, 'sore');
        $page = $this->actingAs($mandor)->get($soreMenu)->assertOk()->assertSeeText('Kirim pesanan Sore')->assertDontSeeText('Menu Siang')
            ->assertSee('name="meal_session" value="sore"', false);
        $this->post(self::MENU, $soreSlot + self::DELIVERY_FIXTURE + ['items' => [$this->item($page->getContent(), $sore, 6)]])
            ->assertRedirect('/panel')->assertSessionHas('order_notice', fn (string $message): bool => str_contains($message, 'Sore'));
        $this->assertDatabaseHas('catering_orders', self::SLOT + ['mandor_id' => $mandor->id, 'portions' => 10]);
        $this->assertDatabaseHas('catering_orders', $soreSlot + ['mandor_id' => $mandor->id, 'portions' => 6]);
        $this->assertDatabaseCount('catering_orders', 2);
    }

    public function test_additional_packages_update_the_same_pending_order_before_the_wib_cutoff_only(): void
    {
        $this->travelTo(Carbon::parse('2030-05-21 13:59:59', 'Asia/Jakarta'));
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin);
        $same = $this->makePackage('Menu Ayam', 'Nasi dan ayam', 12_000, 'sore');
        $new = $this->makePackage('Menu Telur', 'Nasi dan telur', 10_000, 'sore');
        $slot = array_replace(self::SLOT, ['meal_session' => 'sore']);
        $path = self::MENU.'?'.http_build_query($slot);
        $page = $this->actingAs($mandor)->get($path)->assertOk();
        $this->post(self::MENU, $slot + self::DELIVERY_FIXTURE + ['items' => [$this->item($page->getContent(), $same, 4)]])->assertRedirect('/panel');
        $page = $this->get($path)->assertSeeText('Tambah paket ke pesanan ini')->assertSeeText('14.00 WIB');
        $payload = $slot + ['expected_portions' => 4, 'items' => [$this->item($page->getContent(), $same, 2), $this->item($page->getContent(), $new, 1)]];
        $this->post(self::MENU, $payload)->assertRedirect('/panel')->assertSessionHas('order_notice');
        $this->assertDatabaseCount('catering_orders', 1);
        $this->assertDatabaseHas('catering_orders', $slot + ['portions' => 7, 'status' => 'submitted', 'delivery_address' => self::DELIVERY_FIXTURE['delivery_address']]);
        $this->assertDatabaseHas('catering_order_package_lines', ['package_id' => $same, 'portions' => 6, 'unit_price' => 12_000]);
        $this->assertDatabaseHas('catering_order_package_lines', ['package_id' => $new, 'portions' => 1]);
        $this->post(self::MENU, $payload)->assertSessionHasErrors('order');
        $this->travel(1)->seconds();
        $this->get($path)->assertSeeText('Batas tambahan sudah lewat')->assertSeeText('Menu Ayam')->assertDontSeeText('Tambah paket ke pesanan ini');
        $this->post(self::MENU, array_replace($payload, ['expected_portions' => 7]))->assertSessionHasErrors('order');
        $this->assertDatabaseHas('catering_orders', $slot + ['portions' => 7]);
        $this->assertDatabaseCount('catering_order_additions', 1);
        $id = DB::table('catering_orders')->sole()->id;
        $this->assertDatabaseHas('catering_order_additions', [
            'catering_order_id' => $id, 'requested_by' => $mandor->id, 'base_portions' => 4,
            'additional_portions' => 3, 'result_portions' => 7, 'status' => 'applied',
            'decided_by' => null, 'decided_at' => null,
        ]);
        $this->getJson("/api/v1/pesanan/{$id}/tambahan")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'applied');
        foreach ([$mandor, $admin] as $actor) {
            $this->actingAs($actor)->get("/panel/pesanan/{$id}")->assertOk()
                ->assertSeeText('4 + 3 = 7 porsi')->assertSeeText('13:59 WIB')
                ->assertDontSeeText('Belum ada tambahan')->assertDontSeeText('Menunggu keputusan')->assertDontSeeText('Ditolak');
        }
    }

    public function test_siang_cutoff_at_0900_wib_updates_dapur_temp_recap_and_locks_after_finalization_and_dispatch(): void
    {
        $this->travelTo(Carbon::parse('2030-05-21 08:59:59', 'Asia/Jakarta'));
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $dapur = User::factory()->create(['catering_role' => 'dapur']);
        $this->actingAs($admin);
        $main = $this->makePackage('Menu Siang Utama', 'Nasi ayam', 15_000, 'siang');
        $extra = $this->makePackage('Menu Siang Ekstra', 'Nasi telur', 10_000, 'siang');

        $path = $this->menuPath();
        $page = $this->actingAs($mandor)->get($path)->assertOk();
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$this->item($page->getContent(), $main, 3)]])->assertRedirect('/panel');

        $dapurRecap = '/panel/dapur/rekap?'.http_build_query(self::SLOT);
        $this->actingAs($dapur)->get($dapurRecap)->assertOk()->assertSeeText('3 porsi sementara');

        $page = $this->actingAs($mandor)->get($path)->assertOk()->assertSeeText('Tambah paket ke pesanan ini')->assertSeeText('09.00 WIB');
        $addPayload = self::SLOT + ['expected_portions' => 3, 'items' => [$this->item($page->getContent(), $main, 2), $this->item($page->getContent(), $extra, 1)]];
        $this->post(self::MENU, $addPayload)->assertRedirect('/panel')->assertSessionHas('order_notice');

        // Tambahan langsung terlihat di rekap sementara Dapur tanpa persetujuan Admin satu per satu.
        $this->actingAs($dapur)->get($dapurRecap)->assertOk()->assertSeeText('6 porsi sementara')
            ->assertSeeText('Menu Siang Utama')->assertSeeText('5 porsi')
            ->assertSeeText('Menu Siang Ekstra')->assertSeeText('1 porsi');

        // Tepat pukul 09.00 WIB batas tambahan Siang ditutup, tetapi menu tetap terlihat.
        $this->travel(1)->seconds();
        $this->actingAs($mandor)->get($path)->assertOk()
            ->assertSeeText('Batas tambahan sudah lewat')
            ->assertSeeText('09.00 WIB')
            ->assertSeeText('Menu Siang Utama')
            ->assertDontSeeText('Tambah paket ke pesanan ini');
        $this->post(self::MENU, array_replace($addPayload, ['expected_portions' => 6]))->assertSessionHasErrors('order');
        $this->assertDatabaseHas('catering_orders', self::SLOT + ['portions' => 6]);

        // Slot besok (masih sebelum 09.00 WIB): begitu Admin memfinalkan, menerbitkan rekap, & memberangkatkan, tambahan ditolak dan rekap/kiriman tetap utuh.
        $nextSlot = ['service_date' => '2030-05-22', 'meal_session' => 'siang'];
        $nextPath = self::MENU.'?'.http_build_query($nextSlot);
        $nextPage = $this->actingAs($mandor)->get($nextPath)->assertOk();
        $this->post(self::MENU, $nextSlot + self::DELIVERY_FIXTURE + ['items' => [$this->item($nextPage->getContent(), $main, 4)]])->assertRedirect('/panel');
        $nextOrderId = (int) DB::table('catering_orders')->where($nextSlot)->value('id');

        app(CateringMealSessions::class)->finalize($admin, '2030-05-22', 'siang', app(CateringOrderWorkflow::class));
        $pub = app(CateringRecapPublications::class)->publish($admin, '2030-05-22', 'siang');
        app(CateringOrderDispatches::class)->dispatch($admin, $nextOrderId, [$main => 4], $pub->version);

        $this->actingAs($mandor)->get($nextPath)->assertOk()
            ->assertSeeText('Menu Siang Utama')
            ->assertDontSeeText('Tambah paket ke pesanan ini');
        $this->post(self::MENU, $nextSlot + ['expected_portions' => 4, 'items' => [$this->item($nextPage->getContent(), $main, 1)]])
            ->assertSessionHasErrors('order');
        $this->assertDatabaseHas('catering_orders', ['id' => $nextOrderId, 'portions' => 4, 'status' => 'final']);
        $this->assertDatabaseHas('catering_order_dispatches', ['catering_order_id' => $nextOrderId, 'carried_portions' => 4]);
        $this->assertSame(4, $pub->fresh()->snapshot[0]['portions']);
    }

    public function test_addition_blocks_changed_package_price_merge_and_blocks_held_mandor(): void
    {
        $this->travelTo(Carbon::parse('2030-05-21 10:00:00', 'Asia/Jakarta'));
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin);
        $ayam = $this->makePackage('Paket Ayam Uji', 'Nasi ayam', 12_000, 'sore');
        $telur = $this->makePackage('Paket Telur Uji', 'Nasi telur', 10_000, 'sore');

        $slot = array_replace(self::SLOT, ['meal_session' => 'sore']);
        $path = self::MENU.'?'.http_build_query($slot);
        $page = $this->actingAs($mandor)->get($path)->assertOk();
        $this->post(self::MENU, $slot + self::DELIVERY_FIXTURE + ['items' => [$this->item($page->getContent(), $ayam, 3)]])->assertRedirect('/panel');

        // Admin mengubah harga Paket Ayam Uji; kartu Paket Ayam Uji di UI mengunci input, dan POST paksa langsung ke server tetap ditolak.
        $this->actingAs($admin)->patch("/panel/paket/$ayam", ['name' => 'Paket Ayam Uji', 'contents' => 'Nasi ayam', 'unit_price' => 14_000]);
        $refreshed = $this->actingAs($mandor)->get($path)->assertOk()
            ->assertSeeText('Isi atau harga paket sudah berubah sejak pesanan awal')
            ->assertDontSee('id="package-quantity-'.$ayam.'"', false)
            ->assertSee('id="package-quantity-'.$telur.'"', false);
        $this->post(self::MENU, $slot + [
            'expected_portions' => 3,
            'items' => [['package_id' => $ayam, 'fingerprint' => CateringDailyPackage::query()->findOrFail($ayam)->fingerprint(), 'portions' => 1]],
        ])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('catering_order_package_lines', ['package_id' => $ayam, 'portions' => 3, 'unit_price' => 12_000]);

        // Menambah paket lain yang belum ada di pesanan tetap diizinkan.
        $this->post(self::MENU, $slot + ['expected_portions' => 3, 'items' => [$this->item($refreshed->getContent(), $telur, 2)]])
            ->assertRedirect('/panel')->assertSessionHas('order_notice');
        $this->assertDatabaseHas('catering_orders', $slot + ['portions' => 5]);
        $this->assertDatabaseHas('catering_order_package_lines', ['package_id' => $telur, 'portions' => 2, 'unit_price' => 10_000]);

        // Mandor yang izin pesannya ditahan tidak boleh menambah paket lagi.
        $mandor->forceFill(['catering_order_held' => true])->save();
        $this->actingAs($mandor->fresh())->get($path)->assertOk()->assertDontSeeText('Tambah paket ke pesanan ini');
        $this->post(self::MENU, $slot + ['expected_portions' => 5, 'items' => [$this->item($refreshed->getContent(), $telur, 1)]])
            ->assertSessionHasErrors('order');
        $this->assertDatabaseHas('catering_orders', $slot + ['portions' => 5]);
    }

    public function test_cutoff_0900_and_1400_wib_applies_to_both_new_orders_and_additions_while_menu_stays_visible(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandorA = User::factory()->create(['catering_role' => 'mandor']);
        $mandorB = User::factory()->create(['catering_role' => 'mandor']);
        $dapur = User::factory()->create(['catering_role' => 'dapur']);
        $this->actingAs($admin);
        $siangPkg = $this->makePackage('Paket Ayam Siang', 'Nasi ayam goreng', 15_000, 'siang');
        $sorePkg = $this->makePackage('Paket Ikan Sore', 'Nasi ikan bakar', 14_000, 'sore');

        // Skenario nyata: pesan jam 07.00 sebanyak 10 porsi, lalu jam 08.00 tambah 5 porsi -> total 15 porsi & tampil di Dapur.
        $this->travelTo(Carbon::parse('2030-05-21 07:00:00', 'Asia/Jakarta'));
        $siangPath = $this->menuPath();
        $page7 = $this->actingAs($mandorA)->get($siangPath)->assertOk()->assertSee('min="2030-05-21"', false);
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$this->item($page7->getContent(), $siangPkg, 10)]])->assertRedirect('/panel');

        $this->travelTo(Carbon::parse('2030-05-21 08:00:00', 'Asia/Jakarta'));
        $page8 = $this->actingAs($mandorA)->get($siangPath)->assertOk()->assertSeeText('Tambah paket ke pesanan ini')->assertSeeText('09.00 WIB');
        $this->post(self::MENU, self::SLOT + ['expected_portions' => 10, 'items' => [$this->item($page8->getContent(), $siangPkg, 5)]])->assertRedirect('/panel');
        $this->assertDatabaseHas('catering_orders', self::SLOT + ['mandor_id' => $mandorA->id, 'portions' => 15, 'status' => 'submitted']);
        $this->actingAs($dapur)->get('/panel/dapur/rekap?'.http_build_query(self::SLOT))->assertOk()->assertSeeText('15 porsi sementara');

        // Pukul 09.00 WIB: Mandor B (belum pernah pesan) tetap bisa melihat menu Siang, tetapi pemesanan baru ditutup.
        $this->travelTo(Carbon::parse('2030-05-21 09:00:00', 'Asia/Jakarta'));
        $this->actingAs($mandorB)->get($siangPath)->assertOk()
            ->assertSeeText('Paket Ayam Siang')
            ->assertSeeText('Batas pemesanan sesi Siang sudah lewat')
            ->assertDontSeeText('Kirim pesanan Siang');
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$this->item($page7->getContent(), $siangPkg, 4)]])
            ->assertSessionHasErrors('order');
        $this->post('/panel/pesanan', self::SLOT + self::DELIVERY_FIXTURE + ['portions' => 4])
            ->assertSessionHasErrors('order');
        $this->postJson('/api/v1/pesanan', self::SLOT + ['portions' => 4])->assertConflict();
        $this->assertDatabaseMissing('catering_orders', self::SLOT + ['mandor_id' => $mandorB->id]);

        // Pukul 14.00 WIB: pemesanan baru Sore juga ditutup, menu Sore tetap tampil, dan saran panel Mandor otomatis loncat ke besok.
        $soreSlot = array_replace(self::SLOT, ['meal_session' => 'sore']);
        $sorePath = self::MENU.'?'.http_build_query($soreSlot);
        $this->travelTo(Carbon::parse('2030-05-21 14:00:00', 'Asia/Jakarta'));
        $this->actingAs($mandorB)->get($sorePath)->assertOk()
            ->assertSeeText('Paket Ikan Sore')
            ->assertSeeText('Batas pemesanan sesi Sore sudah lewat')
            ->assertDontSeeText('Kirim pesanan Sore');
        $this->post(self::MENU, $soreSlot + self::DELIVERY_FIXTURE + ['items' => [['package_id' => $sorePkg, 'fingerprint' => CateringDailyPackage::query()->findOrFail($sorePkg)->fingerprint(), 'portions' => 3]]])
            ->assertSessionHasErrors('order');
        $this->actingAs($mandorB)->get('/panel')->assertOk()->assertSeeText('22/05/2030 · Siang');

        // Sesi ditutup manual Admin sebelum cutoff (besok): Mandor A sudah pesan -> Admin finalkan -> Mandor B tetap lihat menu read-only tanpa tombol kirim.
        $tomorrowSlot = ['service_date' => '2030-05-22', 'meal_session' => 'siang'];
        $tomorrowPath = self::MENU.'?'.http_build_query($tomorrowSlot);
        $this->actingAs($mandorA)->post(self::MENU, $tomorrowSlot + self::DELIVERY_FIXTURE + ['items' => [$this->item($page7->getContent(), $siangPkg, 2)]])->assertRedirect('/panel');
        app(CateringMealSessions::class)->finalize($admin, '2030-05-22', 'siang', app(CateringOrderWorkflow::class));
        $this->actingAs($mandorB)->get($tomorrowPath)->assertOk()
            ->assertSeeText('Sesi sudah ditutup.')
            ->assertSeeText('Paket Ayam Siang')
            ->assertDontSeeText('Kirim pesanan Siang');
    }

    public static function shortfallDecisions(): array
    {
        return ['send supplement' => [true], 'close unsent' => [false]];
    }

    #[DataProvider('shortfallDecisions')]
    public function test_package_order_through_shortfall_decision_preserves_original_quantities(bool $sendSupplement): void
    {
        Storage::fake('local');
        $photo = static fn () => UploadedFile::fake()->createWithContent('serah-terima.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR4sAAAAASUVORK5CYII='));
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $otherMandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($admin);
        $egg = $this->makePackage('Paket Telur', 'Nasi dan telur', 10_000);
        $chicken = $this->makePackage('Paket Ayam', 'Nasi, ayam, telur, dan sayur', 20_000);
        $otherSlot = $this->makePackage('Paket Sore', 'Nasi dan ayam', 15_000, 'sore');
        $this->patch("/panel/paket/$otherSlot/status", ['active' => '0']);
        $menu = $this->menuPath();

        $this->actingAs($mandor)->get('/panel')->assertOk()->assertSee(self::MENU);
        $page = $this->get($menu)->assertOk()->assertSeeText('Paket Telur')->assertSeeText('Paket Ayam')->assertDontSeeText('Paket Sore');
        $items = [$this->item($page->getContent(), $egg, 6), $this->item($page->getContent(), $chicken, 4)];
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => $items, 'portions' => 1, 'unit_price' => 1])->assertRedirect('/panel')->assertSessionHas('order_notice');
        $order = DB::table('catering_orders')->sole();
        $this->assertSame(10, $order->portions);
        $this->assertSame($mandor->id, $order->mandor_id);
        $this->assertDatabaseHas('catering_order_package_lines', ['order_id' => $order->id, 'package_id' => $egg, 'name' => 'Paket Telur', 'contents' => 'Nasi dan telur', 'unit_price' => 10_000, 'portions' => 6]);
        $this->assertDatabaseHas('catering_order_package_lines', ['order_id' => $order->id, 'package_id' => $chicken, 'unit_price' => 20_000, 'portions' => 4]);
        $this->from($menu)->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => $items])->assertRedirect($menu)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('catering_orders', 1);
        $this->assertDatabaseCount('catering_order_package_lines', 2);
        $this->actingAs($admin)->patch("/panel/paket/$egg", ['name' => 'Telur Baru', 'contents' => 'Isi baru', 'unit_price' => 14_000]);
        $this->patch("/panel/paket/$chicken/status", ['active' => '0']);
        $detail = '/panel/pesanan/'.$order->id;
        $this->actingAs($mandor)->get($detail)->assertOk()->assertSeeText('Paket Telur')->assertSeeText('Nasi dan telur')
            ->assertSeeText('Rp140.000')->assertDontSeeText('Telur Baru');
        $this->actingAs($otherMandor)->get($detail)->assertForbidden();
        $this->actingAs($admin)->post('/panel/rekap/finalisasi', self::SLOT)->assertSessionHas('recap_notice');
        $dispatch = "$detail/keberangkatan";
        $carried = ['reference_version' => 1, 'carried_packages' => [$egg => 6, $chicken => 3]];
        $this->post($dispatch, $carried)->assertSessionHasErrors('dispatch');
        $this->post('/panel/rekap/terbitkan', self::SLOT)->assertSessionHas('recap_notice');
        $this->assertDatabaseCount('catering_recap_publications', 1);
        $this->actingAs($mandor)->post($dispatch, $carried)->assertForbidden();
        $this->actingAs($admin);
        $this->get($detail)->assertOk()->assertSee('name="carried_packages['.$egg.']"', false)->assertSeeText('Tandai sedang diantar');
        $this->post($dispatch, ['carried_portions' => 10, 'reference_version' => 1])->assertSessionHasErrors('dispatch');
        foreach ([[$egg => 6], [$egg => 6, $otherSlot => 3], [$egg => 6, $chicken => 5], [$egg => 0, $chicken => 0]] as $invalid) {
            $this->post($dispatch, array_replace($carried, ['carried_packages' => $invalid]))->assertSessionHasErrors('dispatch');
        }
        $this->post($dispatch, array_replace($carried, ['reference_version' => 2]))->assertSessionHasErrors('dispatch');
        $this->assertDatabaseCount('catering_order_dispatches', 0);
        $this->post($dispatch, $carried)->assertSessionHas('dispatch_notice');
        $record = CateringOrderDispatch::query()->sole();
        $this->assertSame(10, $record->reference_portions);
        $this->assertSame(9, $record->carried_portions);
        $this->assertEquals(['package_id' => $chicken, 'name' => 'Paket Ayam', 'contents' => 'Nasi, ayam, telur, dan sayur', 'portions' => 4, 'carried_portions' => 3], $record->package_snapshot[1]);
        $this->post($dispatch, $carried)->assertSessionHasErrors('dispatch');
        $this->get($detail)->assertOk()->assertSeeText('Paket Ayam: 4 acuan · 3 dibawa');

        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $this->post("$detail/pengantar", ['courier_id' => $courier->id])->assertSessionHas('delivery_notice');
        $receiptUrl = '/panel/pengantaran/'.$record->id.'/selesai';
        $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Paket Ayam: 4 acuan · 3 dibawa')
            ->assertSee('name="received_packages['.$chicken.']" value="3"', false)->assertSeeText('Catat paket sampai')->assertSee('multipart/form-data');
        $this->post($receiptUrl, ['received_portions' => 9])->assertSessionHasErrors('delivery');
        foreach ([[$egg => 6], [$egg => 6, $otherSlot => 3], [$egg => 6, $chicken => 4], [$egg => 0, $chicken => 0]] as $invalid) {
            $this->post($receiptUrl, ['received_packages' => $invalid, 'delivery_photo' => $photo()])->assertSessionHasErrors('delivery');
        }
        $arrived = ['received_packages' => [$egg => 6, $chicken => 2]];
        $this->post($receiptUrl, $arrived + ['delivery_photo' => $photo()])->assertSessionHasErrors('discrepancy_note');
        $this->assertDatabaseCount('catering_delivery_receipts', 0);
        $report = $arrived + ['discrepancy_note' => 'Dua Paket Ayam diserahkan.'];
        $otherCourier = User::factory()->create(['catering_role' => 'pengantar']);
        $this->actingAs($otherCourier)->post($receiptUrl, $report + ['delivery_photo' => $photo()])->assertNotFound();
        $this->actingAs($courier)->post($receiptUrl, $report)->assertSessionHasErrors('delivery_photo');
        $this->post($receiptUrl, $report + ['delivery_photo' => UploadedFile::fake()->createWithContent('bukti.svg', '<svg/>')])->assertSessionHasErrors('delivery_photo');
        $this->post($receiptUrl, $report + ['delivery_photo' => $photo()])->assertSessionHas('delivery_notice');
        $receipt = CateringDeliveryReceipt::query()->sole();
        $this->assertSame(8, $receipt->received_portions);
        $this->assertEquals([$egg => 6, $chicken => 2], $receipt->received_packages);
        $this->assertSame($courier->id, $receipt->recorded_by);
        $this->assertSame($report['discrepancy_note'], $receipt->discrepancy_note);
        $this->post($receiptUrl, $report + ['delivery_photo' => $photo()])->assertSessionHasErrors('delivery');
        $this->assertNotNull($receipt->photo_path);
        Storage::disk('local')->assertExists($receipt->photo_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('catering-delivery-photos'));
        $this->get("$detail/foto-pengantaran/awal")->assertForbidden();
        $this->actingAs($admin)->get($detail)->assertOk()->assertSeeText('Lihat foto kiriman awal');
        $response = $this->get("$detail/foto-pengantaran/awal")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($photo()->getContent(), $response->streamedContent());
        $this->assertDatabaseCount('catering_delivery_receipts', 1);
        $preview = "$detail/pratinjau-tagihan";
        $proof = "$detail/bukti-penerimaan-paket";
        $bill = "$detail/tagihan-demo";
        $cash = "/panel/pengantaran/{$record->id}/tunai-demo";
        $deposit = "$bill/setoran";
        if ($sendSupplement) {
            $this->actingAs($otherCourier)->post($cash, ['amount' => 30_000])->assertNotFound();
            $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Catat tunai diterima');
            $this->post($cash, ['amount' => 100_001])->assertSessionHasErrors('demo_cash');
            $this->post($cash, ['amount' => 30_000])->assertRedirect('/panel');
            $this->post($cash, ['amount' => 30_000])->assertSessionHasErrors('demo_cash');
            $this->get('/panel')->assertOk()->assertSeeText('Tunai diterima · menunggu setoran');
            $this->actingAs($admin)->post($deposit)->assertSessionHasErrors('demo_cash');
            $this->assertDatabaseCount('catering_demo_payments', 0);
        }
        $evidence = ['recipient_label' => 'Wakil Mandor Demo', 'source_note' => 'Konfirmasi jumlah per paket pada catatan demo.', 'quantities_match' => '1'];
        $this->actingAs($admin)->get($detail)->assertOk()->assertSeeText('Paket Ayam: 4 acuan · 3 dibawa · 2 sampai')
            ->assertSeeText('Dua Paket Ayam diserahkan.')->assertSeeText('Buka simulasi nilai paket');
        $this->get($preview)->assertOk()->assertSeeText('Perhitungan ditahan.')->assertDontSeeText('Total simulasi:');
        $this->get($proof)->assertOk()->assertSeeText('Kekurangan paket belum diputuskan.')->assertDontSeeText('Simpan bukti penerimaan');
        $this->post($proof, $evidence)->assertSessionHasErrors('package_acceptance');
        $this->post($proof, ['evidence_method' => 'photos'])->assertSessionHasErrors('package_acceptance');
        $this->get($detail)->assertOk()->assertSeeText('Paket Ayam: kurang 2 dari acuan, kurang 1 dari jumlah dibawa')
            ->assertDontSeeText('Jumlah cocok, sudah diperiksa');
        $queue = '/panel/pengantaran/pemeriksaan';
        $this->get($queue)->assertOk()->assertSeeText('Paket Ayam: 4 acuan · 3 dibawa · 2 sampai');
        $review = "$detail/pemeriksaan";
        $this->actingAs($courier)->post($review, ['outcome' => 'follow_up', 'notes' => 'Bukan Admin.'])->assertForbidden();
        $this->actingAs($admin)->post($review, ['outcome' => 'checked'])->assertSessionHasErrors('review');
        $this->post($review, ['outcome' => 'follow_up'])->assertSessionHasErrors('notes');
        $supplementUrl = "$detail/susulan";
        $closureUrl = "$detail/tutup-sisa";
        $assignment = ['courier_id' => $courier->id];
        $closure = [];
        $this->actingAs($courier)->post($supplementUrl, $assignment)->assertForbidden();
        $this->post($closureUrl, $closure)->assertForbidden();
        $this->actingAs($admin);
        $shortfall = [['package_id' => $chicken, 'name' => 'Paket Ayam', 'contents' => 'Nasi, ayam, telur, dan sayur', 'portions' => 2]];
        $this->get($detail)->assertOk()->assertSeeText('Paket Ayam: 2 porsi')->assertSeeText('Kirim 2 porsi susulan')->assertSeeText('Tidak disusulkan');
        if ($sendSupplement) {
            $this->post($supplementUrl, $assignment + ['portions' => 1])->assertSessionHas('delivery_notice');
            $this->post($closureUrl, $closure)->assertSessionHasErrors('shortfall');
            $supplement = $receipt->supplement()->sole();
            $this->assertEquals($shortfall, $supplement->packages);
            $this->assertNull($supplement->received_at);
            $this->get($detail)->assertOk()->assertSeeText('Total tercatat sampai: 8 dari 10 porsi');
            $this->get($queue.'?status=supplement')->assertOk()->assertSeeText('Menunggu susulan');
            $this->get($preview)->assertOk()->assertSeeText('Susulan belum tercatat sampai.')->assertDontSeeText('Total simulasi:');
            $this->post($proof, $evidence)->assertSessionHasErrors('package_acceptance');
            $finish = '/panel/pengantaran/susulan/'.$supplement->id.'/selesai';
            $full = ['received_packages' => [$chicken => 2]];
            $this->actingAs($otherCourier)->post($finish, $full + ['delivery_photo' => $photo()])->assertNotFound();
            $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Paket Ayam: 2 porsi');
            $this->post($finish, ['received_portions' => 2])->assertSessionHasErrors('supplement');
            $this->post($finish, ['received_packages' => [$egg => 2], 'delivery_photo' => $photo()])->assertSessionHasErrors('supplement');
            $this->post($finish, ['received_packages' => [$chicken => 1], 'delivery_photo' => $photo()])->assertSessionHasErrors('supplement');
            $this->post($finish, $full)->assertSessionHasErrors('delivery_photo');
            $this->post($finish, $full + ['delivery_photo' => $photo()])->assertSessionHas('delivery_notice');
            $this->post($finish, $full + ['delivery_photo' => $photo()])->assertSessionHasErrors('supplement');
            $this->assertNotNull($supplement->fresh()->photo_path);
            Storage::disk('local')->assertExists($supplement->fresh()->photo_path);
            $this->assertCount(2, Storage::disk('local')->allFiles('catering-delivery-photos'));
            $this->actingAs($admin)->get("$detail/foto-pengantaran/susulan")->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->actingAs($admin)->get($detail)->assertOk()->assertSeeText('Total tercatat sampai: 10 dari 10 porsi');
            $this->get($queue.'?status=supplement')->assertOk()->assertSeeText('Susulan sudah tercatat sampai');
        } else {
            $this->post($closureUrl, $closure)->assertSessionHas('delivery_notice');
            $this->post($supplementUrl, $assignment)->assertSessionHasErrors('supplement');
            $this->assertEquals($shortfall, $receipt->shortfallClosure()->sole()->packages);
            $this->get($detail)->assertOk()->assertSeeText('Sisa ditutup tanpa susulan')->assertSeeText('Sampai 8 porsi · Tidak disusulkan 2 porsi')
                ->assertSeeText('Susulan tidak dapat dipenuhi.');
            $this->get($queue.'?status=shortfall_closed')->assertOk()->assertSeeText('Paket Ayam');
        }
        $this->assertEquals($arrived['received_packages'], $receipt->fresh()->received_packages);
        $this->post("$detail/konfirmasi-penerima", ['recipient_label' => 'Penerima demo', 'confirmed_portions' => 8, 'source_note' => 'Uji jalur lama.'])
            ->assertSessionHasErrors('recipient_confirmation');
        $this->get($queue)->assertOk()->assertDontSeeText('Paket Ayam');
        $this->assertDatabaseCount('catering_delivery_reviews', 0);
        $this->assertDatabaseCount('catering_delivery_clarifications', 0);
        $this->assertDatabaseCount('catering_delivery_supplements', $sendSupplement ? 1 : 0);
        $this->assertDatabaseCount('catering_delivery_shortfall_closures', $sendSupplement ? 0 : 1);
        $this->assertDatabaseCount('catering_recipient_confirmations', 0);
        $basis = app(CateringBillingPreview::class)->forOrder($record->order);
        $this->assertSame($sendSupplement ? 10 : 8, $basis['portions']);
        $this->assertSame($sendSupplement ? 140_000 : 100_000, array_sum(array_column($basis['lines'], 'subtotal')));
        $this->get($preview)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText($sendSupplement ? 'Total simulasi: Rp140.000' : 'Total simulasi: Rp100.000')
            ->assertSeeText('Rp10.000')->assertSeeText('Rp20.000')->assertDontSeeText('Rp14.000')->assertDontSee('name="unit_price"', false)
            ->assertSeeText('Bukan tagihan resmi');
        $this->post($preview, ['unit_price' => 1])->assertRedirect($preview);
        $this->get($detail)->assertOk()->assertSeeText('Catat bukti penerimaan paket');
        $this->get($proof)->assertOk()->assertSeeText($sendSupplement ? 'Paket Ayam: 4 porsi' : 'Paket Ayam: 2 porsi');
        $this->post($bill)->assertSessionHasErrors('demo_invoice');
        $this->post($proof, ['recipient_label' => 'Wakil Mandor Demo'])->assertSessionHasErrors(['source_note', 'quantities_match']);
        $this->actingAs($courier)->post($proof, $evidence)->assertForbidden();
        $this->actingAs($admin)->get($proof)->assertOk()->assertSeeText('Sahkan penerimaan dari foto');
        $this->post($proof, ['evidence_method' => 'photos', 'portions' => 99])->assertRedirect($proof)->assertSessionHas('package_acceptance_notice');
        $this->assertDatabaseHas('catering_package_acceptances', ['receipt_id' => $receipt->id, 'recorded_by' => $admin->id, 'evidence_method' => 'photos']);
        $saved = $receipt->packageAcceptance()->sole();
        $this->assertEquals([$egg => 6, $chicken => $sendSupplement ? 4 : 2], array_column($saved->packages, 'portions', 'package_id'));
        $this->post($proof, $evidence)->assertSessionHasErrors('package_acceptance');
        $this->get($proof)->assertOk()->assertSeeText('Foto serah terima diperiksa Admin')->assertDontSeeText('Sahkan penerimaan dari foto');

        $total = $sendSupplement ? 140_000 : 100_000;
        $this->get($bill)->assertOk()->assertSeeText('DEMO — bukan tagihan resmi')->assertSeeText('Terbitkan tagihan demo');
        $this->actingAs($mandor)->post($bill)->assertForbidden();
        $this->actingAs($admin)->post($bill, ['total' => 1])->assertRedirect($bill);
        $this->assertDatabaseHas('catering_demo_invoices', ['order_id' => $order->id, 'due_on' => '2030-06-10']);
        if ($sendSupplement) {
            $this->travelTo(Carbon::parse('2030-07-10 09:00:00'));
            $credit = '/panel/tinjauan-tunggakan';
            $state = "$credit/mandor/{$mandor->id}";
            $this->post("$credit/kebijakan", ['months' => 3])->assertRedirect($credit);
            $this->get($credit)->assertOk()->assertDontSeeText('Perlu tinjauan');
            $this->post($state, ['action' => 'hold', 'reason' => 'Belum cukup umur'])->assertSessionHasErrors('credit');
            $this->post("$credit/kebijakan", ['months' => 1])->assertRedirect($credit);
            $this->get($credit)->assertOk()->assertSeeText('Perlu tinjauan')->assertSeeText('10/06/2030');
            $this->actingAs($mandor)->post($state, ['action' => 'hold', 'reason' => 'uji akses'])->assertForbidden();
            $legacy = $this->postJson('/api/v1/pesanan', ['service_date' => '2030-07-11', 'meal_session' => 'sore', 'portions' => 1])->assertCreated();
            $legacyId = $legacy->json('data.id');
            app(CateringMealSessions::class)->finalize($admin, '2030-07-11', 'sore', app(CateringOrderWorkflow::class));
            $this->actingAs($admin)->post($state, ['action' => 'hold', 'reason' => 'Tagihan bulanan belum dilunasi.'])->assertRedirect($credit);
            $newSlot = ['service_date' => '2030-07-12', 'meal_session' => 'siang'];
            $nextPackage = CateringDailyPackage::query()->create($newSlot + ['name' => 'Paket berikutnya', 'contents' => 'Nasi telur', 'unit_price' => 10_000, 'active' => true]);
            $this->actingAs($mandor->fresh())->get('/panel')->assertOk()->assertSeeText('Pemesanan sementara ditahan.');
            $this->get($bill)->assertOk();
            $this->from("/panel/pesanan/$legacyId")->post("/panel/pesanan/$legacyId/tambahan", ['additional_portions' => 1, 'reason' => 'Uji tambahan ditahan.'])->assertSessionHasErrors('addition');
            $this->assertDatabaseCount('catering_order_additions', 0);
            $this->postJson('/api/v1/pesanan', ['service_date' => '2030-07-12', 'meal_session' => 'sore', 'portions' => 1])->assertConflict()->assertJsonFragment(['message' => 'Pemesanan sementara ditahan. Hubungi Admin.']);
            $this->post('/panel/pesan-paket', $newSlot + self::DELIVERY_FIXTURE + ['items' => [['package_id' => $nextPackage->id, 'fingerprint' => $nextPackage->fingerprint(), 'portions' => 1]]])->assertSessionHasErrors('order');
            $this->assertDatabaseHas('catering_orders', ['id' => $order->id, 'status' => 'final']);
            $this->actingAs($admin);
        }
        $this->assertDatabaseHas('catering_demo_invoices', ['order_id' => $order->id, 'acceptance_id' => $saved->id, 'total' => $total]);
        $this->post($bill)->assertSessionHasErrors('demo_invoice');
        $this->assertDatabaseCount('catering_demo_invoices', 1);
        $this->get($bill)->assertOk()->assertSeeText('Sisa tagihan: Rp'.number_format($total, 0, ',', '.'));
        $this->actingAs($otherMandor)->get($bill)->assertNotFound();
        $this->actingAs($mandor)->get($bill)->assertOk()->assertDontSeeText('Catat pembayaran demo');

        $cashPaid = $sendSupplement ? 30_000 : 0;
        if ($sendSupplement) {
            $this->get($bill)->assertOk()->assertSeeText('Menunggu setoran Pengantar')->assertDontSeeText('Konfirmasi setoran diterima')->assertDontSeeText($courier->name);
            $this->actingAs($courier)->post($deposit)->assertForbidden();
            $this->actingAs($admin)->get($bill)->assertOk()->assertSeeText('Menunggu setoran Pengantar')->assertSeeText('Sisa tagihan: Rp140.000');
            $this->post("$bill/pembayaran", ['reference' => 'DEMO-DUPLIKAT', 'amount' => 140_000, 'method' => 'tunai'])->assertSessionHasErrors('demo_payment');
            $this->post($deposit, ['amount' => 1])->assertRedirect($bill);
            $this->post($deposit)->assertSessionHasErrors('demo_cash');
            $this->assertDatabaseHas('catering_demo_payments', ['amount' => 30_000, 'recorded_by' => $admin->id, 'method' => 'tunai']);
            $this->get($bill)->assertOk()->assertSeeText('Sisa tagihan: Rp110.000')->assertSeeText('Setoran dikonfirmasi');
        }

        $this->actingAs($mandor);
        $payment = ['reference' => 'DEMO-TF-001', 'amount' => 30_000, 'method' => 'transfer'];
        $this->post("$bill/pembayaran", $payment)->assertForbidden();
        $this->actingAs($admin)->post("$bill/pembayaran", [...$payment, 'amount' => $total + 1])->assertSessionHasErrors('demo_payment');
        $this->post("$bill/pembayaran", $payment)->assertRedirect($bill);
        $this->post("$bill/pembayaran", $payment)->assertSessionHasErrors('demo_payment');
        $this->assertDatabaseCount('catering_demo_payments', $sendSupplement ? 2 : 1);
        $remaining = $total - 30_000 - $cashPaid;
        $this->get($bill.'?plafon='.$remaining)->assertOk()->assertSeeText('Sisa tagihan: Rp'.number_format($remaining, 0, ',', '.'))->assertSeeText('Tepat pada batas, tidak melewati plafon.');
        $this->get($bill.'?plafon='.($remaining - 1))->assertOk()->assertSeeText('Saldo demo melewati plafon.');
        $this->post("$bill/pembayaran", ['reference' => 'DEMO-TF-002', 'amount' => $remaining, 'method' => 'tunai'])->assertRedirect($bill);
        $this->get($bill)->assertOk()->assertSeeText('Lunas')->assertSeeText('Sisa tagihan: Rp0');
        if ($sendSupplement) {
            $this->get($credit)->assertOk()->assertSeeText('Izin pesan ditahan')->assertDontSeeText('Perlu tinjauan');
            $this->actingAs($mandor)->postJson('/api/v1/pesanan', ['service_date' => '2030-07-12', 'meal_session' => 'sore', 'portions' => 1])->assertConflict();
            $this->actingAs($admin)->post($state, ['action' => 'release', 'reason' => 'Pelunasan sudah diperiksa.'])->assertRedirect($credit);
            $this->assertDatabaseCount('catering_order_permission_events', 2);
            $this->actingAs($mandor)->post('/panel/pesan-paket', $newSlot + self::DELIVERY_FIXTURE + ['items' => [['package_id' => $nextPackage->id, 'fingerprint' => $nextPackage->fingerprint(), 'portions' => 1]]])->assertRedirect('/panel');
            $this->travelBack();
        }
        $director = User::factory()->create(['catering_role' => 'direktur']);
        $this->actingAs($director)->get('/panel/direktur/pantau?'.http_build_query(self::SLOT))->assertOk()
            ->assertSeeText($sendSupplement ? 'Kiriman lengkap · susulan sampai' : 'Selesai · sisa ditutup')
            ->assertSeeText('8 sampai pada kiriman awal')->assertDontSeeText('Rp140.000')->assertDontSeeText('Dua Paket Ayam diserahkan.');
        $this->actingAs($mandor)->get($preview)->assertForbidden();
        $this->post("$detail/tambahan", ['additional_portions' => 1, 'reason' => 'Tambah satu.'])->assertSessionHasErrors('addition');
        $this->assertDatabaseCount('catering_order_additions', 0);
    }

    public function test_stale_unavailable_and_foreign_slot_packages_cannot_create_orders_or_be_bypassed_by_plain_submission(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($admin);
        $egg = $this->makePackage('Paket Telur', 'Nasi dan telur', 10_000);
        $foreign = $this->makePackage('Paket Sore', 'Nasi dan ayam', 20_000, 'sore');
        $menu = $this->menuPath();
        $this->get($menu)->assertForbidden();
        $page = $this->actingAs($mandor)->get($menu)->assertOk()->assertDontSeeText('Paket Sore');
        $item = $this->item($page->getContent(), $egg, 1);
        $this->from($menu)->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$item, $item]])->assertRedirect($menu)->assertSessionHasErrors('items.0.package_id');
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [array_replace($item, ['portions' => null])]])->assertRedirect($menu)->assertSessionHasErrors('items');
        $this->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [array_replace($item, ['package_id' => $foreign])]])->assertRedirect($menu)->assertSessionHasErrors('order');
        $this->actingAs($admin)->patch("/panel/paket/$egg", ['name' => 'Paket Telur', 'contents' => 'Nasi dan telur', 'unit_price' => 12_000]);
        $this->actingAs($mandor)->from($menu)->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$item]])->assertRedirect($menu)
            ->assertSessionHasErrors(['order' => 'Paket pilihan sudah berubah; tinjau kembali isi dan harganya.']);
        $this->get($menu)->assertOk()->assertSeeText('Rp12.000');
        $this->postJson('/api/v1/pesanan', self::SLOT + ['portions' => 1])->assertConflict();
        $this->actingAs($admin)->patch("/panel/paket/$egg/status", ['active' => '0']);
        $this->actingAs($mandor)->from($menu)->post(self::MENU, self::SLOT + self::DELIVERY_FIXTURE + ['items' => [$item]])->assertRedirect($menu)->assertSessionHasErrors('order');
        $this->get($menu)->assertOk()->assertDontSeeText('Paket Telur');
        $this->assertDatabaseCount('catering_orders', 0);
        $this->assertDatabaseCount('catering_order_package_lines', 0);
    }

    public function test_admin_checks_matching_packages_without_retyping_quantities_or_entering_notes(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $package = CateringDailyPackage::query()->create(self::SLOT + ['name' => 'Paket Telur', 'contents' => 'Nasi dan telur', 'unit_price' => 10_000, 'active' => true]);
        $order = app(CateringOrderSubmissions::class)->submitPackages($mandor, self::SLOT['service_date'], 'siang', [
            ['package_id' => $package->id, 'fingerprint' => $package->fingerprint(), 'portions' => 3],
        ], self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, [$package->id => 3], 1);
        $deliveries = app(CateringDeliveries::class);
        $deliveries->assign($admin, $order->id, $courier->id);
        $dispatch = $order->dispatchRecord()->sole();
        $deliveries->complete($courier, $dispatch->id, [$package->id => 3]);

        $detail = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->get("$detail/pratinjau-tagihan")->assertOk()->assertSeeText('Total simulasi: Rp30.000');
        $this->get($detail)->assertOk()->assertSeeText('Kiriman lengkap')->assertSeeText('Jumlah cocok, sudah diperiksa')
            ->assertDontSeeText('Kirim 0 porsi susulan');
        $this->get('/panel/pengantaran/pemeriksaan')->assertOk()->assertDontSeeText('Paket Telur');
        $this->post("$detail/susulan", ['courier_id' => $courier->id])->assertSessionHasErrors('supplement');
        $this->post("$detail/tutup-sisa", [])->assertSessionHasErrors('shortfall');
        $this->post("$detail/pemeriksaan", ['outcome' => 'checked'])->assertSessionHas('delivery_notice');
        $this->get($detail)->assertOk()->assertSeeText('Selesai · sudah diperiksa')->assertDontSeeText('Buka pratinjau draf tagihan');
        $this->assertDatabaseHas('catering_delivery_reviews', ['receipt_id' => $dispatch->receipt()->sole()->id, 'outcome' => 'checked', 'notes' => '']);
    }

    private function makePackage(string $name, string $contents, int $price, string $session = 'siang'): int
    {
        $this->post('/panel/paket', ['meal_session' => $session, 'name' => $name, 'contents' => $contents, 'unit_price' => $price])->assertSessionHas('menu_notice');

        return DB::table('catering_daily_packages')->where('name', $name)->value('id');
    }

    private function menuPath(): string
    {
        return self::MENU.'?'.http_build_query(self::SLOT);
    }

    private function item(string $html, int $id, int $portions): array
    {
        $this->assertSame(1, preg_match('/id="package-fingerprint-'.$id.'"[^>]*value="([a-f0-9]{64})"/', $html, $matches));

        return ['package_id' => $id, 'fingerprint' => $matches[1], 'portions' => $portions];
    }
}
