<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_finalization_is_explicit_and_initializes_the_first_version(): void
    {
        [, , $order] = $this->sampleOrder();
        $this->assertSame('submitted', $order->status);
        $this->assertNull($order->final_version);

        $final = app(CateringOrderWorkflow::class)->finalize($order->id);

        $this->assertSame('final', $final->status);
        $this->assertSame(1, $final->final_version);
        $this->assertNotNull($final->finalized_at);
        $this->assertSame(10, $final->portions);
    }

    public function test_approval_updates_the_final_amount_and_saves_the_decision_history(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Ada dua pekerja tambahan.');
        $this->assertSame(10, $order->fresh()->portions);
        $this->assertSame(1, $order->fresh()->final_version);

        $decision = $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Dapur masih bisa menyiapkan.');
        $this->assertSame(12, $order->fresh()->portions);
        $this->assertSame(2, $order->fresh()->final_version);
        $this->assertNotNull($decision->decided_at);
        $this->assertDatabaseHas('catering_order_additions', [
            'id' => $addition->id,
            'status' => 'approved',
            'requested_by' => $mandor->id,
            'decided_by' => $admin->id,
            'base_portions' => 10,
            'base_version' => 1,
            'result_portions' => 12,
            'result_version' => 2,
            'request_reason' => 'Ada dua pekerja tambahan.',
            'decision_reason' => 'Dapur masih bisa menyiapkan.',
        ]);

        $this->expectException(DomainException::class);
        $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Percobaan keputusan ulang.');
    }

    public function test_rejection_closes_the_request_without_replacing_the_final_version(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan dua porsi.');

        $decision = $workflow->decideAddition($admin, $order->id, $addition->id, false, 'Dapur tidak sanggup.');

        $this->assertSame('rejected', $decision->status);
        $this->assertSame(10, $decision->result_portions);
        $this->assertSame(1, $decision->result_version);
        $this->assertSame(10, $order->fresh()->portions);
        $this->assertSame(1, $order->fresh()->final_version);
    }

    public function test_approval_after_departure_does_not_change_any_amount_or_decision(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan dua porsi.');
        // Simulasi penanda dari M-02; fitur pengantaran belum dibangun.
        $order->forceFill(['dispatched_at' => now()])->save();

        try {
            $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Coba terapkan setelah berangkat.');
            $this->fail('Tambahan tidak boleh diterapkan setelah berangkat.');
        } catch (DomainException) {
            $this->assertSame(10, $order->fresh()->portions);
            $this->assertSame(1, $order->fresh()->final_version);
            $this->assertSame('pending', $addition->fresh()->status);
        }
    }

    public function test_another_mandor_cannot_submit_an_addition_for_this_order(): void
    {
        [, , $order] = $this->sampleOrder();
        $other = User::factory()->create(['catering_role' => 'mandor']);
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);

        $this->expectException(AuthorizationException::class);
        $workflow->requestAddition($other, $order->id, 2, 'Tidak memiliki pesanan ini.');
    }

    public function test_mandor_cannot_approve_an_addition(): void
    {
        [$mandor, , $order] = $this->sampleOrder();
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan dua porsi.');

        $this->expectException(AuthorizationException::class);
        $workflow->decideAddition($mandor, $order->id, $addition->id, true, 'Coba menyetujui sendiri.');
    }

    public function test_open_addition_cannot_be_overwritten_by_a_second_request(): void
    {
        [$mandor, , $order] = $this->sampleOrder();
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($order->id);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan awal.');

        try {
            $workflow->requestAddition($mandor, $order->id, 4, 'Tambahan kedua.');
            $this->fail('Pengajuan aktif tidak boleh ditimpa.');
        } catch (DomainException) {
            $this->assertDatabaseCount('catering_order_additions', 1);
            $this->assertSame(2, $addition->fresh()->additional_portions);
        }
    }

    /** @return array{User, User, CateringOrder} */
    private function sampleOrder(): array
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $order = CateringOrder::factory()->create(['mandor_id' => $mandor->id, 'portions' => 10]);

        return [$mandor, $admin, $order];
    }
}
