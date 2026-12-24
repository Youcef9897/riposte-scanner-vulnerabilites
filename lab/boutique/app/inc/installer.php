<?php
// Crée (ou remet à zéro) les tables et les données fictives. À lancer en ligne de commande uniquement :
//   php inc/installer.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Interdit');
}

$config = require __DIR__ . '/../config.php';
$db = new PDO($config['dsn'], $config['utilisateur'] ?? null, $config['mot_de_passe'] ?? null,
              [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sqlite = str_starts_with($config['dsn'], 'sqlite:');
$cle = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
$moteur = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

foreach (['commandes', 'produits', 'clients'] as $table) {
    $db->exec("DROP TABLE IF EXISTS $table");
}
$db->exec("CREATE TABLE clients (id $cle, nom VARCHAR(80) NOT NULL, email VARCHAR(120) NOT NULL UNIQUE,
           mot_de_passe VARCHAR(255) NOT NULL, adresse VARCHAR(200) NOT NULL,
           role VARCHAR(10) NOT NULL DEFAULT 'client')$moteur");
$db->exec("CREATE TABLE produits (id $cle, nom VARCHAR(120) NOT NULL, description VARCHAR(255) NOT NULL,
           prix DECIMAL(8,2) NOT NULL, categorie VARCHAR(40) NOT NULL)$moteur");
$db->exec("CREATE TABLE commandes (id $cle, client_id INT NOT NULL, total DECIMAL(10,2) NOT NULL,
           detail TEXT NOT NULL, date_commande VARCHAR(19) NOT NULL,
           statut VARCHAR(20) NOT NULL DEFAULT 'En préparation')$moteur");

// Mots de passe hachés avec password_hash (bcrypt + sel) : jamais stockés en clair ni en MD5.
$clients = [
    ['Alice Martin', 'alice@netstock.lab', 'mDXDM9kKYTUjCUi', '12 rue Fictive, 75000 Paris', 'client'],
    ['Bob Durand', 'bob@netstock.lab', 'bob2027', '8 avenue Imaginaire, 69000 Lyon', 'client'],
    ['Chloé Petit', 'chloe@netstock.lab', 'chloe2027', '3 place Inventée, 33000 Bordeaux', 'client'],
    ['Gérant NetStock', 'admin@netstock.lab', 'Gerant-Lab-4821', '1 quai du Lab, 75000 Paris', 'admin'],
];
$ajout = $db->prepare('INSERT INTO clients (nom, email, mot_de_passe, adresse, role) VALUES (?, ?, ?, ?, ?)');
foreach ($clients as [$nom, $email, $mdp, $adresse, $role]) {
    $ajout->execute([$nom, $email, password_hash($mdp, PASSWORD_DEFAULT), $adresse, $role]);
}

$produits = [
    ['Câble réseau RJ45 Cat 6, 3 m', 'Câble droit blindé, connecteurs plaqués or.', 6.90, 'Câblage'],
    ['Switch 8 ports Gigabit', 'Switch non administrable, boîtier métal.', 29.90, 'Réseau'],
    ['Carte réseau PCIe 2,5 Gb/s', 'Carte RJ45 pour poste fixe.', 24.90, 'Réseau'],
    ['Point d\'accès Wi-Fi 6', 'Point d\'accès plafonnier, alimentation PoE.', 89.90, 'Réseau'],
    ['Clavier AZERTY filaire', 'Clavier USB avec pavé numérique.', 49.90, 'Poste de travail'],
    ['Disque SSD 1 To', 'SSD M.2 NVMe, format 2280.', 79.90, 'Stockage'],
];
$ajout = $db->prepare('INSERT INTO produits (nom, description, prix, categorie) VALUES (?, ?, ?, ?)');
foreach ($produits as $p) {
    $ajout->execute($p);
}

$commandes = [
    [2, 59.80, '2 × Switch 8 ports Gigabit', '2026-11-02 10:14:00', 'Livrée'],
    [2, 13.80, '2 × Câble réseau RJ45 Cat 6, 3 m', '2026-11-09 18:40:00', 'Expédiée'],
    [1, 89.90, '1 × Point d\'accès Wi-Fi 6', '2026-11-12 09:05:00', 'En préparation'],
    [3, 79.90, '1 × Disque SSD 1 To', '2026-11-20 14:22:00', 'En préparation'],
];
$ajout = $db->prepare('INSERT INTO commandes (client_id, total, detail, date_commande, statut) VALUES (?, ?, ?, ?, ?)');
foreach ($commandes as $c) {
    $ajout->execute($c);
}
echo "Base NetStock Lab prête : 3 clients, 1 gérant, 6 produits, 4 commandes.\n";
