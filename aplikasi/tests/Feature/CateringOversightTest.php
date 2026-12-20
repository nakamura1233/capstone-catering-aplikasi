<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOversightTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel/direktur/pantau';

    private const SLOT = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    public function test_two_independent_supervisors_see_filtered_progress_without_admin_data(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $director = User::factory()->create(['catering_role' => 'direktur', 'name' => 'Direktur Demo']);
        $commissioner = User::factory()->create(['catering_role' => 'direktur', 'name' => 'Komisaris Demo']);
        $makeOrder = static fn (string $name, array $slot) => CateringOrder::factory()->for(User::factory()->state(['catering_role' => 'mandor', 'name' => $name]), 'mandor')->create($slot + ['portions' => 10] + self::DELIVERY_FIXTURE);
        $order = $makeOrder('Tujuan Pantau A', self::SLOT);
        $makeOrder('Tujuan Pantau B', self::SLOT);
        $makeOrder('Tujuan Sore', array_replace(self::SLOT, ['meal_session' => 'sore']));
        app(CateringMealSessions::class)->finalize($admin, self::SLOT['service_date'], 'siang', app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, self::SLOT['service_date'], 'siang');
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, 9, 1);
        $deliveries = app(CateringDeliveries::class);
        $deliveries->assign($admin, $order->id, $courier->id);
        $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, 8, 'Catatan internal Pengantar.');
        $deliveries->recordRecipientConfirmation($admin, $order->id, 'Nama penerima internal', 8, 'Bukti internal.');

        foreach ([$director, $commissioner] as $supervisor) {
            $this->actingAs($supervisor)->get('/panel')->assertOk()->assertSeeText('Pantau operasional');
            $this->get(self::PATH.'?'.http_build_query(self::SLOT))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSeeText('2 pesanan')->assertSeeText('2 final')->assertSeeText('Rekap terbitan 1')
                ->assertSeeText('Tujuan Pantau A')->assertSeeText('9 dibawa')->assertSeeText('8 sampai')
                ->assertSeeText('Tujuan Pantau B')->assertSeeText('Belum berangkat')->assertDontSeeText('Tujuan Sore')
                ->assertDontSeeText('Catatan internal Pengantar.')->assertDontSeeText('Nama penerima internal')->assertDontSeeText('Bukti internal.')
                ->assertDontSeeText('Terbitkan rekap')->assertDontSeeText('Tandai sedang diantar');
        }
        $this->get(self::PATH.'?service_date[]=2030-05-21&meal_session=malam')->assertOk()
            ->assertSeeText('Pilih tanggal layanan yang valid.')->assertDontSeeText('Tujuan Pantau A');
        $this->get(self::PATH.'?service_date=2030-05-22&meal_session=siang')->assertOk()->assertSeeText('Belum ada pesanan untuk tanggal dan sesi ini.');
    }

    public function test_supervision_does_not_grant_transaction_access(): void
    {
        $this->get(self::PATH)->assertRedirect('/masuk');
        foreach (['admin', 'mandor', 'pengantar', 'dapur'] as $role) {
            $this->actingAs(User::factory()->create(['catering_role' => $role]))->get(self::PATH)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['catering_role' => 'direktur', 'catering_active' => false]))->get(self::PATH)->assertForbidden();
        $director = User::factory()->create(['catering_role' => 'direktur']);
        $order = CateringOrder::factory()->create();
        $detail = '/panel/pesanan/'.$order->id;
        $this->actingAs($director)->post(self::PATH, self::SLOT)->assertStatus(405);
        $this->get($detail)->assertForbidden();
        $this->get("$detail/pratinjau-tagihan")->assertForbidden();
        $this->post('/panel/rekap/terbitkan', self::SLOT)->assertForbidden();
        $this->post("$detail/susulan", [])->assertForbidden();
        $this->post("$detail/tutup-sisa", [])->assertForbidden();
        $this->get('/panel/paket')->assertForbidden();
        $this->get('/panel/akun')->assertForbidden();
    }
}
