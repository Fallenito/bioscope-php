<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

$db = bioscope_connect_db();
$erreur_db = '';

if (!$db) {
    $erreur_db = 'La base de données n\'est pas encore initialisée. Lancez d\'abord install.php.';
}

$utilisateur_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$accueil_contenu = $db ? bioscope_get_accueil_contenu($db) : bioscope_get_accueil_contenu_defaut();
$categories = $db ? bioscope_get_categories($db) : [];
$toutes_fiches = $db ? bioscope_get_fiches($db) : [];
$quiz_questions = $db ? bioscope_get_quiz_questions($db) : [];
$revisions_compte = ($db && $utilisateur_id > 0) ? bioscope_get_revisions_utilisateur($db, $utilisateur_id) : [];

$compteur_par_cat = [];
foreach ($toutes_fiches as $tf) {
    $cid = (int) $tf['categorie_id'];
    if (!isset($compteur_par_cat[$cid])) {
        $compteur_par_cat[$cid] = 0;
    }
    $compteur_par_cat[$cid]++;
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
    <title>BioScope — Comprendre les Échelles du Vivant</title>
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
                <a href="index.php" class="active">Accueil</a>
                <a href="explorer.php">Explorer</a>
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
        <?php if (isset($_GET['compte_supprime'])): ?>
            <div class="alert alert-success">Votre compte utilisateur a bien été supprimé.</div>
        <?php endif; ?>

        <?php if ($erreur_db !== ''): ?>
            <div class="alert alert-error">
                <?= e($erreur_db) ?> — <a href="install.php">Exécuter install.php</a>
            </div>
        <?php endif; ?>

        <section class="hero-edu">
            <span class="hero-kicker"><?= e($accueil_contenu['kicker']) ?></span>
            <h1><?= e($accueil_contenu['titre_hero']) ?></h1>
            <p class="hero-lead"><?= e($accueil_contenu['texte_hero']) ?></p>
            <div class="actions-row">
                <a href="explorer.php" class="btn btn-primary btn-lg">Explorer les fiches du vivant</a>
                <a href="quiz.php" class="btn btn-secondary btn-lg">Tester mes connaissances</a>
            </div>

            <div class="stats-strip">
                <div class="stat-item">
                    <span class="stat-number"><?= count($toutes_fiches) ?></span>
                    <span class="stat-label">Fiches illustrées</span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?= count($categories) ?></span>
                    <span class="stat-label">Échelles &amp; catégories</span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?= count($quiz_questions) ?></span>
                    <span class="stat-label">Questions de quiz</span>
                </div>
            </div>
        </section>

        <section class="card">
            <h2><?= e($accueil_contenu['titre_etapes']) ?></h2>
            <p class="section-intro"><?= e($accueil_contenu['intro_etapes']) ?></p>

            <div class="pillars-grid">
                <article class="pillar-card">
                    <span class="pillar-step">01</span>
                    <h3>Observer &amp; Comparer</h3>
                    <p>Chaque fiche associe une mesure scientifique précise (µm, mm, m) à une comparaison concrète et une anecdote marquante pour ancrer l'ordre de grandeur.</p>
                </article>

                <article class="pillar-card">
                    <span class="pillar-step">02</span>
                    <h3>Cibler ses révisions</h3>
                    <p>Ajoutez les notions à retravailler dans votre liste personnelle liée à votre compte et suivez votre progression (<em>À revoir</em> ou <em>Ok</em>).</p>
                </article>

                <article class="pillar-card">
                    <span class="pillar-step">03</span>
                    <h3>S'auto-évaluer</h3>
                    <p>Validez vos acquis avec le mini-quiz interactif et consultez immédiatement la correction détaillée pour identifier les points à revoir.</p>
                </article>
            </div>
        </section>

        <section class="card">
            <h2><?= e($accueil_contenu['titre_domaines']) ?></h2>
            <p class="section-intro"><?= e($accueil_contenu['intro_domaines']) ?></p>

            <?php if (empty($categories)): ?>
                <p>Aucune catégorie disponible pour le moment.</p>
            <?php else: ?>
                <?php $limite_initiale = 3; ?>
                <div class="cards-grid" id="domaines-grid">
                    <?php foreach ($categories as $index => $cat): ?>
                        <?php
                        $cid = (int) $cat['id'];
                        $nb = $compteur_par_cat[$cid] ?? 0;
                        $est_masque = ($index >= $limite_initiale);
                        ?>
                        <article class="domain-card<?= $est_masque ? ' is-extra-domain is-hidden' : '' ?>">
                            <div>
                                <span class="badge-echelle"><?= $nb ?> fiche<?= $nb > 1 ? 's' : '' ?></span>
                                <h3><?= e($cat['nom']) ?></h3>
                                <p>Découvrez les organismes, cellules ou structures classés dans le domaine <strong><?= e($cat['nom']) ?></strong>.</p>
                            </div>
                            <a href="explorer.php?categorie=<?= $cid ?>" class="btn btn-primary">Voir les fiches →</a>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php if (count($categories) > $limite_initiale): ?>
                    <?php $restants = count($categories) - $limite_initiale; ?>
                    <div class="voir-plus-bar">
                        <button type="button" id="toggle-domaines-btn" class="btn-voir-plus" data-restants="<?= $restants ?>" aria-expanded="false">
                            + Voir plus (<?= $restants ?>)
                        </button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <section class="card cta-banner">
            <div>
                <h2><?= e($accueil_contenu['titre_cta']) ?></h2>
                <p><?= e($accueil_contenu['texte_cta']) ?></p>
            </div>
            <div class="actions-row">
                <?php if ($utilisateur_id > 0): ?>
                    <a href="compte.php" class="btn btn-primary">Accéder à mon profil</a>
                <?php else: ?>
                    <a href="compte.php" class="btn btn-primary">Créer un compte gratuitement</a>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container footer-flex">
            <span><strong>BioScope</strong> — Projet pédagogique sur les échelles du vivant</span>
            <div>
                <a href="index.php">Accueil</a> ·
                <a href="explorer.php">Explorer</a> ·
                <?php if ($utilisateur_id > 0): ?>
                    <a href="reviser.php">Fiches à réviser</a> ·
                <?php endif; ?>
                <a href="quiz.php">Mini-Quiz</a> ·
                <a href="compte.php">Compte</a>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var btn = document.getElementById('toggle-domaines-btn');
            if (!btn) {
                return;
            }
            var extras = document.querySelectorAll('#domaines-grid .is-extra-domain');
            var restants = btn.getAttribute('data-restants') || extras.length;
            var ouvert = false;

            btn.addEventListener('click', function () {
                ouvert = !ouvert;
                extras.forEach(function (carte) {
                    carte.classList.toggle('is-hidden', !ouvert);
                });
                btn.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
                btn.textContent = ouvert ? '− Voir moins' : '+ Voir plus (' + restants + ')';
            });
        })();
    </script>
</body>
</html>