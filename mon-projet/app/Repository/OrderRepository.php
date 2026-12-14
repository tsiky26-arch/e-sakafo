<?php

declare(strict_types=1);

namespace App\Repository;

use DomainException;
use flight\database\SimplePdo;
use PDO;
use Throwable;

final class OrderRepository
{
    private const PAGE_SIZE = 20;

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,string> $filters
     * @return array{orders:array<int,array<string,mixed>>,total:int,page:int,pages:int,search:string,status:string,from:string,to:string,category:string,sort:string,direction:string}
     */
    public function paginate(int $page, array $filters, int $userId, bool $manager): array
    {
        $search = trim(substr($filters['search'] ?? '', 0, 100));
        $status = in_array($filters['status'] ?? '', ['draft', 'validated', 'delivered', 'cancelled'], true)
            ? $filters['status']
            : '';
        $from = $this->validDate($filters['from'] ?? '') ? $filters['from'] : '';
        $to = $this->validDate($filters['to'] ?? '') ? $filters['to'] : '';
        $category = ctype_digit($filters['category'] ?? '') ? $filters['category'] : '';
        $sort = in_array($filters['sort'] ?? '', ['date', 'client', 'status', 'total'], true)
            ? $filters['sort']
            : 'date';
        $direction = strtolower($filters['direction'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $where = ['o.deleted_at IS NULL'];
        $params = [];
        if (!$manager) {
            $where[] = 'o.user_id = ?';
            $params[] = $userId;
        }
        if ($search !== '') {
            $where[] = '(CAST(o.id AS CHAR) LIKE ? OR c.nom LIKE ? OR EXISTS (
                SELECT 1 FROM lignes_commande l JOIN plats p ON p.id = l.plat_id
                WHERE l.commande_id = o.id AND p.nom LIKE ?))';
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            array_push($params, $term, $term, $term);
        }
        if ($status !== '') {
            $dbStatuses = $this->dbStatuses($status);
            $where[] = 'o.statut IN (' . implode(', ', array_fill(0, count($dbStatuses), '?')) . ')';
            $params = array_merge($params, $dbStatuses);
        }
        if ($from !== '') {
            $where[] = 'o.cree_le >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $nextDate = (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
            $where[] = 'o.cree_le < ?';
            $params[] = $nextDate . ' 00:00:00';
        }
        if ($category !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM lignes_commande lc JOIN plats pc ON pc.id = lc.plat_id
                WHERE lc.commande_id = o.id AND pc.categorie_id = ?)';
            $params[] = (int) $category;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM commandes o JOIN clients c ON c.id = o.client_id WHERE ' . $whereSql,
            $params
        )->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $orderBy = [
            'date' => 'o.cree_le',
            'client' => 'LOWER(c.nom)',
            'status' => 'o.statut',
            'total' => 'o.total',
        ][$sort];
        $rows = $this->db->runQuery(
            'SELECT o.id, o.statut, o.mode_conso, o.total, o.cree_le,
                    c.nom AS client_nom, u.nom AS auteur_nom,
                    (SELECT COUNT(*) FROM lignes_commande li WHERE li.commande_id = o.id) AS lignes
             FROM commandes o
             JOIN clients c ON c.id = o.client_id
             LEFT JOIN users u ON u.id = o.user_id
             WHERE ' . $whereSql . '
             ORDER BY ' . $orderBy . ' ' . $direction . ', o.id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
        )->fetchAll(PDO::FETCH_ASSOC);
        $orders = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $row['status'] = $this->uiStatus((string) $row['statut']);
                $orders[] = $row;
            }
        }

        return [
            'orders' => $orders,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'search' => $search,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'category' => $category,
            'sort' => $sort,
            'direction' => strtolower($direction),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id, int $userId, bool $manager): ?array
    {
        $where = 'o.id = ? AND o.deleted_at IS NULL';
        $params = [$id];
        if (!$manager) {
            $where .= ' AND o.user_id = ?';
            $params[] = $userId;
        }
        $order = $this->db->runQuery(
            'SELECT o.id, o.client_id, o.user_id, o.statut, o.mode_conso, o.total, o.cree_le,
                    c.nom AS client_nom, u.nom AS auteur_nom
             FROM commandes o JOIN clients c ON c.id = o.client_id
             LEFT JOIN users u ON u.id = o.user_id
             WHERE ' . $where,
            $params
        )->fetch(PDO::FETCH_ASSOC);
        if (!is_array($order)) {
            return null;
        }
        $lines = $this->db->runQuery(
            'SELECT l.id, l.plat_id, l.quantite, l.prix_unitaire,
                    p.nom AS produit_nom, c.nom AS categorie_nom
             FROM lignes_commande l JOIN plats p ON p.id = l.plat_id
             JOIN categories c ON c.id = p.categorie_id
             WHERE l.commande_id = ? ORDER BY l.id',
            [$id]
        )->fetchAll(PDO::FETCH_ASSOC);
        $order['status'] = $this->uiStatus((string) $order['statut']);
        $order['lines'] = is_array($lines) ? $lines : [];
        return $order;
    }

    /**
     * @param array<int,array{product_id:int,quantity:int}> $items
     */
    public function create(int $userId, int $clientId, string $mode, array $items): int
    {
        $this->assertValidMode($mode);
        $this->validateItems($items);
        $this->db->beginTransaction();
        try {
            $this->assertActiveClient($clientId);
            $this->db->runQuery(
                'INSERT INTO commandes (client_id, user_id, statut, mode_conso, total)
                 VALUES (?, ?, ?, ?, 0)',
                [$clientId, $userId, 'en_attente', $mode]
            );
            $id = (int) $this->db->lastInsertId();
            $this->replaceLines($id, $items);
            $this->recalculateTotal($id);
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @param array<int,array{product_id:int,quantity:int}> $items
     */
    public function updateDraft(
        int $id,
        int $userId,
        bool $manager,
        int $clientId,
        string $mode,
        array $items
    ): void {
        $this->assertValidMode($mode);
        $this->validateItems($items);
        $this->db->beginTransaction();
        try {
            $order = $this->ownedDraft($id, $userId, $manager);
            if ($order === null) {
                throw new DomainException('Cette commande ne peut plus être modifiée.');
            }
            $this->assertActiveClient($clientId);
            $this->db->runQuery(
                'UPDATE commandes SET client_id = ?, mode_conso = ? WHERE id = ?',
                [$clientId, $mode, $id]
            );
            $this->db->runQuery('DELETE FROM lignes_commande WHERE commande_id = ?', [$id]);
            $this->replaceLines($id, $items);
            $this->recalculateTotal($id);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function transitionStatus(int $id, int $userId, bool $manager, string $target): void
    {
        if (!in_array($target, ['validated', 'delivered', 'cancelled'], true)) {
            throw new DomainException('Le statut demandé est invalide.');
        }
        $this->db->beginTransaction();
        try {
            $order = $this->findStatus($id, $userId, $manager);
            if ($order === null) {
                throw new DomainException('Cette commande est introuvable ou ne vous appartient pas.');
            }
            $current = $this->uiStatus((string) $order['statut']);
            if (($target === 'validated' && $current !== 'draft')
                || ($target === 'delivered' && $current !== 'validated')
                || ($target === 'cancelled' && !in_array($current, ['draft', 'validated'], true))) {
                throw new DomainException('Ce changement de statut n’est pas autorisé.');
            }
            if (!$manager && $target === 'delivered') {
                throw new DomainException('Seul le Gestionnaire peut marquer une commande comme livrée.');
            }
            if ($target === 'validated') {
                $this->reserveStock($id);
            } elseif ($target === 'cancelled' && $current === 'validated') {
                $this->restoreStock($id);
            }
            $statement = $this->db->runQuery(
                'UPDATE commandes SET statut = ? WHERE id = ? AND statut = ? AND deleted_at IS NULL',
                [$this->toDbStatus($target), $id, (string) $order['statut']]
            );
            if ($statement->rowCount() !== 1) {
                throw new DomainException('La commande a changé entre-temps. Rechargez la page.');
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function softDelete(int $id, int $userId, bool $manager): bool
    {
        $this->db->beginTransaction();
        try {
            $order = $this->findStatus($id, $userId, $manager);
            if ($order === null) {
                $this->db->rollBack();
                return false;
            }
            $status = $this->uiStatus((string) $order['statut']);
            if (!$manager && $status !== 'draft') {
                throw new DomainException('Seul un brouillon peut être supprimé par son auteur.');
            }
            if ($status === 'validated') {
                $this->restoreStock($id);
            }
            $statement = $this->db->runQuery(
                'UPDATE commandes SET statut = ?, deleted_at = ?
                 WHERE id = ? AND deleted_at IS NULL',
                ['annulee', date('Y-m-d H:i:s'), $id]
            );
            $this->db->commit();
            return $statement->rowCount() === 1;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function assertActiveClient(int $clientId): void
    {
        $active = (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM clients WHERE id = ? AND actif = 1 AND deleted_at IS NULL',
            [$clientId]
        )->fetchColumn();
        if ($active !== 1) {
            throw new DomainException('Choisissez un client actif.');
        }
    }

    private function assertValidMode(string $mode): void
    {
        if (!in_array($mode, ['sur_place', 'a_emporter', 'livraison'], true)) {
            throw new DomainException('Le mode de consommation choisi est invalide.');
        }
    }

    /** @param array<int,array{product_id:int,quantity:int}> $items */
    private function validateItems(array $items): void
    {
        if ($items === [] || count($items) > 30) {
            throw new DomainException('Une commande doit contenir de 1 à 30 lignes.');
        }
        foreach ($items as $item) {
            if ($item['product_id'] < 1 || $item['quantity'] < 1 || $item['quantity'] > 999) {
                throw new DomainException('Vérifiez les produits et les quantités.');
            }
        }
    }

    /** @param array<int,array{product_id:int,quantity:int}> $items */
    private function replaceLines(int $orderId, array $items): void
    {
        foreach ($items as $item) {
            $product = $this->db->runQuery(
                'SELECT prix FROM plats WHERE id = ? AND deleted_at IS NULL AND disponible = 1',
                [$item['product_id']]
            )->fetch(PDO::FETCH_ASSOC);
            if (!is_array($product)) {
                throw new DomainException('Un produit choisi n’est plus disponible.');
            }
            $this->db->runQuery(
                'INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
                 VALUES (?, ?, ?, ?)',
                [$orderId, $item['product_id'], $item['quantity'], (float) $product['prix']]
            );
        }
    }

    private function recalculateTotal(int $orderId): void
    {
        $this->db->runQuery(
            'UPDATE commandes
             SET total = COALESCE((
                 SELECT SUM(quantite * prix_unitaire)
                 FROM lignes_commande WHERE commande_id = ?
             ), 0)
             WHERE id = ?',
            [$orderId, $orderId]
        );
    }

    /** @return array<string,mixed>|null */
    private function ownedDraft(int $id, int $userId, bool $manager): ?array
    {
        $sql = "SELECT statut FROM commandes WHERE id = ? AND statut = 'en_attente' AND deleted_at IS NULL";
        $params = [$id];
        if (!$manager) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $row = $this->db->runQuery($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    private function findStatus(int $id, int $userId, bool $manager): ?array
    {
        $sql = 'SELECT statut FROM commandes WHERE id = ? AND deleted_at IS NULL';
        $params = [$id];
        if (!$manager) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $row = $this->db->runQuery($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function reserveStock(int $orderId): void
    {
        $lines = $this->db->runQuery(
            'SELECT plat_id, SUM(quantite) AS quantite
             FROM lignes_commande WHERE commande_id = ? GROUP BY plat_id',
            [$orderId]
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach (is_array($lines) ? $lines : [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $statement = $this->db->runQuery(
                'UPDATE plats SET stock = stock - ?
                 WHERE id = ? AND stock >= ? AND disponible = 1 AND deleted_at IS NULL',
                [(int) $line['quantite'], (int) $line['plat_id'], (int) $line['quantite']]
            );
            if ($statement->rowCount() !== 1) {
                throw new DomainException('Stock insuffisant pour valider cette commande.');
            }
        }
    }

    private function restoreStock(int $orderId): void
    {
        $this->db->runQuery(
            'UPDATE plats
             SET stock = stock + (
                 SELECT SUM(l.quantite) FROM lignes_commande l
                 WHERE l.commande_id = ? AND l.plat_id = plats.id
             )
             WHERE id IN (SELECT plat_id FROM lignes_commande WHERE commande_id = ?)',
            [$orderId, $orderId]
        );
    }

    /** @return array<int,string> */
    private function dbStatuses(string $status): array
    {
        return [
            'draft' => ['en_attente'],
            'validated' => ['en_preparation'],
            'delivered' => ['servie', 'payee'],
            'cancelled' => ['annulee'],
        ][$status];
    }

    private function uiStatus(string $status): string
    {
        return [
            'en_attente' => 'draft',
            'en_preparation' => 'validated',
            'servie' => 'delivered',
            'payee' => 'delivered',
            'annulee' => 'cancelled',
        ][$status] ?? 'draft';
    }

    private function toDbStatus(string $status): string
    {
        return [
            'validated' => 'en_preparation',
            'delivered' => 'servie',
            'cancelled' => 'annulee',
        ][$status];
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
