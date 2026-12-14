PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (length(nom) BETWEEN 2 AND 100),
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'utilisateur'
        CHECK (role IN ('utilisateur', 'gestionnaire', 'administrateur')),
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (length(nom) BETWEEN 2 AND 120),
    telephone TEXT UNIQUE,
    adresse TEXT,
    notes TEXT,
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS plats (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL UNIQUE,
    categorie TEXT NOT NULL DEFAULT 'plat'
        CHECK (categorie IN ('plat', 'accompagnement', 'boisson', 'menu')),
    prix REAL NOT NULL CHECK (prix >= 0),
    disponible INTEGER NOT NULL DEFAULT 1 CHECK (disponible IN (0, 1)),
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    statut TEXT NOT NULL DEFAULT 'en_attente'
        CHECK (statut IN ('en_attente', 'en_preparation', 'servie', 'payee', 'annulee')),
    mode_conso TEXT NOT NULL DEFAULT 'sur_place'
        CHECK (mode_conso IN ('sur_place', 'a_emporter', 'livraison')),
    total REAL NOT NULL DEFAULT 0 CHECK (total >= 0),
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS lignes_commande (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL,
    plat_id INTEGER NOT NULL,
    quantite INTEGER NOT NULL CHECK (quantite > 0),
    prix_unitaire REAL NOT NULL CHECK (prix_unitaire >= 0),
    FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (plat_id) REFERENCES plats(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_clients_actif_nom ON clients(actif, nom);
CREATE INDEX IF NOT EXISTS idx_commandes_client_id ON commandes(client_id);
CREATE INDEX IF NOT EXISTS idx_commandes_statut ON commandes(statut);

INSERT INTO clients (nom, telephone, adresse, notes)
SELECT 'Rakoto Jean', '034 12 345 67', 'Analakely', 'Habitué du midi, préfère peu pimenté'
WHERE NOT EXISTS (SELECT 1 FROM clients WHERE telephone = '034 12 345 67');

INSERT INTO clients (nom, telephone, adresse, notes)
SELECT 'Rabe Nirina', '032 98 765 43', 'Behoririka', 'Commande souvent à emporter'
WHERE NOT EXISTS (SELECT 1 FROM clients WHERE telephone = '032 98 765 43');

INSERT INTO clients (nom, telephone, adresse)
SELECT 'Andria Mialy', '033 45 678 90', 'Soarano'
WHERE NOT EXISTS (SELECT 1 FROM clients WHERE telephone = '033 45 678 90');
