<?php

use App\Http\Controllers\CateringAccountController;
use App\Http\Controllers\CateringBillingPreviewController;
use App\Http\Controllers\CateringCreditReviewController;
use App\Http\Controllers\CateringDailyPackageController;
use App\Http\Controllers\CateringDeliveryController;
use App\Http\Controllers\CateringDeliveryReviewQueueController;
use App\Http\Controllers\CateringDeliverySupplementController;
use App\Http\Controllers\CateringDemoInvoiceController;
use App\Http\Controllers\CateringKitchenRecapController;
use App\Http\Controllers\CateringOrderAdditionController;
use App\Http\Controllers\CateringOrderAdditionPanelController;
use App\Http\Controllers\CateringOrderController;
use App\Http\Controllers\CateringOrderDispatchController;
use App\Http\Controllers\CateringOrderPanelController;
use App\Http\Controllers\CateringOrderRecapController;
use App\Http\Controllers\CateringOversightController;
use App\Http\Controllers\CateringPackageAcceptanceController;
use App\Http\Controllers\CateringPackageOrderController;
use App\Http\Controllers\CateringRecapUseController;
use App\Http\Controllers\CateringSessionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'catering.company-profile')->name('catering.profile');

Route::middleware('guest:web')->group(function (): void {
    Route::get('/daftar', [CateringAccountController::class, 'registration'])->name('catering.register');
    Route::post('/daftar', [CateringAccountController::class, 'register'])->middleware('throttle:5,1,catering-registration')->name('catering.register.store');
    Route::get('/masuk', [CateringSessionController::class, 'create'])->name('login');
    Route::post('/masuk', [CateringSessionController::class, 'store'])->middleware('throttle:catering-login')->name('login.store');
});

