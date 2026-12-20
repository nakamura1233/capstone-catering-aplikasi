<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/pesanan';

    private const ORDER = ['service_date' => '2030-05-20', 'meal_session' => 'siang', 'portions' => 10];

    public function test_mandor_submits_an_order_under_own_account_without_finalizing_it(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $other = User::factory()->create(['catering_role' => 'mandor']);

        $this->actingAs($mandor)->postJson(self::ENDPOINT, self::ORDER + [
            'mandor_id' => $other->id,
            'status' => 'final',
        ])->assertCreated()->assertJsonPath('data.status', 'submitted');

        $this->assertDatabaseHas('catering_orders', self::ORDER + [
            'mandor_id' => $mandor->id,
            'status' => 'submitted',
        ]);
    }

    public function test_a_second_submission_does_not_overwrite_the_same_mandor_date_and_session(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->postJson(self::ENDPOINT, self::ORDER)->assertCreated();
        $this->postJson(self::ENDPOINT, array_replace(self::ORDER, ['portions' => 12]))->assertConflict();

        $this->assertDatabaseCount('catering_orders', 1);
        $this->assertDatabaseHas('catering_orders', self::ORDER);
    }

    public function test_mandor_only_lists_own_orders_and_admin_can_monitor_both(): void
    {
        $first = User::factory()->create(['catering_role' => 'mandor']);
        $second = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $firstId = $this->actingAs($first)->postJson(self::ENDPOINT, self::ORDER)->assertCreated()->json('data.id');
        $this->actingAs($second)->postJson(self::ENDPOINT, self::ORDER)->assertCreated();

        $this->actingAs($first)->getJson(self::ENDPOINT)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $firstId);
        $this->actingAs($admin)->getJson(self::ENDPOINT)->assertOk()->assertJsonCount(2, 'data');
        $this->postJson(self::ENDPOINT, self::ORDER)->assertForbidden();
    }

    public function test_guest_and_account_without_a_catering_role_cannot_access_orders(): void
    {
        $this->get(self::ENDPOINT)->assertUnauthorized();
        $this->postJson(self::ENDPOINT, self::ORDER)->assertUnauthorized();

        $this->actingAs(User::factory()->create())->getJson(self::ENDPOINT)->assertForbidden();
        $this->postJson(self::ENDPOINT, self::ORDER)->assertForbidden();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->postJson(self::ENDPOINT, [
            'service_date' => '2030-02-31',
            'meal_session' => 'invalid',
            'portions' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['service_date', 'meal_session', 'portions']);

        $this->assertDatabaseCount('catering_orders', 0);
    }
}
