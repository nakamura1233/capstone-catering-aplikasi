<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderDispatchTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    public function test_admin_dispatches_one_order_and_freezes_current_issued_reference_separately_from_carried_quantity(): void
    {
        [$admin, $mandor, $order, $other] = $this->orders();
        $path = '/panel/pesanan/'.$order->id;
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertSessionHas('recap_notice');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');
        $publication = CateringRecapPublication::query()->sole();
        $addition = app(CateringOrderWorkflow::class)->requestAddition($mandor, $order->id, 2, 'Tambahan belum diputuskan.');

        $this->get($path)->assertOk()->assertSeeText('Tandai sedang diantar');
        $this->post("$path/keberangkatan", ['carried_portions' => 8, 'reference_version' => 1, 'dispatched_by' => $mandor->id, 'reference_portions' => 999])
            ->assertRedirect($path)->assertSessionHas('dispatch_notice');
        $this->assertDatabaseHas('catering_order_dispatches', [
            'catering_order_id' => $order->id, 'publication_id' => $publication->id, 'dispatched_by' => $admin->id,
            'reference_portions' => 10, 'reference_version' => 1, 'carried_portions' => 8,
        ]);
        $this->assertNotNull($order->fresh()->dispatched_at);
        $this->assertNull($other->fresh()->dispatched_at);
        $this->get($path)->assertOk()->assertSeeText('Sedang diantar')->assertSeeText('Dibawa: 8 porsi')->assertDontSeeText('Tandai sedang diantar');
        $this->post("$path/keberangkatan", ['carried_portions' => 12, 'reference_version' => 1])->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->assertDatabaseCount('catering_order_dispatches', 1);
        $this->patchJson("/api/v1/pesanan/{$order->id}/tambahan/{$addition->id}/keputusan", ['decision' => 'approve', 'reason' => 'Keputusan dari halaman lama.'])->assertConflict();
        $this->assertSame('pending', $addition->fresh()->status);
        $this->assertSame(10, $order->fresh()->portions);
    }

    public function test_dispatch_requires_admin_final_order_and_a_current_published_reference(): void
    {
        [$admin, $mandor, $order] = $this->orders();
        $path = '/panel/pesanan/'.$order->id;
        $endpoint = "$path/keberangkatan";
        $payload = ['carried_portions' => 10, 'reference_version' => 1];
        $this->actingAs($mandor)->post($endpoint, $payload)->assertForbidden();
        $this->actingAs($admin)->post($endpoint, $payload)->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertSessionHas('recap_notice');
        $this->post($endpoint, $payload)->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');
        $workflow = app(CateringOrderWorkflow::class);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan porsi.');
        $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Dapur siap.');
        $this->post($endpoint, ['carried_portions' => 12, 'reference_version' => 2])->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');
        $this->post($endpoint, $payload)->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->from($path)->post($endpoint, ['carried_portions' => 0, 'reference_version' => 2])->assertRedirect($path)
            ->assertSessionHasErrors('carried_portions');
        $this->assertDatabaseCount('catering_order_dispatches', 0);
        $this->assertNull($order->fresh()->dispatched_at);
        $this->post($endpoint, ['carried_portions' => 12, 'reference_version' => 2])->assertRedirect($path)->assertSessionHas('dispatch_notice');
        $this->assertDatabaseHas('catering_order_dispatches', ['reference_portions' => 12, 'reference_version' => 2, 'carried_portions' => 12]);
    }

    public function test_legacy_order_cannot_depart_until_the_mandor_completes_its_destination(): void
    {
        [$admin, $mandor, $order] = $this->orders(withDestination: false);
        $path = '/panel/pesanan/'.$order->id;
        $payload = ['carried_portions' => 10, 'reference_version' => 1];
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertSessionHas('recap_notice');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');

        $this->post("$path/keberangkatan", $payload)->assertRedirect($path)->assertSessionHasErrors('dispatch');
        $this->get($path)->assertOk()->assertSeeText('Minta Mandor melengkapi tujuan pengantaran')->assertDontSeeText('Tandai sedang diantar');
        $this->assertDatabaseCount('catering_order_dispatches', 0);
        $this->assertNull($order->fresh()->dispatched_at);

        $this->actingAs($mandor)->patch("$path/tujuan", [
            'delivery_address' => 'Pos uji', 'delivery_map_url' => 'https://maps.app.goo.gl/PinUji', 'delivery_phone' => '081234567890',
        ])->assertSessionHas('destination_notice');
        $this->actingAs($admin)->post("$path/keberangkatan", $payload)->assertRedirect($path)->assertSessionHas('dispatch_notice');
        $this->assertNotNull($order->fresh()->dispatched_at);
    }

    /** @return array{User, User, CateringOrder, CateringOrder} */
    private function orders(bool $withDestination = true): array
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $other = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 10] + ($withDestination ? self::DELIVERY_FIXTURE : []))->assertCreated();
        $this->actingAs($other)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 7])->assertCreated();
        $this->actingAs($admin);

        return [$admin, $mandor, CateringOrder::query()->where('mandor_id', $mandor->id)->sole(), CateringOrder::query()->where('mandor_id', $other->id)->sole()];
    }
}
