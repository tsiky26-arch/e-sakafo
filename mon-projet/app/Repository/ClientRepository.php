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
     * @return array{clients:array<int,array<string,mixed>>,total:int,page:int,pages:int}
     */
    public function paginateActive(int $page): array
    {
        $total = (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM clients WHERE actif = 1'
        )->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $rows = $this->db->runQuery(
            'SELECT id, nom, telephone, adresse, notes, cree_le
             FROM clients
             WHERE actif = 1
             ORDER BY nom COLLATE NOCASE, id
             LIMIT ? OFFSET ?',
            [self::PAGE_SIZE, $offset]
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
             WHERE id = ? AND actif = 1',
            [$id]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($client) ? $client : null;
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
            'UPDATE clients SET nom = ?, telephone = ?, adresse = ?, notes = ? WHERE id = ? AND actif = 1',
            [$data['nom'], $data['telephone'], $data['adresse'], $data['notes'], $id]
        );
    }

    public function softDelete(int $id): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE clients SET actif = 0 WHERE id = ? AND actif = 1',
            [$id]
        );

        return $statement->rowCount() === 1;
    }
}
