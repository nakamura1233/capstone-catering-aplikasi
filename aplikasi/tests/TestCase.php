<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected const DELIVERY_FIXTURE = [
        'delivery_address' => 'Tujuan sintetis pengujian',
        'delivery_map_url' => 'https://maps.app.goo.gl/contohuji',
        'delivery_phone' => '081234567890',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Cegah RefreshDatabase menghapus database lokal/produksi bila PHPUnit dijalankan di luar php-test.
        if (config('database.default') === 'mysql' && config('database.connections.mysql.database') !== 'catering_test') {
            throw new RuntimeException('PHPUnit ditolak: koneksi MySQL bukan catering_test ('.(string) config('database.connections.mysql.database').'). Jalankan lewat service php-test.');
        }
    }
}
