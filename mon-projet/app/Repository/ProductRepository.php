<?php

declare(strict_types=1);

namespace App\Repository;

use flight\database\SimplePdo;
use PDO;
use PDOException;

final class ProductRepository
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
     * @return array{products:array<int,array<string,mixed>>,total:int,page:int,pages:int,search:string,category:string,sort:string,direction:string}
     */
    public function paginate(int $page, array $filters): array
    {
        $search = trim(substr($filters['search'] ?? '', 0, 100));
        $category = ctype_digit($filters['category'] ?? '') ? $filters['category'] : '';
        $sort = in_array($filters['sort'] ?? '', ['name', 'category', 'price', 'stock'], true)
            ? $filters['sort']
            : 'name';
        $direction = strtolower($filters['direction'] ?? '') === 'desc' ? 'DESC' : 'ASC';
        $where = ['p.deleted_at IS NULL'];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.nom LIKE ? OR c.nom LIKE ?)';
            $term = '%' . $search . '%';
            $params[] = $term;
            $params[] = $term;
        }
        if ($category !== '') {
            $where[] = 'p.categorie_id = ?';
            $params[] = (int) $category;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) $this->db->runQuery(
            'SELECT COUNT(*) FROM plats p JOIN categories c ON c.id = p.categorie_id WHERE ' . $whereSql,
            $params
        )->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $orderBy = [
            'name' => 'LOWER(p.nom)',
            'category' => 'LOWER(c.nom)',
            'price' => 'p.prix',
            'stock' => 'p.stock',
        ][$sort];
        $rows = $this->db->runQuery(
            'SELECT p.id, p.nom, p.prix, p.stock, p.disponible, p.cree_le,
                    c.id AS categorie_id, c.nom AS categorie_nom
             FROM plats p JOIN categories c ON c.id = p.categorie_id
             WHERE ' . $whereSql . '
             ORDER BY ' . $orderBy . ' ' . $direction . ', p.id
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'products' => $this->normalizeRows($rows),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'search' => $search,
            'category' => $category,
            'sort' => $sort,
            'direction' => strtolower($direction),
        ];
    }

    /** @return array<int,array{id:int,code:string,nom:string}> */
    public function categories(): array
    {
        $rows = $this->db->runQuery(
            'SELECT id, code, nom FROM categories WHERE actif = 1 ORDER BY LOWER(nom)'
        )->fetchAll(PDO::FETCH_ASSOC);
        $categories = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $categories[] = [
                    'id' => (int) $row['id'],
                    'code' => (string) $row['code'],
                    'nom' => (string) $row['nom'],
                ];
            }
        }

        return $categories;
    }

    /** @return array<int,array{id:int,nom:string,prix:float,stock:int}> */
    public function availableForOrder(): array
    {
        $rows = $this->db->runQuery(
            'SELECT id, nom, prix, stock FROM plats
             WHERE deleted_at IS NULL AND disponible = 1 ORDER BY LOWER(nom)'
        )->fetchAll(PDO::FETCH_ASSOC);
        $products = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $products[] = [
                    'id' => (int) $row['id'],
                    'nom' => (string) $row['nom'],
                    'prix' => (float) $row['prix'],
                    'stock' => (int) $row['stock'],
                ];
            }
        }
        return $products;
    }

    /** @return array<string,mixed>|null */
    public function findActive(int $id): ?array
    {
        $row = $this->db->runQuery(
            'SELECT p.id, p.nom, p.prix, p.stock, p.disponible, p.cree_le,
                    c.id AS categorie_id, c.nom AS categorie_nom, c.code AS categorie_code
             FROM plats p JOIN categories c ON c.id = p.categorie_id
             WHERE p.id = ? AND p.deleted_at IS NULL',
            [$id]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM plats WHERE nom = ?';
        $params = [$name];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return (int) $this->db->runQuery($sql, $params)->fetchColumn() > 0;
    }

    /**
     * @param array{nom:string,categorie_id:int,prix:float,stock:int,disponible:int} $data
     */
    public function create(array $data): int
    {
        $categoryCode = $this->categoryCode($data['categorie_id']);
        try {
            $this->db->runQuery(
                'INSERT INTO plats (nom, categorie, categorie_id, prix, stock, disponible)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$data['nom'], $categoryCode, $data['categorie_id'], $data['prix'], $data['stock'], $data['disponible']]
            );
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new \DomainException('Ce produit existe déjà ou sa catégorie est invalide.', 0, $exception);
            }
            throw $exception;
        }

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array{nom:string,categorie_id:int,prix:float,stock:int,disponible:int} $data
     */
    public function update(int $id, array $data): void
    {
        $this->db->runQuery(
            'UPDATE plats SET nom = ?, categorie = ?, categorie_id = ?, prix = ?, stock = ?, disponible = ?
             WHERE id = ? AND deleted_at IS NULL',
            [
                $data['nom'],
                $this->categoryCode($data['categorie_id']),
                $data['categorie_id'],
                $data['prix'],
                $data['stock'],
                $data['disponible'],
                $id,
            ]
        );
    }

    public function softDelete(int $id): bool
    {
        $statement = $this->db->runQuery(
            "UPDATE plats SET deleted_at = ?
             WHERE id = ? AND deleted_at IS NULL",
            [date('Y-m-d H:i:s'), $id]
        );
        return $statement->rowCount() === 1;
    }

    private function categoryCode(int $categoryId): string
    {
        $code = $this->db->runQuery(
            'SELECT code FROM categories WHERE id = ? AND actif = 1',
            [$categoryId]
        )->fetchColumn();
        if (!is_string($code)) {
            throw new \DomainException('La catégorie choisie est invalide.');
        }
        return $code;
    }

    /**
     * @param mixed $rows
     * @return array<int,array<string,mixed>>
     */
    private function normalizeRows($rows): array
    {
        $products = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $products[] = $row;
            }
        }
        return $products;
    }
}
