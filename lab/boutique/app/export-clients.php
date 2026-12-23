<?php
// Faille volontaire (page de gestion cachée) : cette page d'export n'est listée nulle part
// dans le menu, mais elle est accessible par son adresse directe, SANS aucune vérification
// de connexion ni de rôle. Elle révèle tous les clients, leurs e-mails et leurs adresses.
require __DIR__ . '/inc/db.php';
header('Content-Type: application/json; charset=utf-8');
$clients = $db->query('SELECT id, nom, email, adresse, role FROM clients ORDER BY id')->fetchAll();
echo json_encode(['clients' => $clients], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
