<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repository\DashboardRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\TrashRepository;
use DomainException;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class CommerceRepositoryTest extends TestCase
{
    /** @var string */
    private $dbPath;
    /** @var SimplePdo */
    private $db;
    /** @var ProductRepository */
    private $products;
    /** @var OrderRepository */
    private $orders;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/esakafo_commerce_' . uniqid('', true) . '.sqlite';
        $this->db = new SimplePdo('sqlite:' . $this->dbPath);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec(
            "CREATE TABLE users (id INTEGER PRIMARY KEY, nom TEXT NOT NULL);
             CREATE TABLE clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL,
                actif INTEGER NOT NULL DEFAULT 1, deleted_at TEXT
             );
             CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE,
                nom TEXT NOT NULL UNIQUE, actif INTEGER NOT NULL DEFAULT 1
             );
             CREATE TABLE plats (
                id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL UNIQUE,
                categorie TEXT NOT NULL, categorie_id INTEGER NOT NULL,
                prix REAL NOT NULL, stock INTEGER NOT NULL, disponible INTEGER NOT NULL DEFAULT 1,
                deleted_at TEXT, cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (categorie_id) REFERENCES categories(id)
             );
             CREATE TABLE commandes (
                id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL,
                user_id INTEGER, statut TEXT NOT NULL, mode_conso TEXT NOT NULL,
                total REAL NOT NULL DEFAULT 0, cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                deleted_at TEXT,
                FOREIGN KEY (client_id) REFERENCES clients(id),
                FOREIGN KEY (user_id) REFERENCES users(id)
             );
             CREATE TABLE lignes_commande (
                id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL,
                plat_id INTEGER NOT NULL, quantite INTEGER NOT NULL,
                prix_unitaire REAL NOT NULL,
                FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
                FOREIGN KEY (plat_id) REFERENCES plats(id) ON DELETE RESTRICT
             )"
        );
        $this->db->runQuery('INSERT INTO users (id, nom) VALUES (1, ?), (2, ?)', ['Utilisateur 1', 'Utilisateur 2']);
        $this->db->runQuery('INSERT INTO categories (id, code, nom) VALUES (1, ?, ?)', ['plat', 'Plat']);
        $this->db->runQuery('INSERT INTO clients (id, nom) VALUES (1, ?), (2, ?)', ['Client 1', 'Client 2']);
        $this->products = new ProductRepository($this->db);
        $this->orders = new OrderRepository($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testOrderSnapshotsPricesCalculatesTotalsAndEnforcesOwnership(): void
    {
        $productId = $this->createProduct('Plat test', 1200, 10);
        $orderId = $this->orders->create(1, 1, 'sur_place', [
            ['product_id' => $productId, 'quantity' => 2],
        ]);
        $this->db->runQuery('UPDATE plats SET prix = ? WHERE id = ?', [9000, $productId]);

        $order = $this->orders->find($orderId, 1, false);
        self::assertIsArray($order);
        self::assertSame(2400.0, (float) $order['total']);
        self::assertSame(1200.0, (float) $order['lines'][0]['prix_unitaire']);
        self::assertNull($this->orders->find($orderId, 2, false));

        try {
            $this->orders->updateDraft($orderId, 2, false, 2, 'sur_place', [
                ['product_id' => $productId, 'quantity' => 1],
            ]);
            self::fail('A user must not modify another user’s order.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('ne peut plus être modifiée', $exception->getMessage());
        }

        $this->orders->transitionStatus($orderId, 1, false, 'validated');
        self::assertSame(8, (int) $this->db->runQuery(
            'SELECT stock FROM plats WHERE id = ?',
            [$productId]
        )->fetchColumn());
        $this->orders->transitionStatus($orderId, 1, true, 'delivered');

        $dashboard = (new DashboardRepository($this->db))->summarize(
            date('Y-m-d'),
            date('Y-m-d'),
            1,
            true
        );
        self::assertSame(1, $dashboard['period_orders']);
        self::assertSame(2400.0, $dashboard['period_revenue']);
    }

    public function testCancellationRestoresReservedStockAndArchiveHidesOrder(): void
    {
        $productId = $this->createProduct('Second produit', 500, 7);
        $orderId = $this->orders->create(2, 2, 'a_emporter', [
            ['product_id' => $productId, 'quantity' => 3],
        ]);
        $this->orders->transitionStatus($orderId, 2, false, 'validated');
        self::assertSame(4, (int) $this->db->runQuery(
            'SELECT stock FROM plats WHERE id = ?',
            [$productId]
        )->fetchColumn());

        $this->orders->transitionStatus($orderId, 2, false, 'cancelled');
        self::assertSame(7, (int) $this->db->runQuery(
            'SELECT stock FROM plats WHERE id = ?',
            [$productId]
        )->fetchColumn());
        self::assertTrue($this->orders->softDelete($orderId, 1, true));
        self::assertNull($this->orders->find($orderId, 1, true));
    }

    public function testProductAndOrderFiltersIgnoreArchivedRecordsAndKeepCategoryScope(): void
    {
        $productId = $this->createProduct('Produit visible', 1000, 5);
        $this->createProduct('Produit archivé', 2000, 4);
        $productResults = $this->products->paginate(1, [
            'search' => 'visible',
            'category' => '1',
            'sort' => 'price',
            'direction' => 'asc',
        ]);
        self::assertSame(1, $productResults['total']);
        self::assertSame($productId, (int) $productResults['products'][0]['id']);
        $this->products->softDelete($productId);
        self::assertSame(0, $this->products->paginate(1, ['search' => 'visible'])['total']);

        $orderProductId = $this->createProduct('Produit commande', 750, 5);
        $orderId = $this->orders->create(1, 1, 'livraison', [
            ['product_id' => $orderProductId, 'quantity' => 1],
        ]);
        $orders = $this->orders->paginate(1, [
            'search' => 'Client 1',
            'status' => 'draft',
            'from' => date('Y-m-d'),
            'to' => date('Y-m-d'),
            'category' => '1',
            'sort' => 'total',
            'direction' => 'asc',
        ], 1, false);
        self::assertSame(1, $orders['total']);
        self::assertSame($orderId, (int) $orders['orders'][0]['id']);
    }

    public function testPermanentDeletionProtectsHistoricalClientAndProductReferences(): void
    {
        $productId = $this->createProduct('Produit historique', 900, 2);
        $orderId = $this->orders->create(1, 1, 'sur_place', [
            ['product_id' => $productId, 'quantity' => 1],
        ]);
        $this->orders->softDelete($orderId, 1, true);
        $this->db->runQuery('UPDATE clients SET deleted_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), 1]);
        $this->products->softDelete($productId);
        $trash = new TrashRepository($this->db);

        try {
            $trash->permanentlyDelete('clients', 1);
            self::fail('A client linked to historical orders must be retained.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('commandes y font référence', $exception->getMessage());
        }

        try {
            $trash->permanentlyDelete('produits', $productId);
            self::fail('A product linked to order lines must be retained.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('lignes de commande', $exception->getMessage());
        }
        $trash->permanentlyDelete('commandes', $orderId);
        self::assertSame(0, (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM lignes_commande WHERE commande_id = ?',
            [$orderId]
        )->fetchColumn());
    }

    private function createProduct(string $name, int $price, int $stock): int
    {
        return $this->products->create([
            'nom' => $name,
            'categorie_id' => 1,
            'prix' => (float) $price,
            'stock' => $stock,
            'disponible' => 1,
        ]);
    }
}
