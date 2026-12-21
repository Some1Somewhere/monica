<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Connectors\SQLiteConnector;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SqliteConnectionTest extends TestCase
{
    #[Test]
    public function it_takes_the_write_lock_first_and_lets_readers_run_beside_a_writer(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'monica-sqlite-');

        $pdo = new SQLiteConnector()->connect([
            ...config('database.connections.sqlite'),
            'database' => $path,
        ]);

        $journalMode = $pdo->query('PRAGMA journal_mode')->fetchColumn();

        unset($pdo);
        array_map(unlink(...), glob("{$path}*") ?: []);

        $this->assertSame('wal', $journalMode);
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
    }
}
