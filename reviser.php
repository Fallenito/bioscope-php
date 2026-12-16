<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

$utilisateur_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($utilisateur_id <= 0) {
    header('Location: compte.php?connexion_requise=1');
    exit;
}

$db = bioscope_connect_db();
$erreur_db = '';

if (!$db) {
    $erreur_db = 'La base de données n\'est pas encore initialisée. Lancez d\'abord install.php.';
}

if ($db && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revision_action'])) {
    $r_action = $_POST['revision_action'];
    $fiche_id = (int) ($_POST['fiche_id'] ?? 0);

    if ($r_action === 'modifier' && $fiche_id > 0) {
        $statut = $_POST['statut'] ?? 'À revoir';
        bioscope_modifier_revision_compte($db, $utilisateur_id, $fiche_id, $statut);
    } elseif ($r_action === 'supprimer' && $fiche_id > 0) {
        bioscope_supprimer_revision_compte($db, $utilisateur_id, $fiche_id);
    }

    mysqli_close($db);
    header('Location: reviser.php');
    exit;
}

$toutes_fiches = $db ? bioscope_get_fiches($db) : [];
$revisions_compte = $db ? bioscope_get_revisions_utilisateur($db, $utilisateur_id) : [];

$fiches_par_id = [];
foreach ($toutes_fiches as $tf) {
    $fiches_par_id[(int) $tf['id']] = $tf;
}

if ($db) {
    mysqli_close($db);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiches à réviser — BioScope</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="topbar">
        <div class="container nav-flex">
            <a href="index.php" class="logo">
                <img src="assets/logo.png" alt="Logo BioScope" class="logo-img">
                <span>BioScope</span>
            </a>
            <nav>
                <a href="index.php">Accueil</a>
                <a href="explorer.php">Explorer</a>
                <a href="reviser.php" class="active">Fiches à réviser (<?= count($revisions_compte) ?>)</a>
                <a href="quiz.php">Mini-Quiz</a>
                <a href="compte.php">Mon compte (<?= e($_SESSION['pseudo']) ?>)</a>
                <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                    <a href="admin.php">Administration</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <section class="hero">
            <h1>Fiches à réviser</h1>
            <p>Liste personnelle associée au compte <strong><?= e($_SESSION['pseudo']) ?></strong> et enregistrée en base de données.</p>
        </section>

        <?php if ($erreur_db !== ''): ?>
            <div class="alert alert-error">
                <?= e($erreur_db) ?> — <a href="install.php">Exécuter install.php</a>
            </div>
        <?php endif; ?>

        <section id="revision" class="card">
            <h2>Ma liste de révision</h2>

            <?php if (empty($revisions_compte)): ?>
                <p>Aucune fiche dans la liste de ce compte pour le moment.</p>
                <a href="explorer.php" class="btn btn-primary">Parcourir les fiches à explorer</a>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Fiche</th>
                            <th>Taille</th>
                            <th>Échelle</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revisions_compte as $fid => $statut): ?>
                            <?php if (isset($fiches_par_id[$fid])): ?>
                                <?php $f_rev = $fiches_par_id[$fid]; ?>
                                <tr>
                                    <td>
                                        <a href="explorer.php#fiche-<?= (int) $fid ?>" class="fiche-link">
                                            <?= e($f_rev['titre']) ?>
                                        </a>
                                    </td>
                                    <td><?= e($f_rev['taille']) ?></td>
                                    <td><?= e($f_rev['echelle']) ?></td>
                                    <td>
                                        <form method="post" action="reviser.php" class="inline-form">
                                            <input type="hidden" name="revision_action" value="modifier">
                                            <input type="hidden" name="fiche_id" value="<?= (int) $fid ?>">
                                            <select name="statut">
                                                <option value="À revoir" <?= $statut === 'À revoir' ? 'selected' : '' ?>>À revoir</option>
                                                <option value="Ok" <?= $statut === 'Ok' ? 'selected' : '' ?>>Ok</option>
                                            </select>
                                            <button type="submit" class="btn btn-secondary">Mettre à jour</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="post" action="reviser.php">
                                            <input type="hidden" name="revision_action" value="supprimer">
                                            <input type="hidden" name="fiche_id" value="<?= (int) $fid ?>">
                                            <button type="submit" class="btn btn-danger">Retirer</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>