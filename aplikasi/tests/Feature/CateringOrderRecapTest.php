<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CateringOrderRecapTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel/rekap';

    public function test_admin_recap_counts_only_current_final_portions_for_the_selected_date_and_session(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $workflow = app(CateringOrderWorkflow::class);
        $order = $workflow->finalize($this->order('Mandor Utama', 10)->id);
        $approved = $workflow->requestAddition($order->mandor, $order->id, 2, 'Dua pekerja tambahan.');
        $workflow->decideAddition($admin, $order->id, $approved->id, true, 'Dapur siap.');
        $workflow->requestAddition($order->mandor, $order->id, 8, 'Masih menunggu keputusan.');
        $workflow->finalize($this->order('Mandor Kedua', 7)->id);
        $this->order('Masih Diajukan', 100);
        $workflow->finalize($this->order('Sesi Lain', 200, ['meal_session' => 'sore'])->id);
        $workflow->finalize($this->order('Tanggal Lain', 300, ['service_date' => '2030-05-22'])->id);

        $this->actingAs($admin)->get('/panel')->assertOk()->assertSee(self::PATH);
        $this->get(self::PATH.'?service_date=2030-05-21&meal_session=siang')->assertOk()
            ->assertSeeText('19 porsi final')->assertSeeText('Mandor Utama')->assertSeeText('Mandor Kedua')
            ->assertSeeText('versi 2')->assertDontSeeText('Masih Diajukan')->assertDontSeeText('Sesi Lain')->assertDontSeeText('Tanggal Lain');
    }

    public function test_recap_is_admin_only(): void
    {
        $this->get(self::PATH)->assertRedirect('/masuk');
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $this->actingAs($mandor)->get('/panel')->assertOk()->assertDontSee(self::PATH);
        $this->get(self::PATH)->assertForbidden();
    }

    public function test_recap_opens_with_today_then_tomorrow_in_wib_and_filters_independently_without_writing(): void
    {
        $this->travelTo(Carbon::parse('2030-05-20 18:00:00', 'UTC'));
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $workflow = app(CateringOrderWorkflow::class);
        $workflow->finalize($this->order('Mandor Siang', 10)->id);
        $workflow->finalize($this->order('Mandor Sore', 17, ['meal_session' => 'sore'])->id);
        $pending = $this->order('Mandor Besok', 12, ['service_date' => '2030-05-22']);
        $workflow->finalize($this->order('Di luar rentang', 99, ['service_date' => '2030-05-23'])->id);

        $this->actingAs($admin)->get(self::PATH)->assertOk()
            ->assertSeeTextInOrder(['Hari ini · 21/05/2030', '10 porsi final', '17 porsi final', 'Besok · 22/05/2030', '1 pengajuan belum final · 12 porsi'])
            ->assertDontSeeText('99 porsi final');
        $this->get(self::PATH.'?meal_session=sore')->assertOk()->assertSeeText('17 porsi final')
            ->assertDontSeeText('10 porsi final')->assertDontSeeText('12 porsi');
        $this->get(self::PATH.'?service_date=2030-05-22')->assertOk()->assertSeeText('12 porsi')->assertDontSeeText('Mandor Sore');
        $this->get(self::PATH.'?service_date=2030-05-21&meal_session=sore')->assertOk()
            ->assertSeeText('17 porsi final')->assertDontSeeText('Mandor Siang');
        $this->assertSame(CateringOrder::SUBMITTED, $pending->fresh()->status);
        $this->assertDatabaseCount('catering_meal_sessions', 0);
        $this->assertDatabaseCount('catering_recap_publications', 0);
    }

    public function test_recap_distinguishes_empty_results_and_invalid_filters(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($admin)->get(self::PATH)->assertOk()->assertSeeText('Belum ada pesanan final')->assertDontSeeText('0 porsi final');
        $this->get(self::PATH.'?service_date=2030-05-21&meal_session=siang')->assertOk()->assertSeeText('Belum ada pesanan final');
        $this->get(self::PATH.'?service_date[]=2030-05-21&meal_session=tengah-malam')->assertOk()
            ->assertViewHas('errors', fn ($errors) => $errors->has('service_date') && $errors->has('meal_session'));
    }

    private function order(string $name, int $portions, array $overrides = []): CateringOrder
    {
        $mandor = User::factory()->create(['name' => $name, 'catering_role' => 'mandor']);

        return CateringOrder::factory()->create($overrides + [
            'mandor_id' => $mandor->id,
            'service_date' => '2030-05-21',
            'meal_session' => 'siang',
            'portions' => $portions,
        ]);
    }
}
