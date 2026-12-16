<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

$db = bioscope_connect_db();
$erreurs = [];
$succes = '';

if (!$db) {
    $erreurs[] = 'Service temporairement indisponible. Vérifiez que la base est installée via install.php.';
}

if (isset($_GET['connexion_requise'])) {
    $erreurs[] = 'Connectez-vous ou inscrivez-vous pour accéder à vos fiches à réviser.';
}

if (isset($_GET['action']) && $_GET['action'] === 'deconnexion') {
    if ($db && !empty($_SESSION['user_id'])) {
        bioscope_enregistrer_activite($db, (int) $_SESSION['user_id'], (string) ($_SESSION['pseudo'] ?? 'Utilisateur'), 'Déconnexion');
        mysqli_close($db);
    }
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($db && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'inscription') {
        $pseudo = trim($_POST['pseudo'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mdp = $_POST['mot_de_passe'] ?? '';

        if (strlen($pseudo) < 3) {
            $erreurs[] = 'Le pseudo doit contenir au moins 3 caractères.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'Adresse e-mail invalide.';
        }
        if (strlen($mdp) < 6) {
            $erreurs[] = 'Le mot de passe doit contenir au moins 6 caractères.';
        }

        if (empty($erreurs)) {
            $stmt_verif = mysqli_prepare($db, 'SELECT id FROM utilisateurs WHERE email = ? LIMIT 1');
            if ($stmt_verif) {
                mysqli_stmt_bind_param($stmt_verif, 's', $email);
                mysqli_stmt_execute($stmt_verif);
                mysqli_stmt_store_result($stmt_verif);
                if (mysqli_stmt_num_rows($stmt_verif) > 0) {
                    $erreurs[] = 'Un compte existe déjà avec cette adresse e-mail.';
                }
                mysqli_stmt_close($stmt_verif);
            }
        }

        if (empty($erreurs)) {
            $hash = password_hash($mdp, PASSWORD_DEFAULT);
            $role = 'user';
            $stmt_ins = mysqli_prepare($db, 'INSERT INTO utilisateurs (pseudo, email, mot_de_passe, role) VALUES (?, ?, ?, ?)');
            if ($stmt_ins) {
                mysqli_stmt_bind_param($stmt_ins, 'ssss', $pseudo, $email, $hash, $role);
                if (mysqli_stmt_execute($stmt_ins)) {
                    $user_id = (int) mysqli_insert_id($db);
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['pseudo'] = $pseudo;
                    $_SESSION['email'] = $email;
                    $_SESSION['role'] = $role;

                    bioscope_enregistrer_activite($db, $user_id, $pseudo, 'Inscription et création du compte');
                    $corps_mail = "Bonjour {$pseudo},\n\nBienvenue sur BioScope !\nVotre compte a bien été créé.";
                    $mail_ok = bioscope_envoyer_mail_smtp($email, 'Bienvenue sur BioScope', $corps_mail);

                    $succes = $mail_ok
                        ? 'Compte créé avec succès ! Un e-mail de confirmation a été envoyé.'
                        : 'Compte créé avec succès ! (Serveur SMTP local non joignable pour l\'e-mail de confirmation).';
                } else {
                    $erreurs[] = 'Impossible de créer le compte pour le moment.';
                }
                mysqli_stmt_close($stmt_ins);
            }
        }
    } elseif ($action === 'connexion') {
        $email = trim($_POST['email'] ?? '');
        $mdp = $_POST['mot_de_passe'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $mdp === '') {
            $erreurs[] = 'Veuillez saisir un e-mail valide et votre mot de passe.';
        } else {
            $stmt_log = mysqli_prepare($db, 'SELECT id, pseudo, email, mot_de_passe, role FROM utilisateurs WHERE email = ? LIMIT 1');
            if ($stmt_log) {
                mysqli_stmt_bind_param($stmt_log, 's', $email);
                mysqli_stmt_execute($stmt_log);
                $res = mysqli_stmt_get_result($stmt_log);
                $user = $res ? mysqli_fetch_assoc($res) : null;
                if ($res) {
                    mysqli_free_result($res);
                }
                mysqli_stmt_close($stmt_log);

                if ($user && password_verify($mdp, $user['mot_de_passe'])) {
                    $_SESSION['user_id'] = (int) $user['id'];
                    $_SESSION['pseudo'] = $user['pseudo'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    bioscope_enregistrer_activite($db, (int) $user['id'], (string) $user['pseudo'], 'Connexion réussie');
                    mysqli_close($db);
                    header('Location: index.php');
                    exit;
                }
                $erreurs[] = 'Identifiants incorrects.';
            }
        }
    } elseif ($action === 'supprimer_compte' && !empty($_SESSION['user_id'])) {
        $id_suppr = (int) $_SESSION['user_id'];
        $pseudo_suppr = (string) ($_SESSION['pseudo'] ?? 'Utilisateur');
        $stmt_del = mysqli_prepare($db, 'DELETE FROM utilisateurs WHERE id = ?');
        if ($stmt_del) {
            mysqli_stmt_bind_param($stmt_del, 'i', $id_suppr);
            if (mysqli_stmt_execute($stmt_del)) {
                mysqli_stmt_close($stmt_del);
                bioscope_enregistrer_activite($db, null, $pseudo_suppr, 'Suppression de son propre compte');
                mysqli_close($db);
                $_SESSION = [];
                session_destroy();
                header('Location: index.php?compte_supprime=1');
                exit;
            }
            mysqli_stmt_close($stmt_del);
        }
        $erreurs[] = 'Erreur lors de la suppression du compte.';
    }
}

$utilisateur_id = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

if ($db && $utilisateur_id > 0 && empty($_SESSION['email'])) {
    $stmt_em = mysqli_prepare($db, 'SELECT email FROM utilisateurs WHERE id = ? LIMIT 1');
    if ($stmt_em) {
        mysqli_stmt_bind_param($stmt_em, 'i', $utilisateur_id);
        mysqli_stmt_execute($stmt_em);
        $res_em = mysqli_stmt_get_result($stmt_em);
        if ($res_em && ($row_em = mysqli_fetch_assoc($res_em))) {
            $_SESSION['email'] = $row_em['email'];
            mysqli_free_result($res_em);
        }
        mysqli_stmt_close($stmt_em);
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
    <title>Mon Compte — BioScope</title>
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
                <a href="quiz.php">Mini-Quiz</a>
                <a href="compte.php" class="active"><?= $utilisateur_id > 0 ? 'Mon compte (' . e((string) ($_SESSION['pseudo'] ?? '')) . ')' : 'Connexion / Inscription' ?></a>
                <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                    <a href="admin.php">Administration</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <h1>Espace Utilisateur</h1>

        <?php if ($succes !== ''): ?>
            <div class="alert alert-success"><?= e($succes) ?></div>
        <?php endif; ?>

        <?php if (!empty($erreurs)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($erreurs as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($utilisateur_id > 0): ?>
            <section class="card">
                <h2>Profil connecté</h2>
                <p><strong>Pseudo :</strong> <?= e((string) ($_SESSION['pseudo'] ?? '')) ?></p>
                <p><strong>E-mail :</strong> <?= e((string) ($_SESSION['email'] ?? '')) ?></p>
                <p><strong>Rôle :</strong> <?= e((string) ($_SESSION['role'] ?? 'user')) ?></p>
                <p><strong>Fiches à réviser enregistrées :</strong> <?= count($revisions_compte) ?> — <a href="reviser.php">Ouvrir ma liste</a></p>

                <div class="actions-row">
                    <a href="compte.php?action=deconnexion" class="btn btn-secondary">Se déconnecter</a>
                    <form method="post" action="compte.php" onsubmit="return confirm('Voulez-vous vraiment supprimer définitivement votre compte ?');">
                        <input type="hidden" name="action" value="supprimer_compte">
                        <button type="submit" class="btn btn-danger">Supprimer mon compte</button>
                    </form>
                </div>
            </section>
        <?php else: ?>
            <div class="grid-2">
                <section class="card">
                    <h2>Connexion</h2>
                    <form method="post" action="compte.php" class="form-stack">
                        <input type="hidden" name="action" value="connexion">
                        <label>E-mail <input type="email" name="email" required></label>
                        <label>Mot de passe <input type="password" name="mot_de_passe" required></label>
                        <button type="submit" class="btn btn-primary">Se connecter</button>
                    </form>
                </section>

                <section class="card">
                    <h2>Inscription</h2>
                    <form method="post" action="compte.php" class="form-stack">
                        <input type="hidden" name="action" value="inscription">
                        <label>Pseudo <input type="text" name="pseudo" minlength="3" required></label>
                        <label>E-mail <input type="email" name="email" required></label>
                        <label>Mot de passe (6 caractères min.) <input type="password" name="mot_de_passe" minlength="6" required></label>
                        <button type="submit" class="btn btn-primary">Créer mon compte</button>
                    </form>
                </section>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>