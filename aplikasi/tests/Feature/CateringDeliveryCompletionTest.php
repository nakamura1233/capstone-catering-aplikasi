<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringDeliveryCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_courier_records_one_destination_and_admin_sees_pending_review(): void
    {
        [$admin, $courier, $otherCourier, $first, $second] = $this->deliveries();
        $firstPath = '/panel/pesanan/'.$first->catering_order_id;
        $secondPath = '/panel/pesanan/'.$second->catering_order_id;
        $this->actingAs($admin)->get($firstPath)->assertOk()->assertSeeText('Tugaskan Pengantar');
        $this->post("$firstPath/pengantar", ['courier_id' => $courier->id])->assertRedirect($firstPath)->assertSessionHas('delivery_notice');
        $this->post("$secondPath/pengantar", ['courier_id' => $otherCourier->id])->assertRedirect($secondPath)->assertSessionHas('delivery_notice');

        $receive = "/panel/pengantaran/{$first->id}/selesai";
        $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Mandor Tujuan A')->assertDontSeeText('Mandor Tujuan B')->assertSee($receive);
        $this->post($receive, ['received_portions' => 8, 'discrepancy_note' => 'Dua porsi tidak sampai di tujuan.', 'recorded_by' => $admin->id])->assertRedirect('/panel')->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_delivery_receipts', ['dispatch_id' => $first->id, 'recorded_by' => $courier->id, 'received_portions' => 8]);
        $this->assertDatabaseMissing('catering_delivery_receipts', ['dispatch_id' => $second->id]);
        $this->get('/panel')->assertOk()->assertSeeText('Selesai · menunggu pemeriksaan Admin')->assertDontSeeText('Mandor Tujuan B');
        $this->post($receive, ['received_portions' => 9])->assertRedirect('/panel')->assertSessionHasErrors('delivery');
        $this->assertDatabaseCount('catering_delivery_receipts', 1);
        $this->actingAs($admin)->get($firstPath)->assertOk()->assertSeeText('Sampai: 8 porsi')->assertSeeText('Selesai · menunggu pemeriksaan Admin');
        $this->get($secondPath)->assertOk()->assertSeeText('Sedang diantar')->assertDontSeeText('Sampai:');
    }

    public function test_unassigned_and_wrong_roles_cannot_record_and_invalid_quantities_do_not_close_a_destination(): void
    {
        [$admin, $courier, $otherCourier, $first] = $this->deliveries();
        $firstPath = '/panel/pesanan/'.$first->catering_order_id;
        $receive = "/panel/pengantaran/{$first->id}/selesai";
        $this->actingAs($courier)->post($receive, ['received_portions' => 10])->assertNotFound();
        $this->post("$firstPath/pengantar", ['courier_id' => $courier->id])->assertForbidden();
        $this->actingAs($admin)->post($receive, ['received_portions' => 10])->assertForbidden();
        $this->from($firstPath)->post("$firstPath/pengantar", ['courier_id' => $admin->id])->assertRedirect($firstPath)->assertSessionHasErrors('courier_id');
        $this->post("$firstPath/pengantar", ['courier_id' => $courier->id])->assertSessionHas('delivery_notice');
        $this->post("$firstPath/pengantar", ['courier_id' => $otherCourier->id])->assertSessionHasErrors('delivery');
        $this->assertDatabaseHas('catering_order_dispatches', ['id' => $first->id, 'courier_id' => $courier->id, 'assigned_by' => $admin->id]);
        $this->actingAs($otherCourier)->post($receive, ['received_portions' => 8])->assertNotFound();
        $this->actingAs($courier)->from('/panel')->post($receive, ['received_portions' => 0])->assertRedirect('/panel')->assertSessionHasErrors('received_portions');
        $this->post($receive, ['received_portions' => 11])->assertRedirect('/panel')->assertSessionHasErrors('received_portions');
        $this->assertDatabaseCount('catering_delivery_receipts', 0);
    }

    public function test_courier_checks_prefilled_carried_quantity_and_invalid_old_input_stays_on_its_own_form(): void
    {
        [$admin, $courier, , $first, $second] = $this->deliveries(firstCarried: 9);
        foreach ([$first, $second] as $delivery) {
            $this->actingAs($admin)->post("/panel/pesanan/{$delivery->catering_order_id}/pengantar", ['courier_id' => $courier->id])->assertSessionHas('delivery_notice');
        }

        $assertQuantity = static function ($page, CateringOrderDispatch $delivery, string $expected): void {
            $page->assertSee('id="received-portions-'.$delivery->id.'" name="received_portions" value="'.$expected.'"', false);
        };
        $page = $this->actingAs($courier)->get('/panel')->assertOk()->assertSeeText('Periksa jumlah yang benar-benar sampai.');
        $assertQuantity($page, $first, '9');
        $assertQuantity($page, $second, '10');
        $this->assertDatabaseCount('catering_delivery_receipts', 0);

        $receive = "/panel/pengantaran/{$first->id}/selesai";
        $this->from('/panel')->post($receive, ['receipt_form' => (string) $first->id, 'received_portions' => '11'])
            ->assertRedirect('/panel')->assertSessionHasErrors('received_portions');
        $page = $this->get('/panel')->assertOk();
        $assertQuantity($page, $first, '11');
        $assertQuantity($page, $second, '10');
        $this->assertDatabaseCount('catering_delivery_receipts', 0);

        $this->post($receive, ['receipt_form' => (string) $first->id, 'received_portions' => ['8']])
            ->assertRedirect('/panel')->assertSessionHasErrors('received_portions');
        $page = $this->get('/panel')->assertOk();
        $assertQuantity($page, $first, '');
        $assertQuantity($page, $second, '10');

        $this->post($receive, ['receipt_form' => (string) $first->id, 'received_portions' => '8', 'discrepancy_note' => 'Delapan porsi diserahkan.'])->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_delivery_receipts', ['dispatch_id' => $first->id, 'received_portions' => 8]);
        $this->assertDatabaseMissing('catering_delivery_receipts', ['dispatch_id' => $second->id]);
    }

    public function test_courier_note_is_required_only_when_quantities_differ_and_is_visible_to_admin(): void
    {
        [$admin, $courier, , $first, $second] = $this->deliveries(firstCarried: 9);
        foreach ([$first, $second] as $delivery) {
            $this->actingAs($admin)->post("/panel/pesanan/{$delivery->catering_order_id}/pengantar", ['courier_id' => $courier->id])->assertSessionHas('delivery_notice');
        }

        $this->actingAs($courier);
        $receive = "/panel/pengantaran/{$first->id}/selesai";
        $this->from('/panel')->post($receive, ['received_portions' => 9, 'discrepancy_note' => '   '])
            ->assertRedirect('/panel')->assertSessionHasErrors('discrepancy_note');
        $this->post($receive, ['received_portions' => 9, 'discrepancy_note' => str_repeat('a', 301)])->assertSessionHasErrors('discrepancy_note');
        $this->assertDatabaseCount('catering_delivery_receipts', 0);

        $note = 'Sembilan porsi diserahkan di tujuan.';
        $this->post($receive, ['received_portions' => 9, 'discrepancy_note' => "  $note  "])->assertSessionHas('delivery_notice');
        $this->post("/panel/pengantaran/{$second->id}/selesai", ['received_portions' => 10])->assertSessionHas('delivery_notice');
        $this->assertDatabaseHas('catering_delivery_receipts', ['dispatch_id' => $first->id, 'received_portions' => 9, 'discrepancy_note' => $note]);
        $this->assertDatabaseHas('catering_delivery_receipts', ['dispatch_id' => $second->id, 'received_portions' => 10, 'discrepancy_note' => null]);
        $this->actingAs($admin)->get("/panel/pesanan/{$first->catering_order_id}")->assertOk()
            ->assertSeeText('Catatan Pengantar: '.$note)
            ->assertSeeText('Kurang 1 porsi dari acuan')
            ->assertSeeText('Jumlah sampai sama dengan jumlah dibawa');
    }

    public function test_courier_panel_shows_clear_empty_guidance_and_accurate_summary_counts(): void
    {
        [$admin, $courier, $otherCourier, $first] = $this->deliveries();
        $this->actingAs($courier)->get('/panel')->assertOk()
            ->assertSeeText('Panel Pengantar')
            ->assertSeeText('Perlu diantar')
            ->assertSeeText('Tidak ada kiriman yang ditugaskan pada halaman ini.')
            ->assertSeeText('Alur kerja Pengantar di lapangan')
            ->assertDontSeeText('Mandor Tujuan A');

        $this->actingAs($admin)->post('/panel/pesanan/'.$first->catering_order_id.'/pengantar', ['courier_id' => $courier->id])
            ->assertSessionHas('delivery_notice');

        $this->actingAs($courier)->get('/panel')->assertOk()
            ->assertSeeText('Mandor Tujuan A')
            ->assertSeeText('Buka peta')
            ->assertSeeText('Selesai diantar');

        // Pengantar lain tetap tidak melihat tugas maupun detail milik Pengantar pertama.
        $this->actingAs($otherCourier)->get('/panel')->assertOk()
            ->assertSeeText('Tidak ada kiriman yang ditugaskan pada halaman ini.')
            ->assertDontSeeText('Mandor Tujuan A');
    }

    /** @return array{User, User, User, CateringOrderDispatch, CateringOrderDispatch} */
    private function deliveries(int $firstCarried = 10): array
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $otherCourier = User::factory()->create(['catering_role' => 'pengantar']);
        $date = '2030-05-21';
        $session = 'siang';
        $orders = [];
        foreach (['A', 'B'] as $name) {
            $mandor = User::factory()->create(['name' => 'Mandor Tujuan '.$name, 'catering_role' => 'mandor']);
            $orders[] = app(CateringOrderSubmissions::class)->submit($mandor, $date, $session, 10, self::DELIVERY_FIXTURE);
        }
        app(CateringMealSessions::class)->finalize($admin, $date, $session, app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, $date, $session);
        foreach ($orders as $index => $order) {
            app(CateringOrderDispatches::class)->dispatch($admin, $order->id, $index === 0 ? $firstCarried : 10, 1);
        }

        return [$admin, $courier, $otherCourier, $orders[0]->dispatchRecord()->sole(), $orders[1]->dispatchRecord()->sole()];
    }
}
