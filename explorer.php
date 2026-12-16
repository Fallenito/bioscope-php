<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

$db = bioscope_connect_db();
$erreur_db = '';

if (!$db) {
    $erreur_db = 'La base de données n\'est pas encore initialisée. Lancez d\'abord install.php.';
}

$utilisateur_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

if ($db && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revision_action'])) {
    if ($utilisateur_id <= 0) {
        mysqli_close($db);
        header('Location: compte.php?connexion_requise=1');
        exit;
    }

    $r_action = $_POST['revision_action'];
    $fiche_id = (int) ($_POST['fiche_id'] ?? 0);

    if ($r_action === 'ajouter' && $fiche_id > 0) {
        bioscope_ajouter_revision_compte($db, $utilisateur_id, $fiche_id);
    }

    $redirect = 'explorer.php';
    if (!empty($_SERVER['QUERY_STRING'])) {
        $redirect .= '?' . $_SERVER['QUERY_STRING'];
    }
    if ($fiche_id > 0) {
        $redirect .= '#fiche-' . $fiche_id;
    }
    mysqli_close($db);
    header('Location: ' . $redirect);
    exit;
}

$filtre_cat = (int) ($_GET['categorie'] ?? 0);
$filtre_echelle = trim($_GET['echelle'] ?? '');
$recherche = trim($_GET['q'] ?? '');

$categories = $db ? bioscope_get_categories($db) : [];
$fiches = $db ? bioscope_get_fiches($db, $filtre_cat, $filtre_echelle, $recherche) : [];
$toutes_fiches = $db ? bioscope_get_fiches($db) : [];

$echelles = [];
foreach ($toutes_fiches as $tf) {
    if (!in_array($tf['echelle'], $echelles, true)) {
        $echelles[] = $tf['echelle'];
    }
}

$revisions_compte = ($db && $utilisateur_id > 0) ? bioscope_get_revisions_utilisateur($db, $utilisateur_id) : [];

if ($db) {
    mysqli_close($db);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explorer — BioScope</title>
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
                <a href="explorer.php" class="active">Explorer</a>
                <?php if ($utilisateur_id > 0): ?>
                    <a href="reviser.php">Fiches à réviser (<?= count($revisions_compte) ?>)</a>
                <?php endif; ?>
                <a href="quiz.php">Mini-Quiz</a>
                <?php if ($utilisateur_id > 0): ?>
                    <a href="compte.php">Mon compte (<?= e($_SESSION['pseudo']) ?>)</a>
                    <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                        <a href="admin.php">Administration</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="compte.php">Connexion / Inscription</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <section class="hero">
            <h1>Explorer les échelles du vivant</h1>
            <p>Recherchez un organisme ou une structure biologique et filtrez par domaine.</p>
        </section>

        <?php if ($erreur_db !== ''): ?>
            <div class="alert alert-error">
                <?= e($erreur_db) ?> — <a href="install.php">Exécuter install.php</a>
            </div>
        <?php endif; ?>

        <?php if ($utilisateur_id <= 0): ?>
            <div class="alert alert-error">
                L'enregistrement de fiches à réviser est réservé aux utilisateurs connectés.
                <a href="compte.php">Connectez-vous ou créez un compte</a> pour gérer votre liste personnelle.
            </div>
        <?php endif; ?>

        <section class="card">
            <form method="get" action="explorer.php" class="inline-form">
                <label>Recherche :
                    <input type="search" name="q" value="<?= e($recherche) ?>" placeholder="Ex. bactérie, µm, plante, séquoia...">
                </label>

                <label>Catégorie :
                    <select name="categorie">
                        <option value="0">Toutes</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $filtre_cat === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Échelle :
                    <select name="echelle">
                        <option value="">Toutes</option>
                        <?php foreach ($echelles as $ech): ?>
                            <option value="<?= e($ech) ?>" <?= $filtre_echelle === $ech ? 'selected' : '' ?>>
                                <?= e($ech) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <button type="submit" class="btn btn-primary">Rechercher / Filtrer</button>
                <a href="explorer.php" class="btn btn-secondary">Réinitialiser</a>
            </form>
        </section>

        <section class="cards-grid">
            <?php if (empty($fiches)): ?>
                <p>Aucune fiche ne correspond à votre recherche ou sélection.</p>
            <?php else: ?>
                <?php foreach ($fiches as $fiche): ?>
                    <?php $fid = (int) $fiche['id']; ?>
                    <article id="fiche-<?= $fid ?>" class="card fiche-card">
                        <div>
                            <div class="fiche-header">
                                <span class="badge-echelle"><?= e($fiche['echelle']) ?></span>
                                <span class="badge-cat"><?= e($fiche['categorie_nom']) ?></span>
                            </div>

                            <?php if (!empty($fiche['image_path'])): ?>
                                <div class="fiche-media">
                                    <img src="<?= e($fiche['image_path']) ?>" alt="<?= e($fiche['titre']) ?>" class="fiche-img">
                                </div>
                            <?php endif; ?>

                            <h2><?= e($fiche['titre']) ?></h2>
                            <p class="taille-box"><strong>Taille :</strong> <?= e($fiche['taille']) ?></p>
                            <p><strong>Comparaison :</strong> <?= e($fiche['comparaison']) ?></p>
                            <p><strong>Anecdote :</strong> <?= e($fiche['anecdote']) ?></p>

                            <div class="tags-list">
                                <?php foreach ($fiche['tags'] as $tg): ?>
                                    <span class="tag-badge">#<?= e($tg['nom']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($utilisateur_id > 0): ?>
                            <div class="fiche-footer">
                                <?php if (isset($revisions_compte[$fid])): ?>
                                    <span class="status-pill">Dans votre liste (<?= e($revisions_compte[$fid]) ?>)</span>
                                    <a href="reviser.php" class="btn btn-secondary">Voir ma liste</a>
                                <?php else: ?>
                                    <form method="post" action="explorer.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
                                        <input type="hidden" name="revision_action" value="ajouter">
                                        <input type="hidden" name="fiche_id" value="<?= $fid ?>">
                                        <button type="submit" class="btn btn-primary">+ À réviser</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>

    <script>
        (function () {
            function surlignerFiche(id) {
                var carte = document.getElementById(id);
                if (!carte) {
                    return;
                }
                carte.classList.remove('fiche-highlight');
                void carte.offsetWidth;
                carte.classList.add('fiche-highlight');
            }

            if (window.location.hash && window.location.hash.indexOf('#fiche-') === 0) {
                surlignerFiche(window.location.hash.slice(1));
            }
        })();
    </script>
</body>
</html>