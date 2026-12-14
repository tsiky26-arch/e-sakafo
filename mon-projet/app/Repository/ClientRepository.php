<?php

declare(strict_types=1);

namespace App\Repository;

use flight\database\SimplePdo;
use PDO;

final class ClientRepository
{
    private const PAGE_SIZE = 10;

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,string> $filters
     * @return array{clients:array<int,array<string,mixed>>,total:int,page:int,pages:int,search:string,sort:string,direction:string}
     */
    public function paginateActive(int $page, array $filters = []): array
    {
        $search = trim(substr($filters['search'] ?? '', 0, 100));
        $sort = in_array($filters['sort'] ?? '', ['name', 'created'], true)
            ? $filters['sort']
            : 'name';
        $direction = strtolower($filters['direction'] ?? '') === 'desc' ? 'DESC' : 'ASC';
        $where = 'deleted_at IS NULL AND actif = 1';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (nom LIKE ? OR telephone LIKE ? OR adresse LIKE ?)';
            $term = '%' . $search . '%';
            $params = [$term, $term, $term];
        }

        $total = (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM clients WHERE ' . $where,
            $params
        )->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $orderBy = $sort === 'created' ? 'cree_le' : 'LOWER(nom)';
        $rows = $this->db->runQuery(
            'SELECT id, nom, telephone, adresse, notes, cree_le
             FROM clients
             WHERE ' . $where . '
             ORDER BY ' . $orderBy . ' ' . $direction . ', id
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, $offset])
        )->fetchAll(PDO::FETCH_ASSOC);

        $clients = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $clients[] = $row;
            }
        }

        return [
            'clients' => $clients,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'search' => $search,
            'sort' => $sort,
            'direction' => strtolower($direction),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findActive(int $id): ?array
    {
        $client = $this->db->runQuery(
            'SELECT id, nom, telephone, adresse, notes, cree_le
             FROM clients
             WHERE id = ? AND actif = 1 AND deleted_at IS NULL',
            [$id]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($client) ? $client : null;
    }

    /** @return array<int,array{id:int,nom:string}> */
    public function activeOptions(): array
    {
        $rows = $this->db->runQuery(
            'SELECT id, nom FROM clients
             WHERE actif = 1 AND deleted_at IS NULL
             ORDER BY LOWER(nom)'
        )->fetchAll(PDO::FETCH_ASSOC);
        $clients = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $clients[] = ['id' => (int) $row['id'], 'nom' => (string) $row['nom']];
            }
        }
        return $clients;
    }

    public function phoneExists(string $phone, ?int $exceptId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM clients WHERE telephone = ?';
        $params = [$phone];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (int) $this->db->runQuery($sql, $params)->fetchColumn() > 0;
    }

    /**
     * @param array{nom:string,telephone:?string,adresse:?string,notes:?string} $data
     */
    public function create(array $data): int
    {
        $this->db->runQuery(
            'INSERT INTO clients (nom, telephone, adresse, notes) VALUES (?, ?, ?, ?)',
            [$data['nom'], $data['telephone'], $data['adresse'], $data['notes']]
        );

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array{nom:string,telephone:?string,adresse:?string,notes:?string} $data
     */
    public function update(int $id, array $data): void
    {
        $this->db->runQuery(
            'UPDATE clients SET nom = ?, telephone = ?, adresse = ?, notes = ? WHERE id = ? AND actif = 1 AND deleted_at IS NULL',
            [$data['nom'], $data['telephone'], $data['adresse'], $data['notes'], $id]
        );
    }

    public function softDelete(int $id): bool
    {
        $statement = $this->db->runQuery(
            "UPDATE clients SET actif = 0, deleted_at = ?
             WHERE id = ? AND actif = 1 AND deleted_at IS NULL",
            [date('Y-m-d H:i:s'), $id]
        );

        return $statement->rowCount() === 1;
    }
}
