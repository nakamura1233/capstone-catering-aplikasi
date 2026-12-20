<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MysqlConnectionTest extends TestCase
{
    public function test_laravel_can_write_and_rollback_on_the_isolated_mysql_database(): void
    {
        if (getenv('RUN_MYSQL_INTEGRATION') !== '1') {
            $this->markTestSkipped('Jalankan melalui layanan php-test di Docker Compose.');
        }

        $connection = DB::connection();

        // Fail fast jika PHPUnit jatuh kembali ke SQLite atau menunjuk DB kerja.
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('db-test', $connection->getConfig('host'));
        $this->assertSame('mysql', $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME));
        $this->assertSame('catering_test', $connection->selectOne('SELECT DATABASE() AS db_name')->db_name);

        $connection->beginTransaction();

        try {
            $user = User::factory()->create();
            $this->assertSame($user->email, User::query()->findOrFail($user->id)->email);
        } finally {
            $connection->rollBack();
        }

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
