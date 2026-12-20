<?php

namespace Tests\Feature;

use App\Domain\Orders\CateringOrderWorkflow;
use App\Models\CateringOrder;
use App\Models\CateringRecapPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringRecapPublicationTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = ['service_date' => '2030-05-21', 'meal_session' => 'siang'];

    private const RECAP = '/panel/rekap?service_date=2030-05-21&meal_session=siang';

    private const PUBLISH = '/panel/rekap/terbitkan';

    public function test_published_versions_preserve_quantities_and_never_imply_kitchen_use(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['name' => 'Mandor Demo', 'catering_role' => 'mandor']);
        $this->actingAs($mandor)->postJson('/api/v1/pesanan', self::SESSION + ['portions' => 10])->assertCreated();
        $order = CateringOrder::query()->sole();
        $this->actingAs($admin)->post('/panel/rekap/finalisasi', self::SESSION)->assertRedirect(self::RECAP)->assertSessionHas('recap_notice');
        $workflow = app(CateringOrderWorkflow::class);
        $addition = $workflow->requestAddition($mandor, $order->id, 2, 'Dua pekerja tambahan.');

        $this->get(self::RECAP)->assertOk()->assertSeeText('Terbitkan rekap');
        $this->post(self::PUBLISH, self::SESSION + ['published_by' => $mandor->id, 'total_portions' => 999])->assertRedirect(self::RECAP)->assertSessionHas('recap_notice');
        $this->assertDatabaseHas('catering_recap_publications', self::SESSION + ['version' => 1, 'published_by' => $admin->id, 'total_portions' => 10]);
        $firstPath = '/panel/rekap/terbitan/'.CateringRecapPublication::query()->where('version', 1)->sole()->id;
        $this->get($firstPath)->assertOk()->assertSeeText('Rekap terbitan 1')->assertSeeText('10 porsi final')->assertSeeText('Mandor Demo')->assertSeeText('Pemakaian oleh Dapur belum dicatat');

        $this->post(self::PUBLISH, self::SESSION)->assertRedirect(self::RECAP)->assertSessionHasErrors('publication');
        $this->assertDatabaseCount('catering_recap_publications', 1);
        $workflow->decideAddition($admin, $order->id, $addition->id, true, 'Dapur siap.');
        $this->post(self::PUBLISH, self::SESSION)->assertRedirect(self::RECAP)->assertSessionHas('recap_notice');
        $this->assertDatabaseHas('catering_recap_publications', self::SESSION + ['version' => 2, 'total_portions' => 12]);
        $this->get(self::RECAP)->assertOk()->assertSeeText('Terbitan 1')->assertSeeText('Terbitan 2');
        $secondPath = '/panel/rekap/terbitan/'.CateringRecapPublication::query()->where('version', 2)->sole()->id;
        $this->get($firstPath)->assertOk()->assertSeeText('10 porsi final')->assertDontSeeText('12 porsi final');
        $this->get($secondPath)->assertOk()->assertSeeText('12 porsi final')->assertSeeText('versi 2');
        $this->actingAs($mandor)->get($firstPath)->assertForbidden();
    }

    public function test_only_admin_can_publish_and_the_session_must_be_closed(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $order = CateringOrder::factory()->create(self::SESSION + ['mandor_id' => $mandor->id]);
        app(CateringOrderWorkflow::class)->finalize($order->id);

        $this->post(self::PUBLISH, self::SESSION)->assertRedirect('/masuk');
        $this->actingAs($mandor)->post(self::PUBLISH, self::SESSION)->assertForbidden();
        $this->actingAs($admin)->get(self::RECAP)->assertOk()->assertDontSeeText('Terbitkan rekap');
        $this->post(self::PUBLISH, self::SESSION)->assertRedirect(self::RECAP)->assertSessionHasErrors('publication');
        $this->assertDatabaseCount('catering_recap_publications', 0);
    }
}
