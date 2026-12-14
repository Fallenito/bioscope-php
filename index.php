<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

// Actions sur les cookies "Fiches à réviser" (avant tout affichage HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cookie_action'])) {
    $c_action = $_POST['cookie_action'];
    $fiche_id = (int) ($_POST['fiche_id'] ?? 0);

    if ($c_action === 'ajouter') {
        bioscope_ajouter_revision($fiche_id);
    } elseif ($c_action === 'modifier') {
        $statut = $_POST['statut'] ?? 'À revoir';
        bioscope_modifier_revision($fiche_id, $statut);
    } elseif ($c_action === 'supprimer') {
        bioscope_supprimer_revision($fiche_id);
    }

    $redirect = 'index.php';
    if (!empty($_SERVER['QUERY_STRING'])) {
        $redirect .= '?' . $_SERVER['QUERY_STRING'];
    }
    header('Location: ' . $redirect);
    exit;
}

$db = bioscope_connect_db();
$erreur_db = '';

if (!$db) {
    $erreur_db = 'La base de données n\'est pas encore initialisée. Lancez d\'abord install.php.';
}

$filtre_cat = (int) ($_GET['categorie'] ?? 0);
$filtre_echelle = trim($_GET['echelle'] ?? '');

$categories = $db ? bioscope_get_categories($db) : [];
$fiches = $db ? bioscope_get_fiches($db, $filtre_cat, $filtre_echelle) : [];
$toutes_fiches = $db ? bioscope_get_fiches($db) : [];

// Liste unique des échelles disponibles
$echelles = [];
foreach ($toutes_fiches as $tf) {
    if (!in_array($tf['echelle'], $echelles, true)) {
        $echelles[] = $tf['echelle'];
    }
}

