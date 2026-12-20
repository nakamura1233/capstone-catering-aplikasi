<?php

namespace Tests\Feature;

use App\Models\CateringDailyPackage;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CateringOrderDestinationTest extends TestCase
{
    use RefreshDatabase;

    private const SLOT = ['service_date' => '2030-05-21', 'meal_session' => 'sore'];

    private const DESTINATION = [
        'delivery_address' => 'Pos tim uji, dekat gerbang biru',
        'delivery_map_url' => 'https://maps.app.goo.gl/ContohSintetis',
        'delivery_phone' => '+62 812-3456-7890',
    ];

    public function test_package_checkout_requires_location_and_only_assigned_courier_sees_contact(): void
    {
        $admin = User::factory()->create(['catering_role' => 'admin']);
        $mandor = User::factory()->create(['catering_role' => 'mandor']);
        $courier = User::factory()->create(['catering_role' => 'pengantar']);
        $other = User::factory()->create(['catering_role' => 'pengantar']);
        $package = CateringDailyPackage::query()->create(self::SLOT + ['name' => 'Paket uji', 'contents' => 'Nasi', 'unit_price' => 10000, 'active' => true]);
        $menu = '/panel/pesan-paket?'.http_build_query(self::SLOT);
        $data = self::SLOT + ['items' => [['package_id' => $package->id, 'fingerprint' => $package->fingerprint(), 'portions' => 4]]];

        $this->actingAs($mandor)->get($menu)->assertOk()->assertSeeText('Tautan Google Maps');
        $this->from($menu)->post('/panel/pesan-paket', $data)->assertSessionHasErrors(array_keys(self::DESTINATION));
        $this->post('/panel/pesan-paket', $data + array_replace(self::DESTINATION, ['delivery_map_url' => 'https://maps.app.goo.gl.example.test/Pin']))
            ->assertSessionHasErrors('delivery_map_url');
        $this->assertDatabaseCount('catering_orders', 0);
        $this->post('/panel/pesan-paket', $data + self::DESTINATION)->assertRedirect('/panel');
        $order = CateringOrder::query()->sole();
        $detail = '/panel/pesanan/'.$order->id;
        $this->assertSame('081234567890', $order->delivery_phone);
        $this->getJson('/api/v1/pesanan')->assertOk()->assertDontSee($order->delivery_phone);
        $this->get($detail)->assertOk()->assertSeeText(self::DESTINATION['delivery_address']);

        $this->actingAs($admin)->post('/panel/rekap/finalisasi', self::SLOT)->assertSessionHas('recap_notice');
        $this->post('/panel/rekap/terbitkan', self::SLOT)->assertSessionHas('recap_notice');
        $this->post("$detail/keberangkatan", ['reference_version' => 1, 'carried_packages' => [$package->id => 4]])->assertSessionHas('dispatch_notice');
        $this->post("$detail/pengantar", ['courier_id' => $courier->id])->assertSessionHas('delivery_notice');
        $this->actingAs($other)->get('/panel')->assertOk()->assertDontSee('081234567890')->assertDontSee(self::DESTINATION['delivery_map_url']);
        $this->actingAs($courier)->get('/panel')->assertOk()->assertSee('tel:+6281234567890')
            ->assertSee(self::DESTINATION['delivery_map_url'])->assertSeeText('Telepon penerima');
        $this->actingAs($mandor)->patch("$detail/tujuan", self::DESTINATION)->assertSessionHasErrors('destination');
    }

    public function test_owner_can_complete_destination_for_an_existing_order_before_departure(): void
    {
        $legacy = CateringOrder::factory()->create();
        $mandor = $legacy->mandor;
        $detail = '/panel/pesanan/'.$legacy->id;
        $update = "$detail/tujuan";
        $this->actingAs(User::factory()->create(['catering_role' => 'mandor']))->patch($update, self::DESTINATION)->assertForbidden();
        $this->actingAs($mandor)->get($detail)->assertOk()->assertSeeText('Belum ada tujuan pengantaran');
        $this->patch($update, self::DESTINATION)->assertRedirect($detail)->assertSessionHas('destination_notice');
        $this->assertSame(self::DESTINATION['delivery_address'], $legacy->fresh()->delivery_address);
        $this->assertSame($legacy->portions, $legacy->fresh()->portions);
    }
}
