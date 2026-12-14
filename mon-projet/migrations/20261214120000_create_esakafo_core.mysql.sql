CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('utilisateur', 'gestionnaire', 'administrateur') NOT NULL DEFAULT 'utilisateur',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clients (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(120) NOT NULL,
    telephone VARCHAR(30) NULL,
    adresse VARCHAR(255) NULL,
    notes TEXT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_clients_telephone (telephone),
    KEY idx_clients_actif_nom (actif, nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS plats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(255) NOT NULL,
    categorie ENUM('plat', 'accompagnement', 'boisson', 'menu') NOT NULL DEFAULT 'plat',
    prix DECIMAL(12,2) NOT NULL CHECK (prix >= 0),
    disponible TINYINT(1) NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_plats_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS commandes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id INT UNSIGNED NOT NULL,
    statut ENUM('en_attente', 'en_preparation', 'servie', 'payee', 'annulee') NOT NULL DEFAULT 'en_attente',
    mode_conso ENUM('sur_place', 'a_emporter', 'livraison') NOT NULL DEFAULT 'sur_place',
    total DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (total >= 0),
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_commandes_client_id (client_id),
    KEY idx_commandes_statut (statut),
    CONSTRAINT fk_commandes_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lignes_commande (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    commande_id INT UNSIGNED NOT NULL,
    plat_id INT UNSIGNED NOT NULL,
    quantite INT UNSIGNED NOT NULL CHECK (quantite > 0),
    prix_unitaire DECIMAL(12,2) NOT NULL CHECK (prix_unitaire >= 0),
    PRIMARY KEY (id),
    KEY idx_lignes_commande_commande (commande_id),
    KEY idx_lignes_commande_plat (plat_id),
    CONSTRAINT fk_lignes_commande_commande FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
    CONSTRAINT fk_lignes_commande_plat FOREIGN KEY (plat_id) REFERENCES plats(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO clients (nom, telephone, adresse, notes) VALUES
('Rakoto Jean', '034 12 345 67', 'Analakely', 'Habitué du midi, préfère peu pimenté'),
('Rabe Nirina', '032 98 765 43', 'Behoririka', 'Commande souvent à emporter'),
('Andria Mialy', '033 45 678 90', 'Soarano', NULL);
