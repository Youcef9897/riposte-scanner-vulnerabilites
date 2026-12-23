<?php
require __DIR__ . '/inc/db.php';
$titre = 'Clients';
// Faille volontaire (contrôle d'accès manquant) : la page vérifie seulement que l'utilisateur
// est connecté, pas qu'il est gérant. Tout client voit la liste complète des clients.
if (!client_connecte()) {
    header('Location: connexion.php');
    exit;
}
$clients = $db->query('SELECT id, nom, email, adresse, role FROM clients ORDER BY id')->fetchAll();
require __DIR__ . '/inc/haut.php';
?>
<h1>Clients</h1>
<?php require __DIR__ . '/inc/gestion-menu.php'; ?>
<table>
  <tr><th>N°</th><th>Nom</th><th>E-mail</th><th>Adresse</th><th>Rôle</th></tr>
  <?php foreach ($clients as $c): ?>
  <tr>
    <td><?= (int) $c['id'] ?></td>
    <td><?= e($c['nom']) ?></td>
    <td><?= e($c['email']) ?></td>
    <td><?= e($c['adresse']) ?></td>
    <td><?= e($c['role']) ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php require __DIR__ . '/inc/bas.php';
