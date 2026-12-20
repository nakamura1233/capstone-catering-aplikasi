<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringDeliveryReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_even_matching_quantities_need_an_explicit_admin_review_without_billing(): void
    {
        [$admin, $courier, $order] = $this->delivery(10, 10);
        $path = '/panel/pesanan/'.$order->id;
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();
        $this->actingAs($admin)->get($path)->assertOk()->assertSeeText('Selesai · menunggu pemeriksaan Admin')->assertSeeText('Catat pemeriksaan');
        $this->assertDatabaseCount('catering_delivery_reviews', 0);
        $this->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => 'Jumlah cocok dengan catatan Pengantar.', 'reviewed_by' => $courier->id])
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_delivery_reviews', ['receipt_id' => $receipt->id, 'reviewed_by' => $admin->id, 'outcome' => 'checked']);
        $this->get($path)->assertOk()->assertSeeText('Selesai · sudah diperiksa')->assertSeeText('belum menetapkan kelayakan tagihan')->assertDontSeeText('Catat pemeriksaan');
        $this->get('/panel')->assertOk()->assertSeeText('Selesai · sudah diperiksa');
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Pengiriman ulang.'])->assertRedirect($path)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('catering_delivery_reviews', 1);
        $this->assertDatabaseHas('catering_delivery_reviews', ['receipt_id' => $receipt->id, 'outcome' => 'checked']);
    }

    public function test_shortage_is_preserved_and_requires_follow_up_without_adjusting_original_quantities(): void
    {
        [$admin, $courier, $order] = $this->delivery(9, 8);
        $path = '/panel/pesanan/'.$order->id;
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();
        $this->actingAs($courier)->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Bukan kewenangan.'])->assertForbidden();
        $this->actingAs($admin)->get($path)->assertOk()->assertSeeText('Kurang 2 porsi dari acuan')->assertSeeText('Kurang 1 porsi dari jumlah dibawa');
        $this->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => 'Coba abaikan selisih.'])->assertRedirect($path)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('catering_delivery_reviews', 0);
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Hubungi dapur untuk klarifikasi selisih.'])
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_delivery_reviews', ['receipt_id' => $receipt->id, 'outcome' => 'follow_up']);
        $this->get($path)->assertOk()->assertSeeText('Selesai · perlu tindak lanjut')->assertSeeText('Hubungi dapur untuk klarifikasi selisih.');
        $this->assertSame(10, $order->fresh()->portions);
        $this->assertSame(8, $receipt->fresh()->received_portions);
    }

    public function test_review_requires_receipt_and_a_note_even_when_quantities_match(): void
    {
        [$admin, , $order] = $this->delivery(10, null);
        $path = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->get($path)->assertOk()->assertDontSeeText('Catat pemeriksaan');
        $this->from($path)->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => ' '])->assertRedirect($path)->assertSessionHasErrors('notes');
        $this->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => 'Belum ada konfirmasi.'])->assertRedirect($path)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('catering_delivery_reviews', 0);
    }

    public function test_admin_can_flag_a_problem_even_when_all_quantities_match(): void
    {
        [$admin, , $order] = $this->delivery(10, 10);
        $path = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Konfirmasi penerima belum diperoleh.'])
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSeeText('Selesai · perlu tindak lanjut');
    }

    public function test_admin_can_record_one_clarification_without_closing_follow_up_or_overwriting_facts(): void
    {
        [$admin, $courier, $order] = $this->delivery(9, 9);
        $path = '/panel/pesanan/'.$order->id;
        $clarify = "$path/klarifikasi";
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();
        $note = 'Petugas kemas mengonfirmasi hanya 9 porsi yang dikemas.';

        $this->actingAs($courier)->post($clarify, ['clarification_note' => $note])->assertForbidden();
        $this->actingAs($admin)->post($clarify, ['clarification_note' => $note])->assertRedirect($path)->assertSessionHasErrors('clarification');
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Periksa jumlah di pembungkusan.'])->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSeeText('Simpan hasil klarifikasi');
        $this->from($path)->post($clarify, ['clarification_note' => ' '])->assertRedirect($path)->assertSessionHasErrors('clarification_note');
        $this->assertDatabaseCount('catering_delivery_clarifications', 0);
        $this->freezeSecond();
        $this->post($clarify, ['clarification_note' => $note, 'recorded_by' => $courier->id])->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->post($clarify, ['clarification_note' => 'Timpa catatan.'])->assertRedirect($path)->assertSessionHasErrors('clarification');
        $this->assertDatabaseCount('catering_delivery_clarifications', 1);
        $this->assertDatabaseHas('catering_delivery_clarifications', ['receipt_id' => $receipt->id, 'recorded_by' => $admin->id, 'notes' => $note, 'recorded_at' => now()->toDateTimeString()]);
        $this->assertDatabaseHas('catering_delivery_reviews', ['receipt_id' => $receipt->id, 'outcome' => 'follow_up', 'notes' => 'Periksa jumlah di pembungkusan.']);
        $this->assertDatabaseHas('catering_delivery_receipts', ['id' => $receipt->id, 'received_portions' => 9, 'discrepancy_note' => 'Jumlah sampai dihitung di tujuan.']);
        $this->get($path)->assertOk()->assertSeeText($note)->assertSeeText('Selesai · perlu tindak lanjut')->assertDontSeeText('Simpan hasil klarifikasi');
        $this->get('/panel/pengantaran/pemeriksaan?status=follow_up')->assertOk()->assertSeeText('Klarifikasi tercatat');
        $this->actingAs($order->mandor)->get($path)->assertOk()->assertDontSeeText($note);
    }

    public function test_courier_completes_one_separate_supplement_for_a_clarified_shortage(): void
    {
        [$admin, $courier, $order] = $this->delivery(9, 9);
        $otherCourier = User::factory()->create(['catering_role' => 'pengantar']);
        $path = '/panel/pesanan/'.$order->id;
        $schedule = "$path/susulan";
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();

        $this->actingAs($courier)->post($schedule, ['courier_id' => $courier->id])->assertForbidden();
        $this->actingAs($admin)->post($schedule, ['courier_id' => $courier->id])->assertRedirect($path)->assertSessionHasErrors('supplement');
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Periksa pembungkusan.'])->assertSessionHas('delivery_notice');
        $this->post("$path/klarifikasi", ['clarification_note' => 'Petugas kemas menghitung 9 porsi.'])->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSeeText('Tugaskan susulan 1 porsi');
        $this->from($path)->post($schedule, ['courier_id' => $admin->id])->assertRedirect($path)->assertSessionHasErrors('courier_id');
        $this->post($schedule, ['courier_id' => $courier->id, 'portions' => 10])->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->post($schedule, ['courier_id' => $otherCourier->id])->assertRedirect($path)->assertSessionHasErrors('supplement');
        $this->post("$path/tutup-sisa", ['closure_reason' => 'Tidak dapat mengirim.'])->assertRedirect($path)->assertSessionHasErrors('shortfall');
        $this->get("$path/pratinjau-tagihan")->assertOk()->assertSeeText('Susulan belum tercatat sampai.')->assertDontSeeText('Hitung pratinjau');
        $this->from($path)->post("$path/pratinjau-tagihan", ['unit_price' => 10_000])->assertRedirect("$path/pratinjau-tagihan")->assertSessionHasErrors('billing_preview');
        $supplement = $receipt->supplement()->sole();
        $this->assertDatabaseHas('catering_delivery_supplements', ['receipt_id' => $receipt->id, 'portions' => 1, 'courier_id' => $courier->id, 'assigned_by' => $admin->id, 'received_at' => null]);
        $complete = "/panel/pengantaran/susulan/{$supplement->id}/selesai";

        $this->actingAs($otherCourier)->get('/panel')->assertOk()->assertDontSee($complete);
        $this->post($complete, ['received_portions' => 1])->assertNotFound();
        $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Susulan 1 porsi')->assertSee($complete);
        $this->from('/panel')->post($complete, ['received_portions' => 2])->assertRedirect('/panel')->assertSessionHasErrors('received_portions');
        $this->assertNull($supplement->fresh()->received_at);
        $this->post($complete, ['received_portions' => 1])->assertRedirect('/panel')->assertSessionHas('delivery_notice');
        $this->post($complete, ['received_portions' => 1])->assertRedirect('/panel')->assertSessionHasErrors('supplement');
        $this->assertNotNull($supplement->fresh()->received_at);
        $this->assertSame(9, $receipt->fresh()->received_portions);
        $this->assertSame(10, $order->fresh()->portions);
        $this->actingAs($admin)->get($path)->assertOk()->assertSeeText('Total tercatat sampai: 10 dari 10 porsi')->assertSeeText('Selesai · perlu tindak lanjut');
        $this->post("$path/pratinjau-tagihan", ['unit_price' => 10_000, 'portions' => 1])->assertOk()->assertSeeText('Kedua pengantaran tercatat sampai.')->assertSeeText('Rp100.000');
    }

    public function test_admin_closes_clarified_shortfall_without_changing_original_quantities_or_assigning_supplement(): void
    {
        [$admin, $courier, $order] = $this->delivery(9, 9);
        $path = '/panel/pesanan/'.$order->id;
        $close = "$path/tutup-sisa";
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();
        $reason = 'Satu porsi tidak bisa disusulkan.';

        $this->actingAs($courier)->post($close, ['closure_reason' => $reason])->assertForbidden();
        $this->actingAs($admin)->post($close, ['closure_reason' => $reason])->assertRedirect($path)->assertSessionHasErrors('shortfall');
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Periksa pembungkusan.'])->assertSessionHas('delivery_notice');
        $this->post("$path/klarifikasi", ['clarification_note' => 'Petugas kemas mencatat 9 porsi.'])->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSeeText('Tutup sisa 1 porsi');
        $this->from($path)->post($close, ['closure_reason' => ' '])->assertRedirect($path)->assertSessionHasErrors('closure_reason');
        $this->freezeSecond();
        $this->post($close, ['closure_reason' => $reason, 'portions' => 10, 'closed_by' => $courier->id])->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->post($close, ['closure_reason' => 'Timpa catatan lama.'])->assertRedirect($path)->assertSessionHasErrors('shortfall');
        $this->post("$path/susulan", ['courier_id' => $courier->id])->assertRedirect($path)->assertSessionHasErrors('supplement');
        $this->assertDatabaseHas('catering_delivery_shortfall_closures', ['receipt_id' => $receipt->id, 'portions' => 1, 'closed_by' => $admin->id, 'reason' => $reason, 'closed_at' => now()->toDateTimeString()]);
        $this->assertDatabaseCount('catering_delivery_shortfall_closures', 1);
        $this->assertSame(10, $order->fresh()->portions);
        $this->assertSame(9, $receipt->fresh()->received_portions);
        $this->assertSame('follow_up', $receipt->review()->sole()->outcome);
        $this->get($path)->assertOk()->assertSeeText($reason)->assertSeeText('Selesai · sisa ditutup')->assertDontSeeText('Tugaskan susulan');
        $queue = '/panel/pengantaran/pemeriksaan';
        $name = $order->mandor->name;
        $this->get($queue.'?status=follow_up')->assertOk()->assertDontSeeText($name);
        $this->get($queue.'?status=shortfall_closed')->assertOk()->assertSeeText($name);
        $this->post("$path/pratinjau-tagihan", ['unit_price' => 10_000, 'portions' => 10])->assertOk()->assertSeeText('Sisa ditutup tanpa susulan.')->assertSeeText('Rp90.000');

        $this->post("$path/konfirmasi-penerima", ['recipient_label' => 'Penerima Sintetis', 'confirmed_portions' => 8, 'source_note' => 'Konfirmasi belakangan.'])->assertSessionHas('delivery_notice');
        $this->get($queue.'?status=follow_up')->assertOk()->assertSeeText($name)->assertSeeText('Konfirmasi berbeda dari catatan Pengantar');
        $this->get($queue.'?status=shortfall_closed')->assertOk()->assertDontSeeText($name);
        $this->get("$path/pratinjau-tagihan")->assertOk()->assertSeeText('Konfirmasi penerima berbeda dari catatan Pengantar.')->assertDontSeeText('Hitung pratinjau');
        $this->from($path)->post("$path/pratinjau-tagihan", ['unit_price' => 10_000])->assertRedirect("$path/pratinjau-tagihan")->assertSessionHasErrors('billing_preview');
        $this->get($path)->assertOk()->assertSeeText($reason)->assertSeeText('Selesai · perlu tindak lanjut');
        $this->assertDatabaseCount('catering_delivery_shortfall_closures', 1);
    }

    public function test_admin_calculates_reviewed_matching_delivery_without_persisting_a_price_or_billing_record(): void
    {
        [$admin, $courier, $order] = $this->delivery(10, 10);
        $path = '/panel/pesanan/'.$order->id;
        $preview = "$path/pratinjau-tagihan";
        $this->get($preview)->assertRedirect('/masuk');
        $this->actingAs($order->mandor)->get($preview)->assertForbidden();
        $this->actingAs($courier)->post($preview, ['unit_price' => 10_000])->assertForbidden();
        $this->actingAs($admin)->get($preview)->assertOk()->assertSeeText('Pemeriksaan awal belum dicatat.')->assertDontSeeText('Hitung pratinjau');
        $this->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => 'Jumlah cocok.'])->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSee($preview);
        $this->from($preview)->post($preview, ['unit_price' => '10000.50'])->assertRedirect($preview)->assertSessionHasErrors('unit_price');
        $this->post($preview, ['unit_price' => 10_000])->assertOk()->assertSeeText('Rp100.000')->assertSeeText('Tidak menerbitkan tagihan');
        $this->get($preview)->assertOk()->assertDontSeeText('Rp100.000');
        $this->assertSame(10, $order->fresh()->portions);
    }

    /** @return array{User, User, CateringOrder} */
    private function delivery(int $carried, ?int $received): array
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $date = '2030-05-21';
        $session = 'siang';
        $order = app(CateringOrderSubmissions::class)->submit($mandor, $date, $session, 10, self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, $date, $session, app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, $date, $session);
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, $carried, 1);
        $deliveries = app(CateringDeliveries::class);
        $deliveries->assign($admin, $order->id, $courier->id);
        if ($received !== null) {
            $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, $received, 'Jumlah sampai dihitung di tujuan.');
        }

        return [$admin, $courier, $order];
    }
}
