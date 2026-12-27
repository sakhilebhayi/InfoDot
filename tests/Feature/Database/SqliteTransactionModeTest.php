<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * The browser tests run several processes against one SQLite file and set DB_TRANSACTION_MODE=IMMEDIATE, so a
 * transaction that reads and then writes (creating a business) waits for another writer instead of failing at once
 * with "database is locked". These tests prove the setting reaches the connection, and that it is off by default.
 */
class SqliteTransactionModeTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'txmode').'.sqlite';
        touch($this->file);
        $other = new PDO('sqlite:'.$this->file);
        $other->exec('create table notes (id integer primary key, body text)');
    }

    protected function tearDown(): void
    {
        DB::purge('txmode');
        @unlink($this->file);

        parent::tearDown();
    }

    public function test_the_mode_is_unset_unless_the_environment_asks_for_it(): void
    {
        $this->assertNull(config('database.connections.sqlite.transaction_mode'));
    }

    public function test_an_immediate_transaction_takes_the_write_lock_when_it_begins(): void
    {
        $this->connectWith('IMMEDIATE');
        DB::connection('txmode')->beginTransaction();

        try {
            $this->assertFalse($this->anotherProcessCanWrite(), 'IMMEDIATE should hold the write lock from the start.');
        } finally {
            DB::connection('txmode')->rollBack();
        }
    }

    public function test_a_deferred_transaction_takes_no_lock_until_it_writes(): void
    {
        $this->connectWith(null);
        DB::connection('txmode')->beginTransaction();

        try {
            $this->assertTrue($this->anotherProcessCanWrite(), 'DEFERRED should take no lock before its first statement.');
        } finally {
            DB::connection('txmode')->rollBack();
        }
    }

    private function connectWith(?string $mode): void
    {
        config(['database.connections.txmode' => [
            'driver' => 'sqlite',
            'database' => $this->file,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 0,
            'transaction_mode' => $mode,
        ]]);
        DB::purge('txmode');
    }

    private function anotherProcessCanWrite(): bool
    {
        $other = new PDO('sqlite:'.$this->file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 0]);

        try {
            $other->exec("insert into notes (body) values ('from another process')");

            return true;
        } catch (PDOException $e) {
            $this->assertStringContainsString('database is locked', $e->getMessage());

            return false;
        }
    }
}
