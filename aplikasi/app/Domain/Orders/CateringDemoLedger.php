<?php

namespace App\Domain\Orders;

use App\Models\CateringDemoInvoice;
use App\Models\CateringOrder;
use App\Models\CateringOrderDispatch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CateringDemoLedger
{
    public function quote(CateringOrder $order): ?array
    {
        $dispatch = $order->dispatchRecord()->with(['receipt.supplement', 'receipt.shortfallClosure', 'receipt.packageAcceptance'])->first();
        $acceptance = $dispatch?->receipt?->packageAcceptance;
        ['quantities' => $arrived] = CateringPackageArrival::forDispatch($order, $dispatch);
        if ($acceptance === null || $arrived === null || array_column($acceptance->packages, 'portions', 'package_id') != $arrived) {
            return null;
        }

        $lines = $order->packageLines->map(function ($line) use ($arrived): array {
            $portions = $arrived[$line->package_id];

            return ['name' => $line->name, 'portions' => $portions, 'unit_price' => $line->unit_price, 'subtotal' => $portions * $line->unit_price];
        })->all();

        return ['acceptance_id' => $acceptance->id, 'lines' => $lines, 'total' => array_sum(array_column($lines, 'subtotal'))];
    }

    public function issue(CateringOrder $order, User $admin, ?string $dueOn = null): void
    {
        DB::transaction(function () use ($order, $admin, $dueOn): void {
            // Kunci pesanan dan keberangkatan agar jumlah akhir dan bukti tidak dibaca di tengah perubahan pengiriman.
            $locked = CateringOrder::query()->lockForUpdate()->findOrFail($order->id);
            $locked->dispatchRecord()->lockForUpdate()->first();
            if (CateringDemoInvoice::query()->where('order_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['demo_invoice' => 'Tagihan demo untuk pesanan ini sudah terbit.']);
            }
            $quote = $this->quote($locked);
            if ($quote === null) {
                throw ValidationException::withMessages(['demo_invoice' => 'Jumlah akhir dan bukti penerimaan yang cocok harus tersedia.']);
            }
            CateringDemoInvoice::query()->create($quote + [
                'order_id' => $locked->id,
                'issued_by' => $admin->id,
                'issued_at' => now(),
                'due_on' => $dueOn ?? $this->defaultDueOn($locked),
            ]);
        }, 3);
    }

    public function defaultDueOn(CateringOrder $order): string
    {
        // Tanggal contoh demo, dapat ditinjau Admin sebelum penerbitan.
        return $order->service_date->copy()->startOfMonth()->addMonth()->day(10)->toDateString();
    }

    public function recordPayment(CateringOrder $order, User $admin, array $data): void
    {
        try {
            DB::transaction(function () use ($order, $admin, $data): void {
                $invoice = CateringDemoInvoice::query()->where('order_id', $order->id)->lockForUpdate()->first();
                $pending = (int) $order->demoCash()->whereNull('payment_id')->value('amount');
                if ($invoice === null || (int) $data['amount'] > $this->balance($invoice) - $pending) {
                    throw ValidationException::withMessages(['demo_payment' => 'Pembayaran harus merujuk tagihan terbit dan tidak boleh melebihi sisa di luar setoran yang masih menunggu.']);
                }
                // Satu catatan pembayaran langsung dialokasikan ke satu tagihan; aplikasi tidak memindahkan uang.
                $invoice->payments()->create($data + ['recorded_by' => $admin->id, 'recorded_at' => now()]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['demo_payment' => 'Rujukan pembayaran demo sudah digunakan.']);
        }
    }

    public function collectCash(CateringOrderDispatch $dispatch, User $courier, int $amount): void
    {
        DB::transaction(function () use ($dispatch, $courier, $amount): void {
            $order = CateringOrder::query()->lockForUpdate()->findOrFail($dispatch->catering_order_id);
            $current = $order->dispatchRecord()->where('courier_id', $courier->id)->lockForUpdate()->firstOrFail();
            $invoice = CateringDemoInvoice::query()->where('order_id', $order->id)->lockForUpdate()->first();
            if ($order->demoCash()->exists()) {
                $this->cashError('Uang tunai untuk pesanan ini sudah dicatat.');
            }
            $limit = $this->deliveredValue($order, $current);
            if ($invoice !== null) {
                $limit = min($limit, $this->balance($invoice));
            }
            if ($amount < 1 || $amount > $limit) {
                $this->cashError('Catat tunai setelah paket sampai. Nominal tidak boleh melebihi nilai paket sampai atau sisa tagihan.');
            }

            // Penerimaan oleh Pengantar bukan pembayaran terverifikasi; belum memengaruhi saldo.
            $order->demoCash()->create(['courier_id' => $courier->id, 'amount' => $amount, 'collected_at' => now()]);
        }, 3);
    }

    public function confirmDeposit(CateringOrder $order, User $admin): void
    {
        DB::transaction(function () use ($order, $admin): void {
            $locked = CateringOrder::query()->lockForUpdate()->findOrFail($order->id);
            $invoice = CateringDemoInvoice::query()->where('order_id', $locked->id)->lockForUpdate()->first();
            $cash = $locked->demoCash()->first();
            if ($invoice === null || $cash === null || $cash->payment_id !== null) {
                $this->cashError('Terbitkan tagihan terlebih dahulu dan konfirmasi hanya setoran yang masih menunggu.');
            }
            if ($cash->amount > $this->balance($invoice)) {
                $this->cashError('Nominal setoran melebihi sisa tagihan; perlu ditinjau Admin.');
            }

            $payment = $invoice->payments()->create([
                'recorded_by' => $admin->id,
                'reference' => '@cash:'.$cash->id,
                'method' => 'tunai',
                'amount' => $cash->amount,
                'recorded_at' => now(),
            ]);
            $cash->update(['payment_id' => $payment->id]);
        }, 3);
    }

    private function deliveredValue(CateringOrder $order, CateringOrderDispatch $dispatch): int
    {
        $receipt = $dispatch->receipt;
        if ($receipt?->received_packages === null) {
            return 0;
        }
        $arrived = $receipt->received_packages;
        $supplement = $receipt->supplement;
        if ($supplement?->received_at !== null) {
            foreach ($supplement->packages ?? [] as $line) {
                $arrived[$line['package_id']] = ($arrived[$line['package_id']] ?? 0) + $line['portions'];
            }
        }

        return $order->packageLines->sum(fn ($line): int => $line->unit_price * min($line->portions, $arrived[$line->package_id] ?? 0));
    }

    private function balance(CateringDemoInvoice $invoice): int
    {
        return $invoice->total - (int) $invoice->payments()->sum('amount');
    }

    private function cashError(string $message): never
    {
        throw ValidationException::withMessages(['demo_cash' => $message]);
    }

    public function outstandingFor(int $mandorId): int
    {
        // Hitung semua tagihan Mandor dalam satu pembacaan; plafon tidak mengubah status pesanan.
        return (int) CateringDemoInvoice::query()->join('catering_orders', 'catering_orders.id', '=', 'catering_demo_invoices.order_id')
            ->where('catering_orders.mandor_id', $mandorId)
            ->selectRaw('COALESCE(SUM(total - COALESCE((SELECT SUM(amount) FROM catering_demo_payments WHERE invoice_id = catering_demo_invoices.id), 0)), 0) AS outstanding')
            ->first()->outstanding;
    }
}
