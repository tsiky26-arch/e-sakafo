PRAGMA foreign_keys = ON;

INSERT OR IGNORE INTO clients (nom, telephone, adresse, notes, actif) VALUES
('Rakoto Jean', '034 12 345 67', 'Analakely', 'Habitué du midi, préfère peu pimenté', 1),
('Rabe Nirina', '032 98 765 43', 'Behoririka', 'Commande souvent à emporter', 1),
('Andria Mialy', '033 45 678 90', 'Soarano', NULL, 1),
('Rasoa Toky', '038 11 223 34', 'Ambohijatovo', 'Client régulier formule déjeuner', 1),
('Randria Fetra', '034 55 667 78', 'Tsaralalàna', 'Ancien client inactif', 0);

INSERT OR IGNORE INTO plats (nom, categorie, categorie_id, prix, stock, disponible) VALUES
('Vary amin''anana + hena kisoa', 'plat', (SELECT id FROM categories WHERE code = 'plat'), 4500, 20, 1),
('Akoho sy voanio', 'plat', (SELECT id FROM categories WHERE code = 'plat'), 6000, 15, 1),
('Hen''omby ritra', 'plat', (SELECT id FROM categories WHERE code = 'plat'), 5500, 12, 1),
('Vary fotsy', 'accompagnement', (SELECT id FROM categories WHERE code = 'accompagnement'), 1000, 40, 1),
('Ranovola / Jus local', 'boisson', (SELECT id FROM categories WHERE code = 'boisson'), 1500, 30, 1);

INSERT INTO commandes (client_id, statut, mode_conso, total)
SELECT id, 'payee', 'sur_place', 6000
FROM clients
WHERE telephone = '034 12 345 67'
  AND NOT EXISTS (
      SELECT 1 FROM commandes c
      WHERE c.client_id = clients.id AND c.statut = 'payee'
  );

INSERT INTO commandes (client_id, statut, mode_conso, total)
SELECT id, 'servie', 'a_emporter', 4500
FROM clients
WHERE telephone = '032 98 765 43'
  AND NOT EXISTS (
      SELECT 1 FROM commandes c
      WHERE c.client_id = clients.id AND c.statut = 'servie'
  );

INSERT INTO commandes (client_id, statut, mode_conso, total)
SELECT id, 'en_preparation', 'sur_place', 7500
FROM clients
WHERE telephone = '033 45 678 90'
  AND NOT EXISTS (
      SELECT 1 FROM commandes c
      WHERE c.client_id = clients.id AND c.statut = 'en_preparation'
  );

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
SELECT c.id, p.id, 1, 4500
FROM commandes c
JOIN clients cl ON cl.id = c.client_id
JOIN plats p ON p.nom = 'Vary amin''anana + hena kisoa'
WHERE cl.telephone = '034 12 345 67'
  AND c.statut = 'payee'
  AND NOT EXISTS (
      SELECT 1 FROM lignes_commande l WHERE l.commande_id = c.id AND l.plat_id = p.id
  );

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
SELECT c.id, p.id, 1, 1500
FROM commandes c
JOIN clients cl ON cl.id = c.client_id
JOIN plats p ON p.nom = 'Ranovola / Jus local'
WHERE cl.telephone = '034 12 345 67'
  AND c.statut = 'payee'
  AND NOT EXISTS (
      SELECT 1 FROM lignes_commande l WHERE l.commande_id = c.id AND l.plat_id = p.id
  );

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
SELECT c.id, p.id, 1, 4500
FROM commandes c
JOIN clients cl ON cl.id = c.client_id
JOIN plats p ON p.nom = 'Vary amin''anana + hena kisoa'
WHERE cl.telephone = '032 98 765 43'
  AND c.statut = 'servie'
  AND NOT EXISTS (
      SELECT 1 FROM lignes_commande l WHERE l.commande_id = c.id AND l.plat_id = p.id
  );

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
SELECT c.id, p.id, 1, 6000
FROM commandes c
JOIN clients cl ON cl.id = c.client_id
JOIN plats p ON p.nom = 'Akoho sy voanio'
WHERE cl.telephone = '033 45 678 90'
  AND c.statut = 'en_preparation'
  AND NOT EXISTS (
      SELECT 1 FROM lignes_commande l WHERE l.commande_id = c.id AND l.plat_id = p.id
  );

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire)
SELECT c.id, p.id, 1, 1500
FROM commandes c
JOIN clients cl ON cl.id = c.client_id
JOIN plats p ON p.nom = 'Ranovola / Jus local'
WHERE cl.telephone = '033 45 678 90'
  AND c.statut = 'en_preparation'
  AND NOT EXISTS (
      SELECT 1 FROM lignes_commande l WHERE l.commande_id = c.id AND l.plat_id = p.id
  );
