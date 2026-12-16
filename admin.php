<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Accès refusé</title><link rel="stylesheet" href="style.css"></head><body><main class="container"><h1>403 — Accès réservé aux administrateurs</h1><p><a href="compte.php">Se connecter avec un compte administrateur</a> | <a href="index.php">Retour à l\'accueil</a></p></main></body></html>';
    exit;
}

$db = bioscope_connect_db();
$erreurs = [];
$succes = '';

if (!$db) {
    $erreurs[] = 'Impossible de se connecter à la base de données.';
}

function bioscope_synchroniser_tags_fiche(mysqli $db, int $fiche_id, array $tag_ids): void {
    $del = mysqli_prepare($db, 'DELETE FROM fiche_tag WHERE fiche_id = ?');
    if ($del) {
        mysqli_stmt_bind_param($del, 'i', $fiche_id);
        mysqli_stmt_execute($del);
        mysqli_stmt_close($del);
    }

    $ins = mysqli_prepare($db, 'INSERT IGNORE INTO fiche_tag (fiche_id, tag_id) VALUES (?, ?)');
    if ($ins) {
        foreach ($tag_ids as $tid) {
            $tag_id = (int) $tid;
            if ($tag_id > 0) {
                mysqli_stmt_bind_param($ins, 'ii', $fiche_id, $tag_id);
                mysqli_stmt_execute($ins);
            }
        }
        mysqli_stmt_close($ins);
    }
}

