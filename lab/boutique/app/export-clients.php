<?php
require __DIR__ . '/inc/db.php';
// Correction : page d'export réservée au gérant (avant, elle n'était protégée par rien).
exiger_admin();
header('Content-Type: application/json; charset=utf-8');
$clients = $db->query('SELECT id, nom, email, adresse, role FROM clients ORDER BY id')->fetchAll();
echo json_encode(['clients' => $clients], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
