<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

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
    if ($fiche_id > 0 && $c_action !== 'supprimer') {
        $redirect .= '#fiche-' . $fiche_id;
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
$recherche = trim($_GET['q'] ?? '');

$categories = $db ? bioscope_get_categories($db) : [];
$fiches = $db ? bioscope_get_fiches($db, $filtre_cat, $filtre_echelle, $recherche) : [];
$toutes_fiches = $db ? bioscope_get_fiches($db) : [];
$quiz_questions = $db ? bioscope_get_quiz_questions($db) : [];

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

$quiz_meta_js = [];
foreach ($quiz_questions as $index => $qq) {
    $champ = 'q_' . (int) $qq['id'];
    $lettre = $qq['bonne_reponse'];
    $texte_bonne = $qq['choix_a'];
    if ($lettre === 'b') {
        $texte_bonne = $qq['choix_b'];
    } elseif ($lettre === 'c') {
        $texte_bonne = $qq['choix_c'];
    }
    $quiz_meta_js[$champ] = [
        'numero' => $index + 1,
        'question' => $qq['question'],
        'bonne' => $lettre,
        'texte_bonne' => strtoupper($lettre) . ' — ' . $texte_bonne
    ];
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
            <a href="index.php" class="logo">
                <img src="assets/logo.png" alt="Logo BioScope" class="logo-img">
                <span>BioScope</span>
            </a>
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

        <!-- RECHERCHE + FILTRES -->
        <section class="card">
            <form method="get" action="index.php" class="inline-form">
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
                <a href="index.php" class="btn btn-secondary">Réinitialiser</a>
            </form>
        </section>

        <!-- GRILLE DES FICHES -->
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
            <p>Votre liste personnelle est sauvegardée dans un cookie sur votre navigateur. Cliquez sur le nom d'une fiche pour la retrouver directement.</p>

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
                                    <td>
                                        <a href="#fiche-<?= (int) $fid ?>" class="fiche-link" data-fiche-target="fiche-<?= (int) $fid ?>">
                                            <?= e($f_rev['titre']) ?>
                                        </a>
                                    </td>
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

        <!-- MINI-QUIZ DYNAMIQUE EN JS NATIF -->
        <section id="quiz" class="card">
            <h2>Mini-Quiz sur les échelles du vivant</h2>
            <?php if (empty($quiz_questions)): ?>
                <p>Aucune question disponible pour le moment.</p>
            <?php else: ?>
                <form id="bioscope-quiz-form" class="form-stack">
                    <?php foreach ($quiz_questions as $index => $qq): ?>
                        <?php $champ = 'q_' . (int) $qq['id']; ?>
                        <div class="quiz-question">
                            <p><strong><?= ($index + 1) ?>. <?= e($qq['question']) ?></strong></p>
                            <label><input type="radio" name="<?= e($champ) ?>" value="a"> <?= e($qq['choix_a']) ?></label>
                            <label><input type="radio" name="<?= e($champ) ?>" value="b"> <?= e($qq['choix_b']) ?></label>
                            <label><input type="radio" name="<?= e($champ) ?>" value="c"> <?= e($qq['choix_c']) ?></label>
                        </div>
                    <?php endforeach; ?>

                    <div class="actions-row">
                        <button type="submit" class="btn btn-primary">Vérifier mon score</button>
                        <button type="button" id="quiz-reset-btn" class="btn btn-secondary">Réinitialiser le quiz</button>
                    </div>
                </form>
                <div id="quiz-resultat" class="quiz-resultat-box" aria-live="polite"></div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        (function () {
            // Mise en surbrillance douce de la fiche lorsqu'on clique dessus dans "Fiches à réviser"
            function surlignerFiche(id) {
                var carte = document.getElementById(id);
                if (!carte) {
                    return;
                }
                carte.classList.remove('fiche-highlight');
                void carte.offsetWidth;
                carte.classList.add('fiche-highlight');
            }

            document.querySelectorAll('.fiche-link').forEach(function (lien) {
                lien.addEventListener('click', function () {
                    var cible = lien.getAttribute('data-fiche-target');
                    if (cible) {
                        surlignerFiche(cible);
                    }
                });
            });

            if (window.location.hash && window.location.hash.indexOf('#fiche-') === 0) {
                surlignerFiche(window.location.hash.slice(1));
            }

            // Quiz : calcul score, affichage des bonnes réponses et réinitialisation
            var form = document.getElementById('bioscope-quiz-form');
            var resetBtn = document.getElementById('quiz-reset-btn');
            var zone = document.getElementById('quiz-resultat');
            if (!form || !zone) {
                return;
            }

            var meta = <?= json_encode($quiz_meta_js, JSON_UNESCAPED_UNICODE) ?>;

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var score = 0;
                var champs = Object.keys(meta);
                var total = champs.length;
                var lignesHtml = '';

                champs.forEach(function (champ) {
                    var info = meta[champ];
                    var coche = form.querySelector('input[name="' + champ + '"]:checked');
                    var valeurChoisie = coche ? coche.value : null;
                    var estJuste = (valeurChoisie === info.bonne);

                    if (estJuste) {
                        score++;
                    }

                    lignesHtml += '<li class="' + (estJuste ? 'rep-ok' : 'rep-ko') + '">'
                        + '<strong>Question ' + info.numero + ' :</strong> '
                        + (estJuste ? 'Bonne réponse (' + info.texte_bonne + ')' : 'Réponse attendue : ' + info.texte_bonne)
                        + '</li>';
                });

                var resume = '<p class="quiz-score">Votre score : ' + score + ' / ' + total
                    + (score === total ? ' — Excellent !' : ' — Relisez les fiches pour progresser.')
                    + '</p>';

                zone.innerHTML = resume + '<ul class="quiz-correction-list">' + lignesHtml + '</ul>';
            });

            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    form.reset();
                    zone.innerHTML = '';
                });
            }
        })();
    </script>
</body>
</html>