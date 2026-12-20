<?php

use App\Domain\Orders\CateringBillingPreview;
use App\Domain\Orders\CateringDeliveries;
use App\Domain\Orders\CateringDeliverySupplements;
use App\Domain\Orders\CateringMealSessions;
use App\Domain\Orders\CateringOrderDispatches;
use App\Domain\Orders\CateringOrderSubmissions;
use App\Domain\Orders\CateringOrderWorkflow;
use App\Domain\Orders\CateringRecapPublications;
use App\Models\CateringDailyPackage;
use App\Models\CateringDeliveryShortfallClosure;
use App\Models\CateringDeliverySupplement;
use App\Models\CateringOrder;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== 'db-test'
    || DB::connection()->getDatabaseName() !== 'catering_test') {
    fwrite(STDERR, "Fixture hanya boleh dijalankan di instance MySQL demo yang terisolasi.\n");
    exit(1);
}
$password = getenv('DEMO_PASSWORD');
if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72
    || User::query()->exists() || CateringOrder::query()->exists()) {
    fwrite(STDERR, "Fixture membutuhkan akun demo sementara dan basis data kosong.\n");
    exit(1);
}

$scenario = $argv[1] ?? 'porsi';
if (! in_array($scenario, ['porsi', 'paket'], true)) {
    fwrite(STDERR, "Pilih skenario porsi atau paket.\n");
    exit(2);
}

$orders = DB::transaction(function () use ($password, $scenario) {
    $makeUser = static fn (string $name, string $email, string $role): User => User::query()->forceCreate([
        'name' => $name,
        'email' => $email.'@example.test',
        'password' => $password,
        'catering_role' => $role,
    ]);

    $admin = $makeUser('Admin Demo', 'admin.demo', 'admin');
    $courier = $makeUser('Pengantar Demo', 'pengantar.demo', 'pengantar');
    $date = now('Asia/Jakarta')->addDay()->toDateString();
    $packages = [];
    if ($scenario === 'paket') {
        $makeUser('Dapur Demo', 'dapur.demo', 'dapur');
        $makeUser('Direktur Demo', 'direktur.demo', 'direktur');
        $makeUser('Komisaris Demo', 'komisaris.demo', 'direktur');
        $egg = CateringDailyPackage::query()->create(['service_date' => null, 'meal_session' => CateringDailyPackage::SESSION_ALL, 'active' => true, 'name' => 'Paket Telur', 'contents' => 'Nasi dan telur', 'unit_price' => 10_000]);
        $chicken = CateringDailyPackage::query()->create(['service_date' => null, 'meal_session' => CateringDailyPackage::SESSION_ALL, 'active' => true, 'name' => 'Paket Ayam', 'contents' => 'Nasi, ayam, dan sayur', 'unit_price' => 20_000]);
        $packages = [$egg, $chicken];
    }
    $orders = [];
    $submissions = app(CateringOrderSubmissions::class);
    foreach (['A · Lengkap', 'B · Menunggu susulan', 'C · Sisa ditutup'] as $index => $name) {
        $mandor = $makeUser('Tujuan '.$name, 'mandor'.($index + 1).'.demo', 'mandor');
        $destination = [
            'delivery_address' => 'Pos simulasi '.($index + 1),
            'delivery_map_url' => 'https://maps.app.goo.gl/PinSimulasi'.($index + 1),
            'delivery_phone' => '08120000000'.($index + 1),
        ];
        if ($scenario === 'paket') {
            $orders[] = $submissions->submitPackages($mandor, $date, 'siang', array_map(
                fn (CateringDailyPackage $package, int $portions): array => ['package_id' => $package->id, 'fingerprint' => $package->fingerprint(), 'portions' => $portions],
                $packages, [6, 4],
            ), $destination);
        } else {
            $orders[] = $submissions->submit($mandor, $date, 'siang', 10, $destination);
        }
    }
    app(CateringMealSessions::class)->finalize($admin, $date, 'siang', app(CateringOrderWorkflow::class));
    app(CateringRecapPublications::class)->publish($admin, $date, 'siang');

    $deliveries = app(CateringDeliveries::class);
    $supplements = app(CateringDeliverySupplements::class);
    foreach ($orders as $index => $order) {
        if ($scenario === 'paket') {
            [$egg, $chicken] = $packages;
            $carried = [$egg->id => 6, $chicken->id => $index === 0 ? 4 : 3];
            $arrived = [$egg->id => 6, $chicken->id => $index === 0 ? 4 : 2];
            app(CateringOrderDispatches::class)->dispatch($admin, $order->id, $carried, 1);
            $deliveries->assign($admin, $order->id, $courier->id);
            $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, $arrived, $index === 0 ? null : 'Simulasi: 2 Paket Ayam diserahkan.');

            continue;
        }
        $portions = $index === 0 ? 10 : 9;
        app(CateringOrderDispatches::class)->dispatch($admin, $order->id, $portions, 1);
        $deliveries->assign($admin, $order->id, $courier->id);
        $deliveries->complete($courier, $order->dispatchRecord()->sole()->id, $portions, $index === 0 ? null : 'Simulasi: 9 porsi diserahkan.');
        $deliveries->review($admin, $order->id, $index === 0 ? 'checked' : 'follow_up', 'Simulasi pemeriksaan awal.');
        if ($index > 0) {
            $deliveries->recordClarification($admin, $order->id, 'Simulasi: hanya 9 porsi dikemas.');
        }
    }
    $supplements->schedule($admin, $orders[1]->id, $courier->id);
    $supplements->closeUnsent($admin, $orders[2]->id, 'Simulasi: sisa tidak bisa disusulkan.');

    $preview = app(CateringBillingPreview::class);
    $previews = array_map(fn (CateringOrder $order) => $preview->forOrder($order), $orders);
    $remainder = $scenario === 'paket' ? 2 : 1;
    $quantities = array_column($previews, 'portions');
    if ($quantities !== [10, null, 10 - $remainder]
        || CateringDeliverySupplement::query()->where('portions', $remainder)->whereNull('received_at')->count() !== 1
        || CateringDeliveryShortfallClosure::query()->where('portions', $remainder)->count() !== 1) {
        throw new RuntimeException('Fixture tidak menghasilkan tiga skenario demo yang diharapkan.');
    }

    if ($scenario === 'paket') {
        $expected = [$packages[1]->id => 2];
        $supplement = CateringDeliverySupplement::query()->sole();
        $closure = CateringDeliveryShortfallClosure::query()->sole();
        if (array_column($supplement->packages, 'portions', 'package_id') !== $expected
            || array_column($closure->packages, 'portions', 'package_id') !== $expected
            || array_sum(array_column($previews[0]['lines'], 'subtotal')) !== 140_000
            || array_sum(array_column($previews[2]['lines'], 'subtotal')) !== 100_000) {
            throw new RuntimeException('Jenis paket atau nominal simulasi demo tidak sesuai.');
        }
    }

    return $orders;
});

printf("Tanggal layanan demo: %s.\n", $orders[0]->service_date->toDateString());
printf("Data sintetis: A lengkap /panel/pesanan/%d; B perlu susulan /panel/pesanan/%d; C sisa ditutup /panel/pesanan/%d.\n", ...array_map(fn (CateringOrder $order) => $order->id, $orders));
