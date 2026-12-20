<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderAdditionApiTest extends TestCase
{
    use RefreshDatabase;

    private const REQUEST = ['additional_portions' => 2, 'reason' => 'Dua pekerja tambahan.'];

    private const APPROVE = ['decision' => 'approve', 'reason' => 'Dapur masih bisa menambah.'];

    public function test_owner_requests_an_addition_and_admin_approval_updates_the_order_and_history(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $path = $this->additionsPath($order);
        $id = $this->actingAs($mandor)->postJson($path, self::REQUEST + ['requested_by' => $admin->id])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.requested_by', $mandor->id)
            ->json('data.id');
        $this->assertSame(10, $order->fresh()->portions);

        $this->actingAs($admin)->getJson($path)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson("$path/$id/keputusan", self::APPROVE)->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.result_portions', 12)
            ->assertJsonPath('data.result_version', 2);
        $this->assertSame(12, $order->fresh()->portions);
        $this->patchJson("$path/$id/keputusan", self::APPROVE)->assertConflict();
        $this->assertSame(12, $order->fresh()->portions);

        $this->actingAs($mandor)->getJson($path)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/pesanan')->assertOk()->assertJsonPath('data.0.final_version', 2);
    }

    public function test_admin_can_reject_without_replacing_the_final_version(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $path = $this->additionsPath($order);
        $id = $this->actingAs($mandor)->postJson($path, self::REQUEST)->assertCreated()->json('data.id');

        $this->actingAs($admin)->patchJson("$path/$id/keputusan", [
            'decision' => 'reject', 'reason' => 'Dapur tidak sanggup menambah.',
        ])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.result_version', 1);
        $this->assertSame(10, $order->fresh()->portions);
    }

    public function test_other_mandor_cannot_read_or_create_additions_and_mandor_cannot_decide(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $other = User::factory()->create(['catering_role' => 'mandor']);
        $path = $this->additionsPath($order);
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($other)->getJson($path)->assertForbidden();
        $this->postJson($path, self::REQUEST)->assertForbidden();
        $this->actingAs($admin)->postJson($path, self::REQUEST)->assertForbidden();

        $id = $this->actingAs($mandor)->postJson($path, self::REQUEST)->assertCreated()->json('data.id');
        $this->patchJson("$path/$id/keputusan", self::APPROVE)->assertForbidden();
        $this->assertDatabaseHas('catering_order_additions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_decision_must_reference_an_addition_under_the_same_order(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        [, , $otherOrder] = $this->sampleOrder();
        $id = $this->actingAs($mandor)->postJson($this->additionsPath($order), self::REQUEST)->assertCreated()->json('data.id');

        $this->actingAs($admin)->patchJson($this->additionsPath($otherOrder)."/$id/keputusan", self::APPROVE)->assertNotFound();
        $this->assertDatabaseHas('catering_order_additions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_unfinalized_and_dispatched_orders_reject_changes_without_mutating_the_order(): void
    {
        [$mandor, $admin, $order] = $this->sampleOrder();
        $unfinalized = CateringOrder::factory()->create(['mandor_id' => $mandor->id, 'service_date' => '2030-05-01']);
        $this->actingAs($mandor)->postJson($this->additionsPath($unfinalized), self::REQUEST)->assertConflict();

        $path = $this->additionsPath($order);
        $id = $this->postJson($path, self::REQUEST)->assertCreated()->json('data.id');
        $order->forceFill(['dispatched_at' => now()])->save();
        $this->actingAs($admin)->patchJson("$path/$id/keputusan", self::APPROVE)->assertConflict();
        $this->assertSame(10, $order->fresh()->portions);
        $this->assertDatabaseHas('catering_order_additions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_invalid_input_and_totals_that_cannot_be_stored_are_rejected(): void
    {
        [$mandor, , $order] = $this->sampleOrder();
        $path = $this->additionsPath($order);

        $this->actingAs($mandor)->postJson($path, ['additional_portions' => 0, 'reason' => ' '])
            ->assertUnprocessable()->assertJsonValidationErrors(['additional_portions', 'reason']);
        $this->postJson($path, array_replace(self::REQUEST, ['additional_portions' => CateringOrder::MAX_PORTIONS]))
            ->assertUnprocessable()->assertJsonValidationErrors(['additional_portions']);
        $this->assertDatabaseCount('catering_order_additions', 0);
    }

    private function additionsPath(CateringOrder $order): string
    {
        return '/api/v1/pesanan/'.$order->id.'/tambahan';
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
