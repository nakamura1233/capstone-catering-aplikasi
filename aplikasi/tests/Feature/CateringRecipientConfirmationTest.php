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

class CateringRecipientConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIRMATION = ['recipient_label' => 'Penerima Sintetis', 'confirmed_portions' => 8, 'source_note' => 'Simulasi konfirmasi melalui telepon.'];

    public function test_admin_records_a_recipient_statement_separately_without_overwriting_review_or_courier_record(): void
    {
        [$admin, $courier, $order] = $this->delivery();
        $path = '/panel/pesanan/'.$order->id;
        $receipt = $order->dispatchRecord()->sole()->receipt()->sole();
        $this->actingAs($admin)->get($path)->assertOk()->assertSeeText('Konfirmasi penerima belum dicatat');
        $this->get('/panel/pengantaran/pemeriksaan?status=checked')->assertOk()->assertSeeText($order->mandor->name);
        $this->post("$path/klarifikasi", ['clarification_note' => 'Belum ada selisih.'])->assertRedirect($path)->assertSessionHasErrors('clarification');
        $this->post("$path/konfirmasi-penerima", self::CONFIRMATION + ['recorded_by' => $courier->id])
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_recipient_confirmations', ['receipt_id' => $receipt->id, 'recorded_by' => $admin->id] + self::CONFIRMATION);
        $this->assertSame(10, $receipt->fresh()->received_portions);
        $this->assertSame('checked', $receipt->review()->sole()->outcome);
        $this->get($path)->assertOk()->assertSeeText('Menurut penerima: 8 porsi')->assertSeeText('Berbeda dari catatan Pengantar')->assertSeeText('Penerima Sintetis');
        $this->get('/panel/pengantaran/pemeriksaan?status=follow_up')->assertOk()
            ->assertSeeText($order->mandor->name)->assertSeeText('Konfirmasi berbeda dari catatan Pengantar');
        foreach (['pending', 'checked'] as $status) {
            $this->get('/panel/pengantaran/pemeriksaan?status='.$status)->assertOk()->assertDontSeeText($order->mandor->name);
        }
        $this->get('/panel')->assertOk()->assertSeeText('Selesai · perlu tindak lanjut');
        $this->get($path)->assertOk()->assertSeeText('Selesai · perlu tindak lanjut')->assertSeeText('Catatan awal Pengantar cocok.');
        $this->post("$path/klarifikasi", ['clarification_note' => 'Penerima menegaskan kembali catatan 8 porsi.'])->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->assertSame('checked', $receipt->review()->sole()->outcome);
        $this->post("$path/konfirmasi-penerima", array_replace(self::CONFIRMATION, ['confirmed_portions' => 10]))
            ->assertRedirect($path)->assertSessionHasErrors('recipient_confirmation');
        $this->assertDatabaseCount('catering_recipient_confirmations', 1);
        $this->assertDatabaseMissing('catering_recipient_confirmations', ['confirmed_portions' => 10]);
        $this->actingAs($courier)->post("$path/konfirmasi-penerima", self::CONFIRMATION)->assertForbidden();
        $this->actingAs($order->mandor)->get($path)->assertOk()->assertDontSeeText('Penerima Sintetis')->assertDontSeeText('Simulasi konfirmasi melalui telepon.');
    }

    public function test_confirmation_requires_an_existing_delivery_receipt_and_valid_input(): void
    {
        [$admin, , $order] = $this->delivery(false);
        $path = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->get($path)->assertOk()->assertDontSeeText('Catat konfirmasi penerima');
        $this->from($path)->post("$path/konfirmasi-penerima", ['recipient_label' => ' ', 'confirmed_portions' => -1, 'source_note' => ' '])
            ->assertRedirect($path)->assertSessionHasErrors(['recipient_label', 'confirmed_portions', 'source_note']);
        $this->post("$path/konfirmasi-penerima", self::CONFIRMATION)->assertRedirect($path)->assertSessionHasErrors('recipient_confirmation');
        $this->assertDatabaseCount('catering_recipient_confirmations', 0);
    }

    public function test_conflicting_confirmation_prevents_marking_an_unreviewed_delivery_as_matching(): void
    {
        [$admin, , $order] = $this->delivery(withReview: false);
        $path = '/panel/pesanan/'.$order->id;
        $this->actingAs($admin)->post("$path/konfirmasi-penerima", array_replace(self::CONFIRMATION, ['confirmed_portions' => 0]))
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
        $this->get($path)->assertOk()->assertSeeText('Menurut penerima: 0 porsi')->assertDontSeeText('Jumlah cocok, sudah diperiksa');
        $this->post("$path/pemeriksaan", ['outcome' => 'checked', 'notes' => 'Abaikan konfirmasi.'])->assertRedirect($path)->assertSessionHasErrors('review');
        $this->assertDatabaseCount('catering_delivery_reviews', 0);
        $this->post("$path/pemeriksaan", ['outcome' => 'follow_up', 'notes' => 'Perlu klarifikasi dengan penerima.'])
            ->assertRedirect($path)->assertSessionHas('delivery_notice');
    }

    /** @return array{User, User, CateringOrder} */
    private function delivery(bool $withReceipt = true, bool $withReview = true): array
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $date = '2030-05-21';
        $session = 'siang';
        $order = app(CateringOrderSubmissions::class)->submit($mandor, $date, $session, 10, self::DELIVERY_FIXTURE);
        app(CateringMealSessions::class)->finalize($admin, $date, $session, app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, $date, $session);
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, 10, 1);
        $deliveries = app(CateringDeliveries::class);
        $deliveries->assign($admin, $order->id, $courier->id);
        if ($withReceipt) {
            $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, 10);
            if ($withReview) {
                $deliveries->review($admin, $order->id, 'checked', 'Catatan awal Pengantar cocok.');
            }
        }

        return [$admin, $courier, $order];
    }
}
