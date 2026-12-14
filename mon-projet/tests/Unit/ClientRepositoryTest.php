<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repository\ClientRepository;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class ClientRepositoryTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var ClientRepository */
    private $clients;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/esakafo_clients_' . uniqid('', true) . '.sqlite';
        $this->db = new SimplePdo('sqlite:' . $this->dbPath);
        $this->db->exec(
            "CREATE TABLE clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                telephone TEXT UNIQUE,
                adresse TEXT,
                notes TEXT,
                actif INTEGER NOT NULL DEFAULT 1,
                deleted_at TEXT,
                cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $this->clients = new ClientRepository($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testPaginationIsServerSideAndClampsOutOfRangePages(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $this->clients->create([
                'nom' => sprintf('Client %02d', $i),
                'telephone' => null,
                'adresse' => null,
                'notes' => null,
            ]);
        }

        $lastPage = $this->clients->paginateActive(99);

        self::assertSame(11, $lastPage['total']);
        self::assertSame(2, $lastPage['page']);
        self::assertSame(2, $lastPage['pages']);
        self::assertCount(1, $lastPage['clients']);
    }

    public function testSoftDeleteHidesClientFromActiveListsAndDetails(): void
    {
        $id = $this->clients->create([
            'nom' => 'Client à archiver',
            'telephone' => '0340000000',
            'adresse' => null,
            'notes' => null,
        ]);

        self::assertTrue($this->clients->softDelete($id));
        self::assertNull($this->clients->findActive($id));
        self::assertSame(0, $this->clients->paginateActive(1)['total']);
        self::assertTrue($this->clients->phoneExists('0340000000'));
    }
}