$revision_cookie = bioscope_lire_cookie_revision();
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
    <title>BioScope — Les Échelles du Vivant</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="topbar">
        <div class="container nav-flex">
            <a href="index.php" class="logo">BioScope</a>
            <nav>
                <a href="index.php" class="active">Explorer</a>
                <a href="#revision">Ma liste de révision (<?= count($revision_cookie) ?>)</a>
                <a href="#quiz">Mini-Quiz</a>
                <?php if (!empty($_SESSION['user_id'])): ?>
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
            <h1>Explorez les échelles du vivant</h1>
            <p>Du micromètre de la bactérie aux dizaines de mètres des géants végétaux : comparez les ordres de grandeur et préparez vos révisions.</p>
        </section>

        <?php if (isset($_GET['compte_supprime'])): ?>
            <div class="alert alert-success">Votre compte utilisateur a bien été supprimé.</div>
        <?php endif; ?>

        <?php if ($erreur_db !== ''): ?>
            <div class="alert alert-error">
                <?= e($erreur_db) ?> — <a href="install.php">Exécuter install.php</a>
            </div>
        <?php endif; ?>

        <!-- FILTRES -->
        <section class="card">
            <form method="get" action="index.php" class="inline-form">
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

                <button type="submit" class="btn btn-primary">Filtrer</button>
                <a href="index.php" class="btn btn-secondary">Réinitialiser</a>
            </form>
        </section>

        <!-- GRILLE DES FICHES -->
        <section class="cards-grid">
            <?php if (empty($fiches)): ?>
                <p>Aucune fiche ne correspond à votre sélection.</p>
            <?php else: ?>
                <?php foreach ($fiches as $fiche): ?>
                    <?php $fid = (int) $fiche['id']; ?>
                    <article class="card fiche-card">
                        <div class="fiche-header">
                            <span class="badge-echelle"><?= e($fiche['echelle']) ?></span>
                            <span class="badge-cat"><?= e($fiche['categorie_nom']) ?></span>
                        </div>
                        <h2><?= e($fiche['titre']) ?></h2>
                        <p class="taille-box"><strong>Taille :</strong> <?= e($fiche['taille']) ?></p>
                        <p><strong>Comparaison :</strong> <?= e($fiche['comparaison']) ?></p>
                        <p><strong>Anecdote :</strong> <?= e($fiche['anecdote']) ?></p>

                        <div class="tags-list">
                            <?php foreach ($fiche['tags'] as $tg): ?>
                                <span class="tag-badge">#<?= e($tg['nom']) ?></span>
                            <?php endforeach; ?>
                        </div>

                        <div class="fiche-footer">
                            <?php if (isset($revision_cookie[$fid])): ?>
                                <span class="status-pill">Dans la liste (<?= e($revision_cookie[$fid]) ?>)</span>
                            <?php else: ?>
                                <form method="post" action="index.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
                                    <input type="hidden" name="cookie_action" value="ajouter">
                                    <input type="hidden" name="fiche_id" value="<?= $fid ?>">
                                    <button type="submit" class="btn btn-primary">+ À réviser</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <!-- SECTION COOKIES : FICHES À RÉVISER -->
        <section id="revision" class="card">
            <h2>Fiches à réviser (Cookie navigateur)</h2>
            <p>Votre liste personnelle est sauvegardée dans un cookie sur votre navigateur.</p>

            <?php if (empty($revision_cookie)): ?>
                <p>Aucune fiche dans votre liste de révision pour le moment.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Fiche</th>
                            <th>Échelle</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revision_cookie as $fid => $statut): ?>
                            <?php if (isset($fiches_par_id[$fid])): ?>
                                <?php $f_rev = $fiches_par_id[$fid]; ?>
                                <tr>
                                    <td><?= e($f_rev['titre']) ?></td>
                                    <td><?= e($f_rev['echelle']) ?></td>
                                    <td>
                                        <form method="post" action="index.php" class="inline-form">
                                            <input type="hidden" name="cookie_action" value="modifier">
                                            <input type="hidden" name="fiche_id" value="<?= (int) $fid ?>">
                                            <select name="statut">
                                                <option value="À revoir" <?= $statut === 'À revoir' ? 'selected' : '' ?>>À revoir</option>
                                                <option value="Ok" <?= $statut === 'Ok' ? 'selected' : '' ?>>Ok</option>
                                            </select>
                                            <button type="submit" class="btn btn-secondary">Mettre à jour</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="post" action="index.php">
                                            <input type="hidden" name="cookie_action" value="supprimer">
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

        <!-- MINI-QUIZ EN JS NATIF (VANILLA) -->
        <section id="quiz" class="card">
            <h2>Mini-Quiz sur les échelles du vivant</h2>
            <form id="bioscope-quiz-form" class="form-stack">
                <div class="quiz-question">
                    <p><strong>1. Quelle est l'ordre de grandeur de la bactérie <em>Escherichia coli</em> ?</strong></p>
                    <label><input type="radio" name="q1" value="a"> Environ 2 µm</label>
                    <label><input type="radio" name="q1" value="b"> Environ 2 cm</label>
                    <label><input type="radio" name="q1" value="c"> Environ 2 m</label>
                </div>

                <div class="quiz-question">
                    <p><strong>2. À quelle échelle appartient une cellule végétale de feuille (~30 µm) ?</strong></p>
                    <label><input type="radio" name="q2" value="a"> Organisme</label>
                    <label><input type="radio" name="q2" value="b"> Cellulaire</label>
                    <label><input type="radio" name="q2" value="c"> Planétaire</label>
                </div>

                <div class="quiz-question">
                    <p><strong>3. Quelle hauteur peut atteindre un Séquoia géant ?</strong></p>
                    <label><input type="radio" name="q3" value="a"> 80 à 100 cm</label>
                    <label><input type="radio" name="q3" value="b"> 8 à 10 m</label>
                    <label><input type="radio" name="q3" value="c"> 80 à 100 m</label>
                </div>

                <button type="submit" class="btn btn-primary">Vérifier mon score</button>
            </form>
            <p id="quiz-resultat" class="quiz-score" aria-live="polite"></p>
        </section>
    </main>

    <script>
        document.getElementById('bioscope-quiz-form').addEventListener('submit', function (event) {
            event.preventDefault();
            var reponses = { q1: 'a', q2: 'b', q3: 'c' };
            var score = 0;
            var total = 3;

            Object.keys(reponses).forEach(function (question) {
                var coche = document.querySelector('input[name="' + question + '"]:checked');
                if (coche && coche.value === reponses[question]) {
                    score++;
                }
            });

            var zone = document.getElementById('quiz-resultat');
            zone.textContent = 'Votre score : ' + score + ' / ' + total + (score === total ? ' — Excellent !' : ' — Relisez les fiches pour progresser.');
        });
    </script>
</body>
</html>