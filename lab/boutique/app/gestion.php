<?php
require __DIR__ . '/inc/db.php';
$titre = 'Gestion';
if (!client_connecte()) {
    header('Location: connexion.php');
    exit;
}
// Faille volontaire (élévation de privilèges) : le rôle est lu dans le cookie « role »,
// que n'importe quel client peut passer de « client » à « admin » dans son navigateur.
if (($_COOKIE['role'] ?? '') !== 'admin') {
    http_response_code(403);
    require __DIR__ . '/inc/haut.php';
    echo '<h1>Accès refusé</h1><p>Cet espace est réservé au gérant.</p>';
    require __DIR__ . '/inc/bas.php';
    exit;
}
$stats = $db->query("SELECT
    (SELECT COUNT(*) FROM commandes) AS commandes,
    (SELECT COALESCE(SUM(total), 0) FROM commandes WHERE statut <> 'Annulée') AS chiffre,
    (SELECT COUNT(*) FROM clients WHERE role = 'client') AS clients,
    (SELECT COUNT(*) FROM commandes WHERE statut = 'En préparation') AS a_preparer")->fetch();
require __DIR__ . '/inc/haut.php';
?>
<h1>Gestion de la boutique</h1>
<?php require __DIR__ . '/inc/gestion-menu.php'; ?>
<div class="atouts">
  <div class="carte"><h2><?= (int) $stats['commandes'] ?></h2><p>commandes</p></div>
  <div class="carte"><h2><?= euros((float) $stats['chiffre']) ?></h2><p>chiffre d'affaires</p></div>
  <div class="carte"><h2><?= (int) $stats['clients'] ?></h2><p>clients</p></div>
  <div class="carte"><h2><?= (int) $stats['a_preparer'] ?></h2><p>commandes à préparer</p></div>
</div>
<?php require __DIR__ . '/inc/bas.php';
