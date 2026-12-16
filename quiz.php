<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

$db = bioscope_connect_db();
$erreur_db = '';

if (!$db) {
    $erreur_db = 'La base de données n\'est pas encore initialisée. Lancez d\'abord install.php.';
}

$utilisateur_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$quiz_questions = $db ? bioscope_get_quiz_questions($db) : [];
$revisions_compte = ($db && $utilisateur_id > 0) ? bioscope_get_revisions_utilisateur($db, $utilisateur_id) : [];

if ($db && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quiz_action'])) {
    if ($utilisateur_id <= 0) {
        mysqli_close($db);
        header('Location: compte.php?connexion_requise=1');
        exit;
    }

    $q_action = $_POST['quiz_action'];
    if ($q_action === 'valider') {
        bioscope_enregistrer_reponses_quiz_compte($db, $utilisateur_id, $quiz_questions, $_POST);
        bioscope_enregistrer_activite(
            $db,
            $utilisateur_id,
            (string) ($_SESSION['pseudo'] ?? 'Utilisateur'),
            'Soumission du mini-quiz'
        );
    } elseif ($q_action === 'reinitialiser') {
        bioscope_reinitialiser_quiz_compte($db, $utilisateur_id);
    }

    mysqli_close($db);
    header('Location: quiz.php#quiz');
    exit;
}

$reponses_compte = ($db && $utilisateur_id > 0) ? bioscope_get_reponses_quiz_utilisateur($db, $utilisateur_id) : [];

$a_soumis = false;
$score = 0;
$total = count($quiz_questions);
$corrections = [];

if ($utilisateur_id > 0 && $total > 0) {
    foreach ($quiz_questions as $index => $qq) {
        $qid = (int) $qq['id'];
        $lettre_bonne = $qq['bonne_reponse'];
        $texte_bonne = $qq['choix_a'];
        if ($lettre_bonne === 'b') {
            $texte_bonne = $qq['choix_b'];
        } elseif ($lettre_bonne === 'c') {
            $texte_bonne = $qq['choix_c'];
        }

        $rep_user = $reponses_compte[$qid]['reponse'] ?? null;
        if ($rep_user !== null) {
            $a_soumis = true;
        }
        $est_juste = ($rep_user === $lettre_bonne);
        if ($est_juste) {
            $score++;
        }

        $corrections[] = [
            'numero' => $index + 1,
            'est_juste' => $est_juste,
            'texte_bonne' => strtoupper($lettre_bonne) . ' — ' . $texte_bonne
        ];
    }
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
    <title>Mini-Quiz — BioScope</title>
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
                <?php if ($utilisateur_id > 0): ?>
                    <a href="reviser.php">Fiches à réviser (<?= count($revisions_compte) ?>)</a>
                <?php endif; ?>
                <a href="quiz.php" class="active">Mini-Quiz</a>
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
            <h1>Mini-Quiz sur les échelles du vivant</h1>
            <p>Testez vos connaissances sur les ordres de grandeur biologiques, vérifiez votre score et consultez les réponses attendues.</p>
        </section>

        <?php if ($erreur_db !== ''): ?>
            <div class="alert alert-error">
                <?= e($erreur_db) ?> — <a href="install.php">Exécuter install.php</a>
            </div>
        <?php endif; ?>

        <?php if ($utilisateur_id <= 0): ?>
            <section class="card">
                <h2>Accès réservé aux comptes connectés</h2>
                <p>Vous devez être connecté à un compte utilisateur pour passer le mini-quiz et sauvegarder votre progression.</p>
                <a href="compte.php?connexion_requise=1" class="btn btn-primary">Se connecter ou créer un compte</a>
            </section>
        <?php else: ?>
            <section id="quiz" class="card">
                <h2>Questions du quiz (Compte : <?= e($_SESSION['pseudo']) ?>)</h2>
                <?php if (empty($quiz_questions)): ?>
                    <p>Aucune question disponible pour le moment.</p>
                <?php else: ?>
                    <form method="post" action="quiz.php" class="form-stack">
                        <input type="hidden" name="quiz_action" value="valider">

                        <?php foreach ($quiz_questions as $index => $qq): ?>
                            <?php
                            $qid = (int) $qq['id'];
                            $champ = 'q_' . $qid;
                            $choix_actuel = $reponses_compte[$qid]['reponse'] ?? '';
                            ?>
                            <div class="quiz-question">
                                <p><strong><?= ($index + 1) ?>. <?= e($qq['question']) ?></strong></p>
                                <label><input type="radio" name="<?= e($champ) ?>" value="a" <?= $choix_actuel === 'a' ? 'checked' : '' ?>> <?= e($qq['choix_a']) ?></label>
                                <label><input type="radio" name="<?= e($champ) ?>" value="b" <?= $choix_actuel === 'b' ? 'checked' : '' ?>> <?= e($qq['choix_b']) ?></label>
                                <label><input type="radio" name="<?= e($champ) ?>" value="c" <?= $choix_actuel === 'c' ? 'checked' : '' ?>> <?= e($qq['choix_c']) ?></label>
                            </div>
                        <?php endforeach; ?>

                        <div class="actions-row">
                            <button type="submit" class="btn btn-primary">Vérifier mon score</button>
                        </div>
                    </form>

                    <?php if ($a_soumis): ?>
                        <form method="post" action="quiz.php" class="actions-row" style="margin-top: 0.5rem;">
                            <input type="hidden" name="quiz_action" value="reinitialiser">
                            <button type="submit" class="btn btn-secondary">Réinitialiser le quiz</button>
                        </form>

                        <div id="quiz-resultat" class="quiz-resultat-box" aria-live="polite">
                            <p class="quiz-score">
                                Votre score : <?= $score ?> / <?= $total ?>
                                <?= $score === $total ? ' — Excellent !' : ' — Relisez les fiches pour progresser.' ?>
                            </p>
                            <ul class="quiz-correction-list">
                                <?php foreach ($corrections as $corr): ?>
                                    <li class="<?= $corr['est_juste'] ? 'rep-ok' : 'rep-ko' ?>">
                                        <strong>Question <?= (int) $corr['numero'] ?> :</strong>
                                        <?= $corr['est_juste'] ? 'Bonne réponse (' . e($corr['texte_bonne']) . ')' : 'Réponse attendue : ' . e($corr['texte_bonne']) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>