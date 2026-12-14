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

ALTER TABLE plats ADD COLUMN categorie_id INTEGER REFERENCES categories(id);
ALTER TABLE plats ADD COLUMN stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0);
ALTER TABLE plats ADD COLUMN deleted_at TEXT;

UPDATE plats
SET categorie_id = (SELECT id FROM categories WHERE categories.code = plats.categorie)
WHERE categorie_id IS NULL;

ALTER TABLE commandes ADD COLUMN user_id INTEGER REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE commandes ADD COLUMN deleted_at TEXT;
ALTER TABLE clients ADD COLUMN deleted_at TEXT;

CREATE INDEX IF NOT EXISTS idx_plats_category_active ON plats(categorie_id, deleted_at, nom);
CREATE INDEX IF NOT EXISTS idx_commandes_owner_date ON commandes(user_id, cree_le);
CREATE INDEX IF NOT EXISTS idx_commandes_active_status_date ON commandes(deleted_at, statut, cree_le);
CREATE INDEX IF NOT EXISTS idx_clients_deleted_nom ON clients(deleted_at, nom);
