<?php

namespace Tests\Feature;

use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringSessionFinalizationTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    private const RECAP = '/panel/rekap?service_date=2030-05-21&meal_session=siang';

    public function test_admin_finalizes_only_the_selected_session_and_both_submission_paths_reject_late_orders(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $otherMandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 10])->assertCreated();
        $this->actingAs($otherMandor)->post('/panel/pesanan', self::SESSION + self::DELIVERY_FIXTURE + ['portions' => 7])->assertRedirect('/panel');
        $sore = CateringOrder::factory()->create(['mandor_id' => $mandor->id, 'service_date' => self::SESSION['service_date'], 'meal_session' => 'sore']);

        $this->actingAs($admin)->get(self::RECAP)->assertOk()->assertSeeText('Finalkan sesi');
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertRedirect(self::RECAP)->assertSessionHas('recap_notice');
        $this->assertDatabaseHas('catering_meal_sessions', self::SESSION + ['closed_by' => $admin->id]);
        $this->assertSame(2, CateringOrder::query()->where(self::SESSION)->where('status', 'final')->where('final_version', 1)->whereNotNull('finalized_at')->count());
        $this->assertSame('submitted', $sore->fresh()->status);
        $this->get(self::RECAP)->assertOk()->assertSeeText('17 porsi final')->assertSeeText('Sesi sudah ditutup')->assertDontSeeText('Finalkan sesi');
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertRedirect(self::RECAP)->assertSessionHasErrors('session');
        $this->assertDatabaseCount('catering_meal_sessions', 1);

        $late = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($late)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 5])
            ->assertConflict()->assertJsonPath('message', 'Sesi sudah ditutup.');
        $this->post('/panel/pesanan', self::SESSION + self::DELIVERY_FIXTURE + ['portions' => 5])->assertRedirect('/panel')
            ->assertSessionHasErrors(['order' => 'Sesi sudah ditutup.']);
        $this->assertDatabaseMissing('catering_orders', ['mandor_id' => $late->id]);

        $order = CateringOrder::query()->where(self::SESSION)->where('mandor_id', $mandor->id)->sole();
        $this->actingAs($mandor)->postJson("/api/v1/pesanan/{$order->id}/tambahan", [
            'additional_portions' => 2, 'reason' => 'Tambahan masih sebelum berangkat.',
        ])->assertCreated();
    }

    public function test_a_conflicting_order_rolls_back_the_entire_closure(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $first = CateringOrder::factory()->create(self::SESSION);
        CateringOrder::factory()->create(self::SESSION + ['dispatched_at' => now()]);

        $this->actingAs($admin)->post('/panel/rekap/finalisasi', self::SESSION)
            ->assertRedirect(self::RECAP)->assertSessionHasErrors('session');
        $this->assertSame('submitted', $first->fresh()->status);
        $this->assertNull($first->fresh()->final_version);
        $this->assertDatabaseCount('catering_meal_sessions', 0);
    }

    public function test_closing_requires_admin_valid_input_and_at_least_one_order(): void
    {
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertRedirect('/masuk');
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->post('/panel/rekap/finalisasi', self::SESSION)->assertForbidden();
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->from('/panel/rekap')->post('/panel/rekap/finalisasi', ['service_date' => '2030-02-30', 'meal_session' => 'malam'])
            ->assertRedirect('/panel/rekap')->assertSessionHasErrors(['service_date', 'meal_session']);
        $this->post('/panel/rekap/finalisasi', self::SESSION)->assertRedirect(self::RECAP)->assertSessionHasErrors('session');
        $this->assertDatabaseCount('catering_meal_sessions', 0);
    }
}
