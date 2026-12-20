<?php

namespace App\Domain\Orders;

use DomainException;
use InvalidArgumentException;

/**
 * Aturan M-01 untuk satu pesanan yang sudah final. Objek ini belum menyimpan
 * transaksi dan tidak menentukan izin akun, cutoff, atau plafon.
 */
final class FinalOrder
{
    private int $version = 1;

    private ?int $pendingAddition = null;

    private bool $dispatched = false;

    public function __construct(private int $portions)
    {
        if ($portions < 1) {
            throw new InvalidArgumentException('Jumlah final harus lebih dari nol.');
        }
    }

    /** Muat kondisi yang sudah dibaca dan dikunci oleh layanan penyimpanan. */
    public static function restore(int $portions, int $version, ?int $pendingAddition, bool $dispatched): self
    {
        $order = new self($portions);
        $order->version = $version;
        $order->pendingAddition = $pendingAddition;
        $order->dispatched = $dispatched;

        return $order;
    }

    public function portions(): int
    {
        return $this->portions;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function pendingAddition(): ?int
    {
        return $this->pendingAddition;
    }

    /**
     * Simpan usulan terpisah agar jumlah yang dipakai Dapur tidak berubah.
     * Pada irisan ini, putuskan satu usulan dulu sebelum menerima usulan baru.
     */
    public function requestAddition(int $additionalPortions): void
    {
        $this->ensureNotDispatched();

        if ($additionalPortions < 1 || $additionalPortions > PHP_INT_MAX - $this->portions) {
            throw new InvalidArgumentException('Jumlah tambahan tidak valid.');
        }

        if ($this->pendingAddition !== null) {
            throw new DomainException('Masih ada tambahan yang menunggu keputusan.');
        }

        $this->pendingAddition = $additionalPortions;
    }

    public function approveAddition(): void
    {
        // Status bisa berubah sejak pengajuan. Cek lagi saat jumlah akan diterapkan.
        $this->ensureNotDispatched();
        $this->portions += $this->requirePendingAddition();
        $this->version++;
        $this->pendingAddition = null;
    }

    public function rejectAddition(): void
    {
        $this->requirePendingAddition();
        $this->pendingAddition = null;
    }

    /** Kembalikan jumlah final yang menjadi acuan kiriman saat berangkat. */
    public function dispatch(): int
    {
        $this->dispatched = true;

        return $this->portions;
    }

    private function ensureNotDispatched(): void
    {
        if ($this->dispatched) {
            throw new DomainException('Kiriman sudah berangkat; tambahan tidak dapat diterapkan.');
        }
    }

    private function requirePendingAddition(): int
    {
        return $this->pendingAddition ?? throw new DomainException('Tidak ada tambahan yang menunggu keputusan.');
    }
}
