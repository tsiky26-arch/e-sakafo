CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    nom VARCHAR(80) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_code (code),
    UNIQUE KEY uq_categories_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO categories (code, nom) VALUES
    ('plat', 'Plat'),
    ('accompagnement', 'Accompagnement'),
    ('boisson', 'Boisson'),
    ('menu', 'Menu');

ALTER TABLE plats
    ADD COLUMN categorie_id INT UNSIGNED NULL,
    ADD COLUMN stock INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN deleted_at DATETIME NULL;

UPDATE plats
JOIN categories ON categories.code = plats.categorie
SET plats.categorie_id = categories.id;

ALTER TABLE plats
    ADD CONSTRAINT fk_plats_category FOREIGN KEY (categorie_id) REFERENCES categories(id) ON DELETE RESTRICT,
    ADD KEY idx_plats_category_active (categorie_id, deleted_at, nom);

ALTER TABLE commandes
    ADD COLUMN user_id INT UNSIGNED NULL,
    ADD COLUMN deleted_at DATETIME NULL,
    ADD KEY idx_commandes_owner_date (user_id, cree_le),
    ADD KEY idx_commandes_active_status_date (deleted_at, statut, cree_le),
    ADD CONSTRAINT fk_commandes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE clients
    ADD COLUMN deleted_at DATETIME NULL,
    ADD KEY idx_clients_deleted_nom (deleted_at, nom);
