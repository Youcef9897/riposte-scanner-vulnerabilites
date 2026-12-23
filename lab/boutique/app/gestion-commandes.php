<?php
require __DIR__ . '/inc/db.php';
$titre = 'Gestion des commandes';
$message = '';

// Faille volontaire (fonction d'administration non protégée) : le changement de statut est traité
// avant toute vérification du rôle. Un client connecté peut envoyer ce formulaire lui-même.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && client_connecte()) {
    $statut = $_POST['statut'] ?? '';
    if (in_array($statut, STATUTS, true)) {
        $db->prepare('UPDATE commandes SET statut = ? WHERE id = ?')->execute([$statut, (int) ($_POST['id'] ?? 0)]);
        $message = 'Statut de la commande n° ' . (int) ($_POST['id'] ?? 0) . ' mis à jour : ' . $statut . '.';
    }
}

if (!est_admin()) {
    http_response_code(403);
    require __DIR__ . '/inc/haut.php';
    echo $message ? '<p class="info">' . e($message) . '</p>' : '';
    echo '<h1>Accès refusé</h1><p>Cet espace est réservé au gérant.</p>';
    require __DIR__ . '/inc/bas.php';
    exit;
}
$commandes = $db->query('SELECT c.id, c.total, c.detail, c.date_commande, c.statut, cl.nom
                         FROM commandes c JOIN clients cl ON cl.id = c.client_id ORDER BY c.id DESC')->fetchAll();
require __DIR__ . '/inc/haut.php';
?>
<h1>Commandes</h1>
<?php require __DIR__ . '/inc/gestion-menu.php'; ?>
<?php if ($message): ?><p class="info"><?= e($message) ?></p><?php endif; ?>
<table>
  <tr><th>N°</th><th>Client</th><th>Contenu</th><th>Total</th><th>Date</th><th>Statut</th></tr>
  <?php foreach ($commandes as $c): ?>
  <tr>
    <td><?= (int) $c['id'] ?></td>
    <td><?= e($c['nom']) ?></td>
    <td><?= e($c['detail']) ?></td>
    <td><?= euros((float) $c['total']) ?></td>
    <td><?= e($c['date_commande']) ?></td>
    <td>
      <form method="post" action="gestion-commandes.php" class="statut">
        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <select name="statut">
          <?php foreach (STATUTS as $s): ?>
            <option<?= $s === $c['statut'] ? ' selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
        <button>Enregistrer</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php require __DIR__ . '/inc/bas.php';