Route::middleware('auth:web')->group(function (): void {
    Route::get('/panel', [CateringOrderPanelController::class, 'index'])->name('catering.panel');
    Route::get('/panel/tagihan', [CateringDemoInvoiceController::class, 'index'])->name('catering.panel.demo-invoices');
    Route::get('/panel/tinjauan-tunggakan', [CateringCreditReviewController::class, 'index'])->name('catering.panel.credit-review');
    Route::post('/panel/tinjauan-tunggakan/kebijakan', [CateringCreditReviewController::class, 'policy'])->name('catering.panel.credit-review.policy');
    Route::post('/panel/tinjauan-tunggakan/mandor/{mandor}', [CateringCreditReviewController::class, 'change'])
        ->whereNumber('mandor')->name('catering.panel.credit-review.change');
    Route::get('/panel/akun', [CateringAccountController::class, 'index'])->name('catering.panel.accounts');
    Route::post('/panel/akun/staf', [CateringAccountController::class, 'storeStaff'])->name('catering.panel.accounts.staff');
    Route::post('/panel/akun/{account}/aktifkan', [CateringAccountController::class, 'activateMandor'])
        ->whereNumber('account')->name('catering.panel.accounts.activate');
    Route::patch('/panel/akun/{account}/status', [CateringAccountController::class, 'toggleStatus'])
        ->whereNumber('account')->name('catering.panel.accounts.status');
    Route::get('/panel/paket', [CateringDailyPackageController::class, 'index'])->name('catering.panel.packages');
    Route::post('/panel/paket', [CateringDailyPackageController::class, 'store'])->name('catering.panel.packages.store');
    Route::get('/panel/paket/{package}/foto', [CateringDailyPackageController::class, 'photo'])
        ->whereNumber('package')->name('catering.panel.packages.photo');
    Route::get('/panel/paket/{package}/ubah', [CateringDailyPackageController::class, 'edit'])
        ->whereNumber('package')->name('catering.panel.packages.edit');
    Route::patch('/panel/paket/{package}', [CateringDailyPackageController::class, 'update'])
        ->whereNumber('package')->name('catering.panel.packages.update');
    Route::patch('/panel/paket/{package}/status', [CateringDailyPackageController::class, 'changeStatus'])
        ->whereNumber('package')->name('catering.panel.packages.status');
    Route::get('/panel/direktur/pantau', CateringOversightController::class)->name('catering.panel.oversight');
    Route::get('/panel/dapur/rekap', CateringKitchenRecapController::class)->name('catering.panel.kitchen.recap');
    Route::get('/panel/dapur/paket-foto/{line}', [CateringKitchenRecapController::class, 'linePhoto'])
        ->whereNumber('line')->name('catering.panel.kitchen.line-photo');
    Route::post('/panel/dapur/rekap/terbitan/{publication}/progres', [CateringKitchenRecapController::class, 'updateProgress'])
        ->whereNumber('publication')->name('catering.panel.kitchen.progress');
    Route::get('/panel/rekap', CateringOrderRecapController::class)->name('catering.panel.recap');
    Route::post('/panel/rekap/finalisasi', [CateringOrderRecapController::class, 'finalize'])->name('catering.panel.recap.finalize');
    Route::post('/panel/rekap/terbitkan', [CateringOrderRecapController::class, 'publish'])->name('catering.panel.recap.publish');
    Route::get('/panel/rekap/terbitan/{publication}', [CateringOrderRecapController::class, 'publication'])
        ->whereNumber('publication')->name('catering.panel.recap.publication');
    Route::post('/panel/rekap/terbitan/{publication}/pemakaian', CateringRecapUseController::class)
        ->whereNumber('publication')->name('catering.panel.recap.use');
    Route::get('/panel/pesan-paket', [CateringPackageOrderController::class, 'index'])->name('catering.panel.package-order');
    Route::post('/panel/pesan-paket', [CateringPackageOrderController::class, 'store'])->name('catering.panel.package-order.store');
    Route::post('/panel/pesanan', [CateringOrderPanelController::class, 'store'])->name('catering.panel.orders.store');
    Route::patch('/panel/pesanan/{order}/tujuan', [CateringOrderPanelController::class, 'updateDestination'])
        ->whereNumber('order')->name('catering.panel.orders.destination');
    Route::get('/panel/pesanan/{order}', [CateringOrderAdditionPanelController::class, 'show'])
        ->whereNumber('order')->name('catering.panel.orders.show');
    Route::get('/panel/pesanan/{order}/paket/{line}/foto', [CateringOrderAdditionPanelController::class, 'linePhoto'])
        ->whereNumber(['order', 'line'])->name('catering.panel.orders.package-line-photo');
    Route::post('/panel/pesanan/{order}/keberangkatan', CateringOrderDispatchController::class)
        ->whereNumber('order')->name('catering.panel.orders.dispatch');
    Route::post('/panel/pesanan/{order}/pengantar', [CateringDeliveryController::class, 'assign'])
        ->whereNumber('order')->name('catering.panel.orders.courier');
    Route::post('/panel/pesanan/{order}/pemeriksaan', [CateringDeliveryController::class, 'review'])
        ->whereNumber('order')->name('catering.panel.orders.delivery-review');
    Route::post('/panel/pesanan/{order}/klarifikasi', [CateringDeliveryController::class, 'clarify'])
        ->whereNumber('order')->name('catering.panel.orders.delivery-clarification');
    Route::post('/panel/pesanan/{order}/konfirmasi-penerima', [CateringDeliveryController::class, 'confirmRecipient'])
        ->whereNumber('order')->name('catering.panel.orders.recipient-confirmation');
    Route::get('/panel/pengantaran/pemeriksaan', CateringDeliveryReviewQueueController::class)->name('catering.panel.delivery.reviews');
    Route::post('/panel/pesanan/{order}/susulan', [CateringDeliverySupplementController::class, 'store'])
        ->whereNumber('order')->name('catering.panel.orders.supplement');
    Route::match(['get', 'post'], '/panel/pesanan/{order}/bukti-penerimaan-paket', CateringPackageAcceptanceController::class)
        ->whereNumber('order')->name('catering.panel.orders.package-acceptance');
    Route::match(['get', 'post'], '/panel/pesanan/{order}/pratinjau-tagihan', CateringBillingPreviewController::class)
        ->whereNumber('order')->name('catering.panel.orders.billing-preview');
    Route::get('/panel/pesanan/{order}/tagihan-demo', [CateringDemoInvoiceController::class, 'show'])->whereNumber('order')->name('catering.panel.orders.demo-invoice');
    Route::post('/panel/pesanan/{order}/tagihan-demo', [CateringDemoInvoiceController::class, 'store'])->whereNumber('order')->name('catering.panel.orders.demo-invoice.store');
    Route::post('/panel/pesanan/{order}/tagihan-demo/pembayaran', [CateringDemoInvoiceController::class, 'payment'])->whereNumber('order')->name('catering.panel.orders.demo-invoice.payment');
    Route::post('/panel/pesanan/{order}/tagihan-demo/setoran', [CateringDemoInvoiceController::class, 'confirmDeposit'])->whereNumber('order')->name('catering.panel.orders.demo-invoice.deposit');
    Route::post('/panel/pengantaran/{dispatch}/tunai-demo', [CateringDemoInvoiceController::class, 'collectCash'])->whereNumber('dispatch')->name('catering.panel.delivery.demo-cash');
    Route::post('/panel/pesanan/{order}/tutup-sisa', [CateringDeliverySupplementController::class, 'closeShortfall'])
        ->whereNumber('order')->name('catering.panel.orders.close-shortfall');
    Route::get('/panel/pesanan/{order}/foto-pengantaran/{stage}', [CateringDeliveryController::class, 'photo'])
        ->whereNumber('order')->whereIn('stage', ['awal', 'susulan'])->name('catering.panel.delivery.photo');
    Route::post('/panel/pengantaran/susulan/{supplement}/selesai', [CateringDeliverySupplementController::class, 'complete'])
        ->whereNumber('supplement')->name('catering.panel.delivery.supplement.complete');
    Route::post('/panel/pengantaran/{dispatch}/selesai', [CateringDeliveryController::class, 'complete'])
        ->whereNumber('dispatch')->name('catering.panel.delivery.complete');
    Route::post('/panel/pesanan/{order}/tambahan', [CateringOrderAdditionPanelController::class, 'store'])
        ->whereNumber('order')->name('catering.panel.additions.store');
    Route::patch('/panel/pesanan/{order}/tambahan/{addition}/keputusan', [CateringOrderAdditionPanelController::class, 'decide'])
        ->whereNumber(['order', 'addition'])->scopeBindings()->name('catering.panel.additions.decide');
    Route::post('/keluar', [CateringSessionController::class, 'destroy'])->name('logout');
});

// Tetap di grup web agar klien Blade nanti memakai sesi dan proteksi CSRF Laravel.
Route::prefix('api/v1')->middleware('auth:web')->group(function (): void {
    Route::get('pesanan', [CateringOrderController::class, 'index'])->name('catering.orders.index');
    Route::post('pesanan', [CateringOrderController::class, 'store'])->name('catering.orders.store');

    Route::get('pesanan/{order}/tambahan', [CateringOrderAdditionController::class, 'index'])
        ->whereNumber('order')->name('catering.additions.index');
    Route::post('pesanan/{order}/tambahan', [CateringOrderAdditionController::class, 'store'])
        ->whereNumber('order')->name('catering.additions.store');
    Route::patch('pesanan/{order}/tambahan/{addition}/keputusan', [CateringOrderAdditionController::class, 'decide'])
        ->whereNumber(['order', 'addition'])->scopeBindings()->name('catering.additions.decide');
});
