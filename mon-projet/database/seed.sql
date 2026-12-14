PRAGMA foreign_keys = ON;

INSERT INTO clients (nom, telephone, adresse, notes, actif) VALUES
('Rakoto Jean', '034 12 345 67', 'Analakely', 'Habitué du midi, préfère peu pimenté', 1),
('Rabe Nirina', '032 98 765 43', 'Behoririka', 'Commande souvent à emporter', 1),
('Andria Mialy', '033 45 678 90', 'Soarano', NULL, 1),
('Rasoa Toky', '038 11 223 34', 'Ambohijatovo', 'Client régulier formule déjeuner', 1),
('Randria Fetra', '034 55 667 78', 'Tsaralalàna', 'Ancien client inactif', 0);

INSERT INTO plats (nom, categorie, prix, disponible) VALUES
('Vary amin''anana + hena kisoa', 'plat', 4500, 1),
('Akoho sy voanio', 'plat', 6000, 1),
('Hen''omby ritra', 'plat', 5500, 1),
('Vary fotsy', 'accompagnement', 1000, 1),
('Ranovola / Jus local', 'boisson', 1500, 1);

INSERT INTO commandes (client_id, statut, mode_conso, total) VALUES
(1, 'payee', 'sur_place', 6000),
(2, 'servie', 'a_emporter', 4500),
(3, 'en_preparation', 'sur_place', 7500);

INSERT INTO lignes_commande (commande_id, plat_id, quantite, prix_unitaire) VALUES
(1, 1, 1, 4500),
(1, 5, 1, 1500),
(2, 1, 1, 4500),
(3, 2, 1, 6000),
(3, 5, 1, 1500);