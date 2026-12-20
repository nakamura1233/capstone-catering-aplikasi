<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringDeliveryReviewQueueTest extends TestCase
{
    use RefreshDatabase;

    private const QUEUE = '/panel/pengantaran/pemeriksaan';

    public function test_admin_can_find_pending_follow_up_and_checked_destinations_without_mixing_them(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $date = '2030-05-21';
        $session = 'siang';
        $orders = [];
        foreach (['Menunggu Utama', 'Menunggu Berikutnya', 'Perlu Klarifikasi', 'Sudah Dicek', 'Belum Sampai'] as $name) {
            $mandor = User::factory()->create(['name' => 'Tujuan '.$name, 'catering_role' => 'mandor']);
            $orders[] = app(CateringOrderSubmissions::class)->submit($mandor, $date, $session, 10, self::DELIVERY_FIXTURE);
        }
        app(CateringMealSessions::class)->finalize($admin, $date, $session, app(CateringOrderWorkflow::class));
        app(CateringRecapPublications::class)->publish($admin, $date, $session);
        $deliveries = app(CateringDeliveries::class);
        $this->travelTo(now()->setTime(8, 0));
        foreach ($orders as $index => $order) {
            app(CateringOrderDispatches::class)->dispatch($admin, $order->id, 10, 1);
            $deliveries->assign($admin, $order->id, $courier->id);
            if ($index !== 4) {
                $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, $index === 2 ? 8 : 10, $index === 2 ? 'Delapan porsi diserahkan.' : null);
                $this->travel(1)->minutes();
            }
        }
        $deliveries->review($admin, $orders[2]->id, 'follow_up', 'Perlu klarifikasi selisih.');
        $deliveries->review($admin, $orders[3]->id, 'checked', 'Jumlah cocok.');
        $deliveries->recordRecipientConfirmation($admin, $orders[3]->id, 'Penerima Sintetis C', 10, 'Konfirmasi cocok.');
        $deliveries->recordRecipientConfirmation($admin, $orders[0]->id, 'Penerima Sintetis A', 9, 'Belum diperiksa Admin.');

        $this->actingAs($admin)->get('/panel')->assertOk()->assertSee(self::QUEUE);
        $this->get(self::QUEUE)->assertOk()->assertSeeTextInOrder(['Tujuan Menunggu Utama', 'Tujuan Menunggu Berikutnya'])
            ->assertDontSeeText('Tujuan Perlu Klarifikasi')->assertDontSeeText('Tujuan Sudah Dicek')->assertDontSeeText('Tujuan Belum Sampai')
            ->assertSee('/panel/pesanan/'.$orders[0]->id);
        $this->get(self::QUEUE.'?status=follow_up')->assertOk()->assertSeeText('Tujuan Perlu Klarifikasi')->assertSeeText('Sampai: 8 porsi')
            ->assertDontSeeText('Tujuan Menunggu Utama')->assertDontSeeText('Tujuan Sudah Dicek')->assertDontSeeText('Tujuan Belum Sampai');
        $this->get(self::QUEUE.'?status=checked')->assertOk()->assertSeeText('Tujuan Sudah Dicek')
            ->assertDontSeeText('Tujuan Perlu Klarifikasi')->assertDontSeeText('Tujuan Menunggu Berikutnya')->assertDontSeeText('Tujuan Belum Sampai');
    }

    public function test_queue_is_admin_only_and_invalid_filters_do_not_expand_access(): void
    {
        $this->get(self::QUEUE)->assertRedirect('/masuk');
        foreach (['mandor', 'pengantar', 'direktur', 'dapur'] as $role) {
            $this->actingAs(User::factory()->create(['catering_role' => $role]))->get(self::QUEUE)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['catering_role' => 'admin']))
            ->get(self::QUEUE.'?status[]=checked')->assertOk()->assertSeeText('Filter tidak dikenali. Menampilkan antrean awal.')->assertSeeText('Tidak ada kiriman pada filter ini.');
    }
}
