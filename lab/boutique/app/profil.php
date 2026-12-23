<?php
require __DIR__ . '/inc/db.php';
$titre = 'Mon profil';
$client = client_connecte();
if (!$client) {
    header('Location: connexion.php');
    exit;
}
$fiche = $db->prepare('SELECT nom, adresse FROM clients WHERE id = ?');
$fiche->execute([(int) $client['id']]);
$moi = $fiche->fetch();
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Faille volontaire (accès horizontal) : la mise à jour utilise l'identifiant envoyé
    // dans le formulaire, sans vérifier qu'il s'agit bien du client connecté. En changeant
    // ce champ caché, un client modifie le nom, l'adresse ou le rôle d'un autre client.
    $id = (int) ($_POST['id'] ?? 0);
    $db->prepare('UPDATE clients SET nom = ?, adresse = ?, role = ? WHERE id = ?')
       ->execute([$_POST['nom'] ?? '', $_POST['adresse'] ?? '', $_POST['role'] ?? 'client', $id]);
    $message = 'Profil enregistré.';
    if ($id === (int) $client['id']) {
        $frais = $db->prepare('SELECT id, nom, email, role FROM clients WHERE id = ?');
        $frais->execute([$id]);
        $_SESSION['client'] = $frais->fetch();
        $client = client_connecte();
    }
}
require __DIR__ . '/inc/haut.php';
?>
<h1>Mon profil</h1>
<?php if ($message): ?><p class="info"><?= e($message) ?></p><?php endif; ?>
<form class="carte" method="post" action="profil.php">
  <input type="hidden" name="id" value="<?= (int) $client['id'] ?>">
  <label>Nom <input type="text" name="nom" value="<?= e($moi['nom']) ?>"></label>
  <label>Adresse <input type="text" name="adresse" value="<?= e($moi['adresse']) ?>"></label>
  <button>Enregistrer</button>
</form>
<?php require __DIR__ . '/inc/bas.php';
