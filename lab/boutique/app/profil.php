<?php
require __DIR__ . '/inc/db.php';
$titre = 'Mon profil';
$client = client_connecte();
if (!$client) {
    header('Location: connexion.php');
    exit;
}
// Correction : on agit UNIQUEMENT sur le client connecté (identifiant pris dans la session),
// jamais sur l'identifiant envoyé par le formulaire. Le rôle n'est pas modifiable ici. Jeton anti-CSRF exigé.
$id = (int) $client['id'];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valide()) {
        $message = 'Session expirée, merci de réessayer.';
    } else {
        $db->prepare('UPDATE clients SET nom = ?, adresse = ? WHERE id = ?')
           ->execute([$_POST['nom'] ?? '', $_POST['adresse'] ?? '', $id]);
        $message = 'Profil enregistré.';
    }
}
$fiche = $db->prepare('SELECT nom, adresse FROM clients WHERE id = ?');
$fiche->execute([$id]);
$moi = $fiche->fetch();
require __DIR__ . '/inc/haut.php';
?>
<h1>Mon profil</h1>
<?php if ($message): ?><p class="info"><?= e($message) ?></p><?php endif; ?>
<form class="carte" method="post" action="profil.php">
  <?= champ_csrf() ?>
  <label>Nom <input type="text" name="nom" value="<?= e($moi['nom']) ?>"></label>
  <label>Adresse <input type="text" name="adresse" value="<?= e($moi['adresse']) ?>"></label>
  <button>Enregistrer</button>
</form>
<?php require __DIR__ . '/inc/bas.php';
