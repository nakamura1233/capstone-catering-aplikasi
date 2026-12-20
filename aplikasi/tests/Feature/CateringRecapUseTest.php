<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CateringRecapUseTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    public function test_admin_records_reported_first_use_once_for_the_exact_publication(): void
    {
        [$publication, $admin, $mandor] = $this->publishedRecap();
        $recorder = User::factory()->create(['catering_role' => 'admin', 'name' => 'Admin Pencatat']);
        $path = '/panel/rekap/terbitan/'.$publication->id;
        $payload = ['used_at' => '2030-05-21T08:15', 'confirmation' => 'Dapur menelepon dan mengonfirmasi terbitan 1 sudah dipakai.'];
        $this->travelTo(now()->setTime(8, 30));

        $this->actingAs($recorder)->get($path)->assertOk()->assertSeeText('Pemakaian oleh Dapur belum dicatat')->assertSeeText('Catat pemakaian pertama');
        $this->post("$path/pemakaian", $payload + ['recorded_by' => $admin->id])->assertRedirect($path)->assertSessionHas('recap_use_notice');
        $this->assertDatabaseHas('catering_recap_uses', [
            'publication_id' => $publication->id,
            'recorded_by' => $recorder->id,
            'used_at' => '2030-05-21 08:15:00',
            'recorded_at' => '2030-05-21 08:30:00',
            'confirmation' => $payload['confirmation'],
        ]);
        $this->get($path)->assertOk()->assertSeeText('Admin Pencatat')->assertSeeText($payload['confirmation'])
            ->assertSeeText('08:15')->assertSeeText('08:30')->assertDontSeeText('Pemakaian oleh Dapur belum dicatat');
        $this->post("$path/pemakaian", ['used_at' => '2030-05-21T08:20', 'confirmation' => 'Klik ulang.'])
            ->assertRedirect($path)->assertSessionHasErrors('usage');
        $this->assertDatabaseCount('catering_recap_uses', 1);
        $this->assertDatabaseMissing('catering_recap_uses', ['confirmation' => 'Klik ulang.']);

        $order = CateringOrder::query()->sole();
        $workflow = app(CateringOrderWorkflow::class);
        $this->travelTo(Carbon::parse('2030-05-21 08:50:00', 'Asia/Jakarta'));
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Tambahan porsi.');
        $workflow->decideAddition($recorder, $order->id, $addition->id, true, 'Dapur siap.');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');
        $next = CateringRecapPublication::query()->where('version', 2)->sole();
        $this->get('/panel/rekap/terbitan/'.$next->id)->assertOk()->assertSeeText('Pemakaian oleh Dapur belum dicatat');
        $this->assertDatabaseMissing('catering_recap_uses', ['publication_id' => $next->id]);
    }

    public function test_invalid_time_confirmation_and_roles_cannot_record_use(): void
    {
        [$publication, $admin, $mandor] = $this->publishedRecap();
        $path = '/panel/rekap/terbitan/'.$publication->id;
        $endpoint = "$path/pemakaian";
        $payload = ['used_at' => '2030-05-21T08:05', 'confirmation' => 'Konfirmasi Dapur.'];
        $this->travelTo(now()->setTime(8, 30));

        auth()->forgetGuards();
        $this->app['session']->flush();
        $this->post($endpoint, $payload)->assertRedirect('/masuk');
        $this->actingAs($mandor)->post($endpoint, $payload)->assertForbidden();
        $this->actingAs($admin)->from($path)->post($endpoint, ['used_at' => '2030-05-21T07:59', 'confirmation' => 'Konfirmasi Dapur.'])
            ->assertRedirect($path)->assertSessionHasErrors('used_at');
        $this->from($path)->post($endpoint, ['used_at' => '2030-05-21T08:31', 'confirmation' => ' '])
            ->assertRedirect($path)->assertSessionHasErrors(['used_at', 'confirmation']);
        $this->assertDatabaseCount('catering_recap_uses', 0);
    }

    /** @return array{CateringRecapPublication, User, User} */
    private function publishedRecap(): array
    {
        $this->travelTo(now()->setDate(2030, 5, 21)->setTime(0, 50, 0));
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $this->actingAs($mandor)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 10])->assertCreated();
        $this->travelTo(now()->setDate(2030, 5, 21)->setTime(8, 0, 42));
        $this->actingAs($admin)->post('/panel/rekap/finalisasi', self::SESSION)->assertSessionHas('recap_notice');
        $this->post('/panel/rekap/terbitkan', self::SESSION)->assertSessionHas('recap_notice');

        return [CateringRecapPublication::query()->sole(), $admin, $mandor];
    }
}
