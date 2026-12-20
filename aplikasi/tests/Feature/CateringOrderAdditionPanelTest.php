<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderAdditionPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_mandor_requests_addition_and_admin_decides_from_the_detail_panel(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $path = '/panel/pesanan/'.$order->id;

        $this->actingAs($mandor)->get('/panel')->assertOk()->assertSee($path);
        $this->get($path)->assertOk()->assertSee('Ajukan tambahan')->assertDontSee('Setujui tambahan');
        $this->post("$path/tambahan", ['additional_portions' => 2, 'reason' => 'Dua pekerja tambahan.'])
            ->assertRedirect($path)->assertSessionHas('addition_notice');
        $addition = $order->additions()->sole();
        $this->get($path)->assertOk()->assertSee('Menunggu keputusan')->assertSee('10 porsi');
        $this->assertSame(10, $order->fresh()->portions);

        $this->actingAs($admin)->get($path)->assertOk()->assertSee('Setujui tambahan')->assertSee('Tolak tambahan');
        $this->patch("$path/tambahan/$addition->id/keputusan", ['decision' => 'approve', 'reason' => 'Dapur masih siap.'])
            ->assertRedirect($path)->assertSessionHas('addition_notice');
        $this->get($path)->assertOk()->assertSee('12 porsi')->assertSee('versi 2')->assertSee('Dapur masih siap.');
        $this->assertSame(12, $order->fresh()->portions);
    }

    public function test_detail_and_mutations_are_limited_to_the_right_role_and_order(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        [, , $other] = $this->sampleOrder();
        $path = '/panel/pesanan/'.$order->id;
        $addition = app(CateringOrderWorkflow::class)->requestAddition($mandor, $order->id, 2, 'Tambahan porsi.');

        $this->actingAs($mandor)->get('/panel/pesanan/'.$other->id)->assertForbidden();
        $this->patch("$path/tambahan/$addition->id/keputusan", ['decision' => 'approve', 'reason' => 'Coba setujui.'])->assertForbidden();
        $this->actingAs($admin)->post("$path/tambahan", ['additional_portions' => 2, 'reason' => 'Bukan miliknya.'])->assertForbidden();
        $this->patch('/panel/pesanan/'.$other->id."/tambahan/$addition->id/keputusan", [
            'decision' => 'approve', 'reason' => 'Pesanan berbeda.',
        ])->assertNotFound();
        $this->assertSame('pending', $addition->fresh()->status);
    }

    public function test_a_departed_order_cannot_approve_but_admin_can_reject_pending_addition(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $path = '/panel/pesanan/'.$order->id;
        $addition = app(CateringOrderWorkflow::class)->requestAddition($mandor, $order->id, 2, 'Tambahan porsi.');
        $order->forceFill(['dispatched_at' => now()])->save();

        $this->actingAs($admin)->get($path)->assertOk()->assertDontSee('Setujui tambahan')->assertSee('Tolak tambahan');
        $this->patch("$path/tambahan/$addition->id/keputusan", ['decision' => 'approve', 'reason' => 'Tampilan lama.'])
            ->assertRedirect($path)->assertSessionHasErrors('addition');
        $this->patch("$path/tambahan/$addition->id/keputusan", ['decision' => 'reject', 'reason' => 'Sudah berangkat.'])
            ->assertRedirect($path)->assertSessionHas('addition_notice');
        $this->assertSame('rejected', $addition->fresh()->status);
        $this->assertSame(10, $order->fresh()->portions);
    }

    public function test_unfinalized_order_does_not_offer_an_addition_and_invalid_input_stays_on_detail(): void
    {
        [$mandor, , $final] = $this->sampleOrder();
        $submitted = CateringOrder::factory()->create(['mandor_id' => $mandor->id, 'service_date' => '2030-06-01']);
        $this->actingAs($mandor)->get('/panel/pesanan/'.$submitted->id)->assertOk()->assertDontSee('Ajukan tambahan');

        $path = '/panel/pesanan/'.$final->id;
        $this->from($path)->post("$path/tambahan", ['additional_portions' => 0, 'reason' => ' '])
            ->assertRedirect($path)->assertSessionHasErrors(['additional_portions', 'reason']);
        $this->assertDatabaseCount('catering_order_additions', 0);
    }

    /** @return array{User, User, CateringOrder} */
    private function sampleOrder(): array
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $order = CateringOrder::factory()->create(['mandor_id' => $mandor->id, 'portions' => 10]);

        return [$mandor, $admin, app(CateringOrderWorkflow::class)->finalize($order->id)];
    }
}
