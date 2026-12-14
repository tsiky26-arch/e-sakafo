PRAGMA foreign_keys = ON;

-- Les inscriptions publiques créent uniquement des comptes utilisateur.
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (length(nom) BETWEEN 2 AND 100),
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'utilisateur'
        CHECK (role IN ('utilisateur', 'gestionnaire', 'administrateur')),
    failed_attempts INTEGER NOT NULL DEFAULT 0 CHECK (failed_attempts >= 0),
    locked_until TEXT,
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Table des clients (utilisée dès l'étape 6)
CREATE TABLE IF NOT EXISTS clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (length(nom) BETWEEN 2 AND 120),
    telephone TEXT UNIQUE,
    adresse TEXT,
    notes TEXT,
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    deleted_at TEXT,
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    nom TEXT NOT NULL UNIQUE,
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1))
);

INSERT OR IGNORE INTO categories (code, nom) VALUES
    ('plat', 'Plat'),
    ('accompagnement', 'Accompagnement'),
    ('boisson', 'Boisson'),
    ('menu', 'Menu');

-- Table des plats / formules de la gargote
CREATE TABLE IF NOT EXISTS plats (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL UNIQUE,
    categorie TEXT NOT NULL DEFAULT 'plat' CHECK (categorie IN ('plat', 'accompagnement', 'boisson', 'menu')),
    categorie_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    prix REAL NOT NULL CHECK (prix >= 0),
    stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
    disponible INTEGER NOT NULL DEFAULT 1 CHECK (disponible IN (0, 1)),
    deleted_at TEXT,
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Table des commandes
CREATE TABLE IF NOT EXISTS commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    statut TEXT NOT NULL DEFAULT 'en_attente' CHECK (statut IN ('en_attente', 'en_preparation', 'servie', 'payee', 'annulee')),
    mode_conso TEXT NOT NULL DEFAULT 'sur_place' CHECK (mode_conso IN ('sur_place', 'a_emporter', 'livraison')),
    total REAL NOT NULL DEFAULT 0 CHECK (total >= 0),
    user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    deleted_at TEXT,
    cree_le TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT
);

-- Détail des plats par commande
CREATE TABLE IF NOT EXISTS lignes_commande (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL,
    plat_id INTEGER NOT NULL,
    quantite INTEGER NOT NULL CHECK (quantite > 0),
    prix_unitaire REAL NOT NULL CHECK (prix_unitaire >= 0),
    FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (plat_id) REFERENCES plats(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_clients_nom ON clients(nom);
CREATE INDEX IF NOT EXISTS idx_clients_actif_nom ON clients(actif, nom);
CREATE INDEX IF NOT EXISTS idx_commandes_client_id ON commandes(client_id);
CREATE INDEX IF NOT EXISTS idx_commandes_statut ON commandes(statut);
CREATE INDEX IF NOT EXISTS idx_plats_category_active ON plats(categorie_id, deleted_at, nom);
CREATE INDEX IF NOT EXISTS idx_commandes_owner_date ON commandes(user_id, cree_le);
CREATE INDEX IF NOT EXISTS idx_commandes_active_status_date ON commandes(deleted_at, statut, cree_le);
CREATE INDEX IF NOT EXISTS idx_clients_deleted_nom ON clients(deleted_at, nom);