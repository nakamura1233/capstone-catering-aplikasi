<?php

namespace Tests\Feature;

use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderPanelTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = ['service_date' => '2030-05-21', 'meal_session' => 'siang', 'portions' => 10];

    public function test_mandor_can_submit_from_the_panel_and_see_that_the_order_is_not_final(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->get('/panel')->assertOk()->assertSee('Ajukan pesanan');

        $this->post('/panel/pesanan', self::ORDER + self::DELIVERY_FIXTURE)->assertRedirect('/panel')->assertSessionHas('order_notice');

        $this->assertDatabaseHas('catering_orders', self::ORDER + ['mandor_id' => $mandor->id, 'status' => 'submitted']);
        $this->get('/panel')->assertOk()->assertSee('21/05/2030')->assertSee('Diajukan — belum final');
    }

    public function test_panel_uses_the_same_validation_and_preserves_the_original_order_on_a_duplicate(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->from('/panel')->post('/panel/pesanan', array_replace(self::ORDER, ['portions' => 0]))
            ->assertRedirect('/panel')->assertSessionHasErrors('portions');
        $this->assertDatabaseCount('catering_orders', 0);

        $this->postJson('/api/v1/pesanan', self::ORDER)->assertCreated();
        $this->from('/panel')->post('/panel/pesanan', array_replace(self::ORDER, ['portions' => 12]) + self::DELIVERY_FIXTURE)
            ->assertRedirect('/panel')->assertSessionHasErrors('order');
        $this->assertDatabaseCount('catering_orders', 1);
        $this->assertDatabaseHas('catering_orders', self::ORDER + ['mandor_id' => $mandor->id]);
    }

    public function test_mandor_sees_only_own_orders_while_admin_can_monitor_without_a_submit_button(): void
    {
        $one = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Satu']);
        $two = User::factory()->create(['catering_role' => 'mandor', 'name' => 'Mandor Dua']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        CateringOrder::factory()->create(['mandor_id' => $one->id, 'service_date' => '2030-05-21']);
        CateringOrder::factory()->create(['mandor_id' => $two->id, 'service_date' => '2030-05-22']);

        $this->actingAs($one)->get('/panel')->assertOk()->assertSee('21/05/2030')->assertDontSee('22/05/2030');
        $this->actingAs($admin)->get('/panel')->assertOk()->assertSee('Mandor Satu')->assertSee('Mandor Dua')
            ->assertSee('22/05/2030')->assertDontSee('Ajukan pesanan');
        $this->post('/panel/pesanan', self::ORDER)->assertForbidden();
    }

    public function test_invalid_array_input_does_not_break_rendering_the_form(): void
    {
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->from('/panel')->post('/panel/pesanan', [
            'service_date' => ['2030-05-21'], 'meal_session' => ['siang'], 'portions' => [10],
        ])->assertRedirect('/panel')->assertSessionHasErrors(['service_date', 'meal_session', 'portions']);

        $this->get('/panel')->assertOk()->assertSee('Ajukan pesanan');
    }

    public function test_guest_cannot_submit_from_the_panel(): void
    {
        $this->post('/panel/pesanan', self::ORDER)->assertRedirect('/masuk');
        $this->assertDatabaseCount('catering_orders', 0);
    }
}