if ($db && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* --- MODIFIER CONTENU DE L'ACCUEIL --- */
    if ($action === 'accueil_modifier') {
        $kicker = trim($_POST['kicker'] ?? '');
        $titre_hero = trim($_POST['titre_hero'] ?? '');
        $texte_hero = trim($_POST['texte_hero'] ?? '');
        $titre_etapes = trim($_POST['titre_etapes'] ?? '');
        $intro_etapes = trim($_POST['intro_etapes'] ?? '');
        $titre_domaines = trim($_POST['titre_domaines'] ?? '');
        $intro_domaines = trim($_POST['intro_domaines'] ?? '');
        $titre_cta = trim($_POST['titre_cta'] ?? '');
        $texte_cta = trim($_POST['texte_cta'] ?? '');

        if (
            $kicker === '' || $titre_hero === '' || $texte_hero === '' ||
            $titre_etapes === '' || $intro_etapes === '' || $titre_domaines === '' ||
            $intro_domaines === '' || $titre_cta === '' || $texte_cta === ''
        ) {
            $erreurs[] = 'Tous les champs du contenu de l\'accueil sont obligatoires.';
        } else {
            mysqli_query(
                $db,
                "CREATE TABLE IF NOT EXISTS accueil_contenu (
                    id TINYINT UNSIGNED PRIMARY KEY,
                    kicker VARCHAR(150) NOT NULL,
                    titre_hero VARCHAR(255) NOT NULL,
                    texte_hero TEXT NOT NULL,
                    titre_etapes VARCHAR(255) NOT NULL,
                    intro_etapes TEXT NOT NULL,
                    titre_domaines VARCHAR(255) NOT NULL,
                    intro_domaines TEXT NOT NULL,
                    titre_cta VARCHAR(255) NOT NULL,
                    texte_cta TEXT NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $sql_acc = 'INSERT INTO accueil_contenu (id, kicker, titre_hero, texte_hero, titre_etapes, intro_etapes, titre_domaines, intro_domaines, titre_cta, texte_cta)
                        VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            kicker = VALUES(kicker),
                            titre_hero = VALUES(titre_hero),
                            texte_hero = VALUES(texte_hero),
                            titre_etapes = VALUES(titre_etapes),
                            intro_etapes = VALUES(intro_etapes),
                            titre_domaines = VALUES(titre_domaines),
                            intro_domaines = VALUES(intro_domaines),
                            titre_cta = VALUES(titre_cta),
                            texte_cta = VALUES(texte_cta)';

            $stmt_acc = mysqli_prepare($db, $sql_acc);
            if ($stmt_acc) {
                mysqli_stmt_bind_param(
                    $stmt_acc,
                    'sssssssss',
                    $kicker,
                    $titre_hero,
                    $texte_hero,
                    $titre_etapes,
                    $intro_etapes,
                    $titre_domaines,
                    $intro_domaines,
                    $titre_cta,
                    $texte_cta
                );
                if (mysqli_stmt_execute($stmt_acc)) {
                    $succes = 'Le contenu de la page d\'accueil a été mis à jour.';
                    bioscope_enregistrer_activite(
                        $db,
                        (int) ($_SESSION['user_id'] ?? 0),
                        (string) ($_SESSION['pseudo'] ?? 'Admin'),
                        'Mise à jour du contenu éditorial de l\'accueil'
                    );
                } else {
                    $erreurs[] = 'Erreur lors de la mise à jour du contenu de l\'accueil.';
                }
                mysqli_stmt_close($stmt_acc);
            } else {
                $erreurs[] = 'Erreur de préparation de la requête pour l\'accueil.';
            }
        }
    }

    /* --- CRUD CATÉGORIES --- */
    if ($action === 'cat_ajouter') {
        $nom = trim($_POST['nom'] ?? '');
        if ($nom === '') {
            $erreurs[] = 'Le nom de la catégorie est obligatoire.';
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO categories (nom) VALUES (?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $nom);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Catégorie ajoutée.';
                } else {
                    $erreurs[] = 'Erreur : cette catégorie existe peut-être déjà.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'cat_modifier') {
        $id = (int) ($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        if ($id <= 0 || $nom === '') {
            $erreurs[] = 'Données invalides pour la modification de catégorie.';
        } else {
            $stmt = mysqli_prepare($db, 'UPDATE categories SET nom = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'si', $nom, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Catégorie mise à jour.';
                } else {
                    $erreurs[] = 'Erreur lors de la mise à jour de la catégorie.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'cat_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM categories WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Catégorie supprimée.';
                } else {
                    $erreurs[] = 'Impossible de supprimer cette catégorie.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    /* --- GESTION TAGS --- */
    if ($action === 'tag_ajouter') {
        $nom = trim($_POST['nom'] ?? '');
        if ($nom === '') {
            $erreurs[] = 'Le nom du tag est obligatoire.';
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO tags (nom) VALUES (?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $nom);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Tag ajouté.';
                } else {
                    $erreurs[] = 'Ce tag existe déjà.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'tag_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM tags WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Tag supprimé.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    /* --- CRUD FICHES + IMAGE + MANY-TO-MANY TAGS --- */
    if ($action === 'fiche_ajouter') {
        $categorie_id = (int) ($_POST['categorie_id'] ?? 0);
        $echelle = trim($_POST['echelle'] ?? '');
        $titre = trim($_POST['titre'] ?? '');
        $taille = trim($_POST['taille'] ?? '');
        $comparaison = trim($_POST['comparaison'] ?? '');
        $anecdote = trim($_POST['anecdote'] ?? '');
        $tag_ids = $_POST['tags'] ?? [];

        $erreur_img = '';
        $image_path = !empty($_FILES['image']) ? bioscope_uploader_image_fiche($_FILES['image'], $erreur_img) : null;
        if ($erreur_img !== '') {
            $erreurs[] = $erreur_img;
        }

        if ($categorie_id <= 0 || $echelle === '' || $titre === '' || $taille === '' || $comparaison === '' || $anecdote === '') {
            $erreurs[] = 'Tous les champs de la fiche sont obligatoires.';
        }

        if (empty($erreurs)) {
            $stmt = mysqli_prepare($db, 'INSERT INTO fiches (categorie_id, echelle, titre, taille, comparaison, anecdote, image_path) VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'issssss', $categorie_id, $echelle, $titre, $taille, $comparaison, $anecdote, $image_path);
                if (mysqli_stmt_execute($stmt)) {
                    $nouvelle_fiche_id = mysqli_insert_id($db);
                    bioscope_synchroniser_tags_fiche($db, $nouvelle_fiche_id, is_array($tag_ids) ? $tag_ids : []);
                    $succes = 'Fiche créée avec succès.';
                } else {
                    bioscope_supprimer_fichier_image($image_path);
                    $erreurs[] = 'Erreur lors de la création de la fiche.';
                }
                mysqli_stmt_close($stmt);
            }
        } else {
            bioscope_supprimer_fichier_image($image_path);
        }
    }

    if ($action === 'fiche_modifier') {
        $id = (int) ($_POST['id'] ?? 0);
        $categorie_id = (int) ($_POST['categorie_id'] ?? 0);
        $echelle = trim($_POST['echelle'] ?? '');
        $titre = trim($_POST['titre'] ?? '');
        $taille = trim($_POST['taille'] ?? '');
        $comparaison = trim($_POST['comparaison'] ?? '');
        $anecdote = trim($_POST['anecdote'] ?? '');
        $supprimer_img = !empty($_POST['supprimer_image']);
        $tag_ids = $_POST['tags'] ?? [];

        $ancienne_image = null;
        $stmt_old = mysqli_prepare($db, 'SELECT image_path FROM fiches WHERE id = ? LIMIT 1');
        if ($stmt_old) {
            mysqli_stmt_bind_param($stmt_old, 'i', $id);
            mysqli_stmt_execute($stmt_old);
            $res_old = mysqli_stmt_get_result($stmt_old);
            if ($res_old && ($row_old = mysqli_fetch_assoc($res_old))) {
                $ancienne_image = $row_old['image_path'];
            }
            if ($res_old) {
                mysqli_free_result($res_old);
            }
            mysqli_stmt_close($stmt_old);
        }

        $erreur_img = '';
        $nouvelle_image = !empty($_FILES['image']) ? bioscope_uploader_image_fiche($_FILES['image'], $erreur_img) : null;
        if ($erreur_img !== '') {
            $erreurs[] = $erreur_img;
        }

        if ($id <= 0 || $categorie_id <= 0 || $echelle === '' || $titre === '' || $taille === '' || $comparaison === '' || $anecdote === '') {
            $erreurs[] = 'Tous les champs sont requis pour modifier la fiche.';
        }

        if (empty($erreurs)) {
            $image_finale = $ancienne_image;
            if ($nouvelle_image !== null) {
                bioscope_supprimer_fichier_image($ancienne_image);
                $image_finale = $nouvelle_image;
            } elseif ($supprimer_img) {
                bioscope_supprimer_fichier_image($ancienne_image);
                $image_finale = null;
            }

            $stmt = mysqli_prepare($db, 'UPDATE fiches SET categorie_id = ?, echelle = ?, titre = ?, taille = ?, comparaison = ?, anecdote = ?, image_path = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'issssssi', $categorie_id, $echelle, $titre, $taille, $comparaison, $anecdote, $image_finale, $id);
                if (mysqli_stmt_execute($stmt)) {
                    bioscope_synchroniser_tags_fiche($db, $id, is_array($tag_ids) ? $tag_ids : []);
                    $succes = 'Fiche mise à jour.';
                } else {
                    $erreurs[] = 'Erreur lors de la modification de la fiche.';
                }
                mysqli_stmt_close($stmt);
            }
        } else {
            bioscope_supprimer_fichier_image($nouvelle_image);
        }
    }

    if ($action === 'fiche_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $img_a_suppr = null;
            $stmt_img = mysqli_prepare($db, 'SELECT image_path FROM fiches WHERE id = ? LIMIT 1');
            if ($stmt_img) {
                mysqli_stmt_bind_param($stmt_img, 'i', $id);
                mysqli_stmt_execute($stmt_img);
                $res_img = mysqli_stmt_get_result($stmt_img);
                if ($res_img && ($r_img = mysqli_fetch_assoc($res_img))) {
                    $img_a_suppr = $r_img['image_path'];
                }
                if ($res_img) {
                    mysqli_free_result($res_img);
                }
                mysqli_stmt_close($stmt_img);
            }

            $stmt = mysqli_prepare($db, 'DELETE FROM fiches WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    bioscope_supprimer_fichier_image($img_a_suppr);
                    $succes = 'Fiche supprimée.';
                } else {
                    $erreurs[] = 'Impossible de supprimer cette fiche.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    /* --- CRUD QUESTIONS DU QUIZ --- */
    if ($action === 'quiz_ajouter') {
        $question = trim($_POST['question'] ?? '');
        $choix_a = trim($_POST['choix_a'] ?? '');
        $choix_b = trim($_POST['choix_b'] ?? '');
        $choix_c = trim($_POST['choix_c'] ?? '');
        $bonne_reponse = $_POST['bonne_reponse'] ?? 'a';

        if ($question === '' || $choix_a === '' || $choix_b === '' || $choix_c === '' || !in_array($bonne_reponse, ['a', 'b', 'c'], true)) {
            $erreurs[] = 'Veuillez remplir la question, les 3 choix et sélectionner la bonne réponse.';
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO quiz_questions (question, choix_a, choix_b, choix_c, bonne_reponse) VALUES (?, ?, ?, ?, ?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssss', $question, $choix_a, $choix_b, $choix_c, $bonne_reponse);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Question ajoutée au quiz.';
                } else {
                    $erreurs[] = 'Erreur lors de l\'ajout de la question.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'quiz_modifier') {
        $id = (int) ($_POST['id'] ?? 0);
        $question = trim($_POST['question'] ?? '');
        $choix_a = trim($_POST['choix_a'] ?? '');
        $choix_b = trim($_POST['choix_b'] ?? '');
        $choix_c = trim($_POST['choix_c'] ?? '');
        $bonne_reponse = $_POST['bonne_reponse'] ?? 'a';

        if ($id <= 0 || $question === '' || $choix_a === '' || $choix_b === '' || $choix_c === '' || !in_array($bonne_reponse, ['a', 'b', 'c'], true)) {
            $erreurs[] = 'Données invalides pour modifier la question du quiz.';
        } else {
            $stmt = mysqli_prepare($db, 'UPDATE quiz_questions SET question = ?, choix_a = ?, choix_b = ?, choix_c = ?, bonne_reponse = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssi', $question, $choix_a, $choix_b, $choix_c, $bonne_reponse, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Question du quiz mise à jour.';
                } else {
                    $erreurs[] = 'Erreur lors de la mise à jour de la question.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'quiz_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM quiz_questions WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Question supprimée du quiz.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    /* --- ENVOYER UN RESET DE MOT DE PASSE PAR EMAIL --- */
    if ($action === 'user_reset_mdp') {
        $target_id = (int) ($_POST['user_id'] ?? 0);
        if ($target_id <= 0) {
            $erreurs[] = 'Utilisateur invalide pour la réinitialisation.';
        } else {
            $stmt_u = mysqli_prepare($db, 'SELECT id, pseudo, email, role FROM utilisateurs WHERE id = ? LIMIT 1');
            $cible = null;
            if ($stmt_u) {
                mysqli_stmt_bind_param($stmt_u, 'i', $target_id);
                mysqli_stmt_execute($stmt_u);
                $res_u = mysqli_stmt_get_result($stmt_u);
                if ($res_u) {
                    $cible = mysqli_fetch_assoc($res_u);
                    mysqli_free_result($res_u);
                }
                mysqli_stmt_close($stmt_u);
            }

            if (!$cible) {
                $erreurs[] = 'Compte introuvable.';
            } else {
                $nouveau_mdp = bioscope_generer_mdp_temporaire(10);
                $nouveau_hash = password_hash($nouveau_mdp, PASSWORD_DEFAULT);

                $stmt_upd = mysqli_prepare($db, 'UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?');
                if ($stmt_upd) {
                    mysqli_stmt_bind_param($stmt_upd, 'si', $nouveau_hash, $target_id);
                    if (mysqli_stmt_execute($stmt_upd)) {
                        $sujet_reset = 'Réinitialisation de votre mot de passe — BioScope';
                        $corps_reset = "Bonjour {$cible['pseudo']},\n\n"
                            . "Un administrateur a demandé la réinitialisation de votre mot de passe sur BioScope.\n"
                            . "Voici votre nouveau mot de passe temporaire : {$nouveau_mdp}\n\n"
                            . "Connectez-vous puis pensez à le noter en lieu sûr.";

                        $mail_envoye = bioscope_envoyer_mail_smtp($cible['email'], $sujet_reset, $corps_reset);
                        bioscope_enregistrer_activite(
                            $db,
                            (int) ($_SESSION['user_id'] ?? 0),
                            (string) ($_SESSION['pseudo'] ?? 'Admin'),
                            'Reset mot de passe envoyé à ' . $cible['pseudo'] . ' (' . $cible['email'] . ')'
                        );

                        if ($mail_envoye) {
                            $succes = 'Nouveau mot de passe généré et envoyé par e-mail à ' . $cible['email'] . '.';
                        } else {
                            $succes = 'Mot de passe mis à jour en base, mais l\'envoi SMTP local n\'a pas pu aboutir (vérifiez Mailpit / config SMTP).';
                        }
                    } else {
                        $erreurs[] = 'Impossible de mettre à jour le mot de passe.';
                    }
                    mysqli_stmt_close($stmt_upd);
                }
            }
        }
    }

    /* --- SUPPRIMER UN COMPTE UTILISATEUR DEPUIS L'ADMIN --- */
    if ($action === 'user_supprimer') {
        $target_id = (int) ($_POST['user_id'] ?? 0);
        $admin_courant_id = (int) ($_SESSION['user_id'] ?? 0);

        if ($target_id <= 0) {
            $erreurs[] = 'Compte invalide.';
        } elseif ($target_id === $admin_courant_id) {
            $erreurs[] = 'Vous ne pouvez pas supprimer votre propre compte administrateur actif depuis cette liste.';
        } else {
            $stmt_info = mysqli_prepare($db, 'SELECT pseudo, email FROM utilisateurs WHERE id = ? LIMIT 1');
            $info_u = null;
            if ($stmt_info) {
                mysqli_stmt_bind_param($stmt_info, 'i', $target_id);
                mysqli_stmt_execute($stmt_info);
                $res_info = mysqli_stmt_get_result($stmt_info);
                if ($res_info) {
                    $info_u = mysqli_fetch_assoc($res_info);
                    mysqli_free_result($res_info);
                }
                mysqli_stmt_close($stmt_info);
            }

            $stmt_del_u = mysqli_prepare($db, 'DELETE FROM utilisateurs WHERE id = ?');
            if ($stmt_del_u) {
                mysqli_stmt_bind_param($stmt_del_u, 'i', $target_id);
                if (mysqli_stmt_execute($stmt_del_u)) {
                    $label_u = $info_u ? ($info_u['pseudo'] . ' / ' . $info_u['email']) : ('ID #' . $target_id);
                    bioscope_enregistrer_activite(
                        $db,
                        $admin_courant_id,
                        (string) ($_SESSION['pseudo'] ?? 'Admin'),
                        'Suppression du compte ' . $label_u
                    );
                    $succes = 'Le compte utilisateur a bien été supprimé.';
                } else {
                    $erreurs[] = 'Erreur lors de la suppression du compte.';
                }
                mysqli_stmt_close($stmt_del_u);
            }
        }
    }
}

$accueil_contenu = $db ? bioscope_get_accueil_contenu($db) : bioscope_get_accueil_contenu_defaut();
$categories = $db ? bioscope_get_categories($db) : [];
$tags = $db ? bioscope_get_tags($db) : [];
$fiches = $db ? bioscope_get_fiches($db) : [];
$quiz_questions = $db ? bioscope_get_quiz_questions($db) : [];
$utilisateurs = $db ? bioscope_get_utilisateurs($db) : [];
$activites_log = $db ? bioscope_get_dernieres_activites($db, 15) : [];
$revision_cookie = bioscope_lire_cookie_revision();

$fiche_edition = null;
if ($db && isset($_GET['edit_fiche'])) {
    $edit_id = (int) $_GET['edit_fiche'];
    foreach ($fiches as $f) {
        if ((int) $f['id'] === $edit_id) {
            $fiche_edition = $f;
            break;
        }
    }
}

$question_edition = null;
if ($db && isset($_GET['edit_quiz'])) {
    $edit_qid = (int) $_GET['edit_quiz'];
    foreach ($quiz_questions as $qq) {
        if ((int) $qq['id'] === $edit_qid) {
            $question_edition = $qq;
            break;
        }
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
    <title>Administration — BioScope</title>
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
                <a href="reviser.php">Fiches à réviser (<?= count($revision_cookie) ?>)</a>
                <a href="quiz.php">Mini-Quiz</a>
                <a href="compte.php">Mon compte (<?= e($_SESSION['pseudo']) ?>)</a>
                <a href="admin.php" class="active">Administration</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <h1>Administration BioScope</h1>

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

        <!-- 0. CONTENU DE LA PAGE D'ACCUEIL -->
        <section class="card">
            <h2>Contenu de la page d'Accueil</h2>
            <p class="section-intro">Modifiez ici les textes éditoriaux affichés sur <code>index.php</code>.</p>

            <form method="post" action="admin.php" class="form-stack">
                <input type="hidden" name="action" value="accueil_modifier">

                <label>Badge / Sur-titre de la bannière
                    <input type="text" name="kicker" value="<?= e($accueil_contenu['kicker']) ?>" required>
                </label>

                <label>Titre principal de l'accueil
                    <input type="text" name="titre_hero" value="<?= e($accueil_contenu['titre_hero']) ?>" required>
                </label>

                <label>Texte d'introduction principal
                    <textarea name="texte_hero" rows="3" required><?= e($accueil_contenu['texte_hero']) ?></textarea>
                </label>

                <label>Titre de la section « 3 étapes »
                    <input type="text" name="titre_etapes" value="<?= e($accueil_contenu['titre_etapes']) ?>" required>
                </label>

                <label>Phrase d'introduction des étapes
                    <input type="text" name="intro_etapes" value="<?= e($accueil_contenu['intro_etapes']) ?>" required>
                </label>

                <label>Titre de la section « Domaines d'échelle »
                    <input type="text" name="titre_domaines" value="<?= e($accueil_contenu['titre_domaines']) ?>" required>
                </label>

                <label>Phrase d'introduction des domaines
                    <input type="text" name="intro_domaines" value="<?= e($accueil_contenu['intro_domaines']) ?>" required>
                </label>

                <label>Titre de l'encart d'inscription / communauté
                    <input type="text" name="titre_cta" value="<?= e($accueil_contenu['titre_cta']) ?>" required>
                </label>

                <label>Texte de l'encart d'inscription / communauté
                    <textarea name="texte_cta" rows="2" required><?= e($accueil_contenu['texte_cta']) ?></textarea>
                </label>

                <div class="actions-row">
                    <button type="submit" class="btn btn-primary">Enregistrer le contenu de l'accueil</button>
                </div>
            </form>
        </section>

        <!-- 1. CRUD CATÉGORIES -->
        <section class="card">
            <h2>Gestion des Catégories (CRUD)</h2>
            <form method="post" action="admin.php" class="inline-form">
                <input type="hidden" name="action" value="cat_ajouter">
                <input type="text" name="nom" placeholder="Nouvelle catégorie (ex: Moléculaire)" required>
                <button type="submit" class="btn btn-primary">Ajouter</button>
            </form>

            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nom</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><?= (int) $cat['id'] ?></td>
                            <td>
                                <form method="post" action="admin.php" class="inline-form">
                                    <input type="hidden" name="action" value="cat_modifier">
                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                    <input type="text" name="nom" value="<?= e($cat['nom']) ?>" required>
                                    <button type="submit" class="btn btn-secondary">Modifier</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="admin.php" onsubmit="return confirm('Supprimer cette catégorie et ses fiches associées ?');">
                                    <input type="hidden" name="action" value="cat_supprimer">
                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                    <button type="submit" class="btn btn-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- 2. GESTION DES TAGS (MANY-TO-MANY) -->
        <section class="card">
            <h2>Gestion des Tags (relation Many-to-Many)</h2>
            <form method="post" action="admin.php" class="inline-form">
                <input type="hidden" name="action" value="tag_ajouter">
                <input type="text" name="nom" placeholder="Nouveau tag (ex: Virus, Eucaryote)" required>
                <button type="submit" class="btn btn-primary">Ajouter le tag</button>
            </form>
            <div class="tags-list">
                <?php foreach ($tags as $t): ?>
                    <span class="tag-badge">
                        <?= e($t['nom']) ?>
                        <form method="post" action="admin.php" style="display:inline;">
                            <input type="hidden" name="action" value="tag_supprimer">
                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                            <button type="submit" class="tag-del" title="Supprimer">×</button>
                        </form>
                    </span>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 3. CRUD FICHES + IMAGE -->
        <section class="card">
            <h2><?= $fiche_edition ? 'Modifier la fiche #' . (int) $fiche_edition['id'] : 'Ajouter une Fiche du Vivant' ?></h2>
            <?php
            $tags_selectionnes = [];
            if ($fiche_edition) {
                foreach ($fiche_edition['tags'] as $tg) {
                    $tags_selectionnes[] = (int) $tg['id'];
                }
            }
            ?>
            <form method="post" action="admin.php" enctype="multipart/form-data" class="form-stack">
                <input type="hidden" name="action" value="<?= $fiche_edition ? 'fiche_modifier' : 'fiche_ajouter' ?>">
                <?php if ($fiche_edition): ?>
                    <input type="hidden" name="id" value="<?= (int) $fiche_edition['id'] ?>">
                <?php endif; ?>

                <label>Catégorie
                    <select name="categorie_id" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= ($fiche_edition && (int) $fiche_edition['categorie_id'] === (int) $cat['id']) ? 'selected' : '' ?>>
                                <?= e($cat['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Échelle (ex. Microscopique, Cellulaire, Organisme)
                    <input type="text" name="echelle" value="<?= e($fiche_edition['echelle'] ?? '') ?>" required>
                </label>

                <label>Titre
                    <input type="text" name="titre" value="<?= e($fiche_edition['titre'] ?? '') ?>" required>
                </label>

                <label>Taille (ex. ~2 µm)
                    <input type="text" name="taille" value="<?= e($fiche_edition['taille'] ?? '') ?>" required>
                </label>

                <label>Comparaison visuelle
                    <input type="text" name="comparaison" value="<?= e($fiche_edition['comparaison'] ?? '') ?>" required>
                </label>

                <label>Anecdote scientifique
                    <textarea name="anecdote" rows="3" required><?= e($fiche_edition['anecdote'] ?? '') ?></textarea>
                </label>

                <label>Image illustrative (JPG, PNG, WEBP, GIF — max 3 Mo)
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                </label>

                <?php if ($fiche_edition && !empty($fiche_edition['image_path'])): ?>
                    <div class="current-img-box">
                        <img src="<?= e($fiche_edition['image_path']) ?>" alt="<?= e($fiche_edition['titre']) ?>" class="admin-thumb">
                        <label class="checkbox-item">
                            <input type="checkbox" name="supprimer_image" value="1">
                            Supprimer l'image actuelle
                        </label>
                    </div>
                <?php endif; ?>

                <fieldset>
                    <legend>Tags associés (Many-to-Many)</legend>
                    <div class="checkbox-grid">
                        <?php foreach ($tags as $t): ?>
                            <label class="checkbox-item">
                                <input type="checkbox" name="tags[]" value="<?= (int) $t['id'] ?>" <?= in_array((int) $t['id'], $tags_selectionnes, true) ? 'checked' : '' ?>>
                                <?= e($t['nom']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="actions-row">
                    <button type="submit" class="btn btn-primary"><?= $fiche_edition ? 'Enregistrer les modifications' : 'Créer la fiche' ?></button>
                    <?php if ($fiche_edition): ?>
                        <a href="admin.php" class="btn btn-secondary">Annuler</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="card">
            <h2>Liste des Fiches existantes</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Aperçu</th>
                        <th>Titre</th>
                        <th>Catégorie</th>
                        <th>Échelle</th>
                        <th>Tags</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fiches as $f): ?>
                        <tr>
                            <td><?= (int) $f['id'] ?></td>
                            <td>
                                <?php if (!empty($f['image_path'])): ?>
                                    <img src="<?= e($f['image_path']) ?>" alt="<?= e($f['titre']) ?>" class="admin-thumb">
                                <?php else: ?>
                                    <span class="muted-text">Aucune</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($f['titre']) ?></td>
                            <td><?= e($f['categorie_nom']) ?></td>
                            <td><?= e($f['echelle']) ?></td>
                            <td>
                                <?php foreach ($f['tags'] as $tg): ?>
                                    <span class="tag-badge"><?= e($tg['nom']) ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td class="actions-cell">
                                <a href="admin.php?edit_fiche=<?= (int) $f['id'] ?>" class="btn btn-secondary">Éditer</a>
                                <form method="post" action="admin.php" onsubmit="return confirm('Supprimer cette fiche ?');" style="display:inline;">
                                    <input type="hidden" name="action" value="fiche_supprimer">
                                    <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                                    <button type="submit" class="btn btn-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- 4. GESTION DES QUESTIONS DU QUIZ -->
        <section class="card">
            <h2><?= $question_edition ? 'Modifier la question #' . (int) $question_edition['id'] : 'Ajouter une Question au Mini-Quiz' ?></h2>
            <form method="post" action="admin.php" class="form-stack">
                <input type="hidden" name="action" value="<?= $question_edition ? 'quiz_modifier' : 'quiz_ajouter' ?>">
                <?php if ($question_edition): ?>
                    <input type="hidden" name="id" value="<?= (int) $question_edition['id'] ?>">
                <?php endif; ?>

                <label>Question
                    <input type="text" name="question" value="<?= e($question_edition['question'] ?? '') ?>" required>
                </label>

                <label>Choix A
                    <input type="text" name="choix_a" value="<?= e($question_edition['choix_a'] ?? '') ?>" required>
                </label>

                <label>Choix B
                    <input type="text" name="choix_b" value="<?= e($question_edition['choix_b'] ?? '') ?>" required>
                </label>

                <label>Choix C
                    <input type="text" name="choix_c" value="<?= e($question_edition['choix_c'] ?? '') ?>" required>
                </label>

                <label>Bonne réponse
                    <?php $rep_actuelle = $question_edition['bonne_reponse'] ?? 'a'; ?>
                    <select name="bonne_reponse" required>
                        <option value="a" <?= $rep_actuelle === 'a' ? 'selected' : '' ?>>Choix A</option>
                        <option value="b" <?= $rep_actuelle === 'b' ? 'selected' : '' ?>>Choix B</option>
                        <option value="c" <?= $rep_actuelle === 'c' ? 'selected' : '' ?>>Choix C</option>
                    </select>
                </label>

                <div class="actions-row">
                    <button type="submit" class="btn btn-primary"><?= $question_edition ? 'Enregistrer la question' : 'Ajouter la question' ?></button>
                    <?php if ($question_edition): ?>
                        <a href="admin.php" class="btn btn-secondary">Annuler</a>
                    <?php endif; ?>
                </div>
            </form>

            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Question</th>
                        <th>Réponse</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($quiz_questions as $qq): ?>
                        <tr>
                            <td><?= (int) $qq['id'] ?></td>
                            <td><?= e($qq['question']) ?></td>
                            <td><strong><?= strtoupper(e($qq['bonne_reponse'])) ?></strong></td>
                            <td class="actions-cell">
                                <a href="admin.php?edit_quiz=<?= (int) $qq['id'] ?>" class="btn btn-secondary">Modifier</a>
                                <form method="post" action="admin.php" onsubmit="return confirm('Supprimer cette question ?');" style="display:inline;">
                                    <input type="hidden" name="action" value="quiz_supprimer">
                                    <input type="hidden" name="id" value="<?= (int) $qq['id'] ?>">
                                    <button type="submit" class="btn btn-danger">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <!-- 5. GESTION DES COMPTES UTILISATEURS & ACTIVITÉS -->
        <section class="card">
            <h2>Comptes inscrits &amp; Sécurité</h2>
            <p class="section-intro">Les mots de passe sont volontairement masqués. Vous pouvez envoyer une réinitialisation par e-mail ou supprimer un compte.</p>

            <table class="table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Pseudo</th>
                        <th>E-mail</th>
                        <th>Rôle</th>
                        <th>Mot de passe</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($utilisateurs as $u): ?>
                        <?php $uid = (int) $u['id']; ?>
                        <tr>
                            <td><?= $uid ?></td>
                            <td>
                                <?= e($u['pseudo']) ?>
                                <?php if ($uid === (int) ($_SESSION['user_id'] ?? 0)): ?>
                                    <span class="badge-cat">Vous (actif)</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($u['email']) ?></td>
                            <td><?= e($u['role']) ?></td>
                            <td><span class="muted-text">••••••••••••</span></td>
                            <td class="actions-cell">
                                <form method="post" action="admin.php" style="display:inline;" onsubmit="return confirm('Envoyer un nouveau mot de passe par e-mail à <?= e($u['email']) ?> ?');">
                                    <input type="hidden" name="action" value="user_reset_mdp">
                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                    <button type="submit" class="btn btn-secondary">Reset MDP (Email)</button>
                                </form>

                                <?php if ($uid !== (int) ($_SESSION['user_id'] ?? 0)): ?>
                                    <form method="post" action="admin.php" style="display:inline;" onsubmit="return confirm('Supprimer définitivement ce compte ?');">
                                        <input type="hidden" name="action" value="user_supprimer">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <button type="submit" class="btn btn-danger">Supprimer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h3>Journal récent des activités d'administration</h3>
            <?php if (empty($activites_log)): ?>
                <p class="muted-text">Aucune activité enregistrée pour le moment.</p>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Auteur</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activites_log as $act): ?>
                            <tr>
                                <td><?= e($act['created_at']) ?></td>
                                <td><?= e($act['pseudo']) ?></td>
                                <td><?= e($act['action_texte']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>