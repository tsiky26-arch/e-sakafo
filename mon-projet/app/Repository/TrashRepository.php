<?php

declare(strict_types=1);

namespace App\Repository;

use DomainException;
use flight\database\SimplePdo;
use PDO;

final class TrashRepository
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return array{clients:array<int,array<string,mixed>>,products:array<int,array<string,mixed>>,orders:array<int,array<string,mixed>>} */
    public function all(): array
    {
        $clients = $this->db->runQuery(
            'SELECT id, nom, deleted_at FROM clients WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
        $products = $this->db->runQuery(
            'SELECT p.id, p.nom, c.nom AS categorie_nom, p.deleted_at
             FROM plats p JOIN categories c ON c.id = p.categorie_id
             WHERE p.deleted_at IS NOT NULL ORDER BY p.deleted_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
        $orders = $this->db->runQuery(
            'SELECT o.id, c.nom AS client_nom, o.total, o.deleted_at
             FROM commandes o JOIN clients c ON c.id = o.client_id
             WHERE o.deleted_at IS NOT NULL ORDER BY o.deleted_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'clients' => is_array($clients) ? $clients : [],
            'products' => is_array($products) ? $products : [],
            'orders' => is_array($orders) ? $orders : [],
        ];
    }

    public function permanentlyDelete(string $type, int $id): void
    {
        if ($id < 1) {
            throw new DomainException('Élément introuvable.');
        }
        if ($type === 'clients') {
            $references = (int) $this->db->runQuery(
                'SELECT COUNT(*) FROM commandes WHERE client_id = ?',
                [$id]
            )->fetchColumn();
            if ($references > 0) {
                throw new DomainException('Ce client est conservé car des commandes y font référence.');
            }
            $statement = $this->db->runQuery(
                'DELETE FROM clients WHERE id = ? AND deleted_at IS NOT NULL',
                [$id]
            );
        } elseif ($type === 'produits') {
            $references = (int) $this->db->runQuery(
                'SELECT COUNT(*) FROM lignes_commande WHERE plat_id = ?',
                [$id]
            )->fetchColumn();
            if ($references > 0) {
                throw new DomainException('Ce produit est conservé car des lignes de commande y font référence.');
            }
            $statement = $this->db->runQuery(
                'DELETE FROM plats WHERE id = ? AND deleted_at IS NOT NULL',
                [$id]
            );
        } elseif ($type === 'commandes') {
            $statement = $this->db->runQuery(
                'DELETE FROM commandes WHERE id = ? AND deleted_at IS NOT NULL',
                [$id]
            );
        } else {
            throw new DomainException('Type d’élément invalide.');
        }
        if ($statement->rowCount() !== 1) {
            throw new DomainException('L’élément est introuvable ou n’est pas archivé.');
        }
    }
}
