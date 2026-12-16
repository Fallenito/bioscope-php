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
$admin_id = (int) ($_SESSION['user_id'] ?? 0);
$admin_pseudo = (string) ($_SESSION['pseudo'] ?? 'Admin');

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

    if ($action === 'accueil_modifier') {
        $champs = ['kicker', 'titre_hero', 'texte_hero', 'titre_etapes', 'intro_etapes', 'titre_domaines', 'intro_domaines', 'titre_cta', 'texte_cta'];
        $valeurs = [];
        foreach ($champs as $ch) {
            $val = trim($_POST[$ch] ?? '');
            if ($val === '') {
                $erreurs[] = 'Tous les champs du contenu de l\'accueil sont obligatoires.';
                break;
            }
            $valeurs[] = $val;
        }

        if (empty($erreurs)) {
            $sql_acc = 'INSERT INTO accueil_contenu (id, kicker, titre_hero, texte_hero, titre_etapes, intro_etapes, titre_domaines, intro_domaines, titre_cta, texte_cta)
                        VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            kicker = VALUES(kicker), titre_hero = VALUES(titre_hero), texte_hero = VALUES(texte_hero),
                            titre_etapes = VALUES(titre_etapes), intro_etapes = VALUES(intro_etapes),
                            titre_domaines = VALUES(titre_domaines), intro_domaines = VALUES(intro_domaines),
                            titre_cta = VALUES(titre_cta), texte_cta = VALUES(texte_cta)';
            $stmt = mysqli_prepare($db, $sql_acc);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssssss', $valeurs[0], $valeurs[1], $valeurs[2], $valeurs[3], $valeurs[4], $valeurs[5], $valeurs[6], $valeurs[7], $valeurs[8]);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Le contenu de la page d\'accueil a été mis à jour.';
                    bioscope_enregistrer_activite($db, $admin_id, $admin_pseudo, 'Mise à jour du contenu éditorial de l\'accueil');
                } else {
                    $erreurs[] = 'Erreur lors de la mise à jour de l\'accueil.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    } elseif ($action === 'cat_ajouter') {
        $nom = trim($_POST['nom'] ?? '');
        if ($nom === '') {
            $erreurs[] = 'Le nom de la catégorie est obligatoire.';
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO categories (nom) VALUES (?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $nom);
                $succes = mysqli_stmt_execute($stmt) ? 'Catégorie ajoutée.' : '';
                if ($succes === '') {
                    $erreurs[] = 'Erreur : cette catégorie existe peut-être déjà.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    } elseif ($action === 'cat_modifier') {
        $id = (int) ($_POST['id'] ?? 0);
        $nom = trim($_POST['nom'] ?? '');
        if ($id <= 0 || $nom === '') {
            $erreurs[] = 'Données invalides pour la catégorie.';
        } else {
            $stmt = mysqli_prepare($db, 'UPDATE categories SET nom = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'si', $nom, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Catégorie mise à jour.';
                } else {
                    $erreurs[] = 'Erreur lors de la mise à jour.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    } elseif ($action === 'cat_supprimer') {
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
    } elseif ($action === 'tag_ajouter') {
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
    } elseif ($action === 'tag_supprimer') {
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
    } elseif ($action === 'fiche_ajouter' || $action === 'fiche_modifier') {
        $est_modif = ($action === 'fiche_modifier');
        $id = $est_modif ? (int) ($_POST['id'] ?? 0) : 0;
        $categorie_id = (int) ($_POST['categorie_id'] ?? 0);
        $echelle = trim($_POST['echelle'] ?? '');
        $titre = trim($_POST['titre'] ?? '');
        $taille = trim($_POST['taille'] ?? '');
        $comparaison = trim($_POST['comparaison'] ?? '');
        $anecdote = trim($_POST['anecdote'] ?? '');
        $supprimer_img = !empty($_POST['supprimer_image']);
        $tag_ids = is_array($_POST['tags'] ?? null) ? $_POST['tags'] : [];

        $ancienne_image = $est_modif ? bioscope_get_image_fiche($db, $id) : null;
        $erreur_img = '';
        $nouvelle_image = !empty($_FILES['image']) ? bioscope_uploader_image_fiche($_FILES['image'], $erreur_img) : null;
        if ($erreur_img !== '') {
            $erreurs[] = $erreur_img;
        }
        if (($est_modif && $id <= 0) || $categorie_id <= 0 || $echelle === '' || $titre === '' || $taille === '' || $comparaison === '' || $anecdote === '') {
            $erreurs[] = 'Tous les champs de la fiche sont obligatoires.';
        }

        if (empty($erreurs)) {
            if ($est_modif) {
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
                        bioscope_synchroniser_tags_fiche($db, $id, $tag_ids);
                        $succes = 'Fiche mise à jour.';
                    } else {
                        $erreurs[] = 'Erreur lors de la modification.';
                    }
                    mysqli_stmt_close($stmt);
                }
            } else {
                $stmt = mysqli_prepare($db, 'INSERT INTO fiches (categorie_id, echelle, titre, taille, comparaison, anecdote, image_path) VALUES (?, ?, ?, ?, ?, ?, ?)');
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'issssss', $categorie_id, $echelle, $titre, $taille, $comparaison, $anecdote, $nouvelle_image);
                    if (mysqli_stmt_execute($stmt)) {
                        bioscope_synchroniser_tags_fiche($db, (int) mysqli_insert_id($db), $tag_ids);
                        $succes = 'Fiche créée avec succès.';
                    } else {
                        bioscope_supprimer_fichier_image($nouvelle_image);
                        $erreurs[] = 'Erreur lors de la création.';
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        } else {
            bioscope_supprimer_fichier_image($nouvelle_image);
        }
    } elseif ($action === 'fiche_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $img_a_suppr = bioscope_get_image_fiche($db, $id);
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
    } elseif ($action === 'quiz_ajouter' || $action === 'quiz_modifier') {
        $est_modif = ($action === 'quiz_modifier');
        $id = $est_modif ? (int) ($_POST['id'] ?? 0) : 0;
        $question = trim($_POST['question'] ?? '');
        $choix_a = trim($_POST['choix_a'] ?? '');
        $choix_b = trim($_POST['choix_b'] ?? '');
        $choix_c = trim($_POST['choix_c'] ?? '');
        $bonne = $_POST['bonne_reponse'] ?? 'a';

        if (($est_modif && $id <= 0) || $question === '' || $choix_a === '' || $choix_b === '' || $choix_c === '' || !in_array($bonne, ['a', 'b', 'c'], true)) {
            $erreurs[] = 'Veuillez remplir la question, les 3 choix et la bonne réponse.';
        } elseif ($est_modif) {
            $stmt = mysqli_prepare($db, 'UPDATE quiz_questions SET question = ?, choix_a = ?, choix_b = ?, choix_c = ?, bonne_reponse = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssi', $question, $choix_a, $choix_b, $choix_c, $bonne, $id);
                $succes = mysqli_stmt_execute($stmt) ? 'Question mise à jour.' : '';
                mysqli_stmt_close($stmt);
            }
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO quiz_questions (question, choix_a, choix_b, choix_c, bonne_reponse) VALUES (?, ?, ?, ?, ?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssss', $question, $choix_a, $choix_b, $choix_c, $bonne);
                $succes = mysqli_stmt_execute($stmt) ? 'Question ajoutée au quiz.' : '';
                mysqli_stmt_close($stmt);
            }
        }
    } elseif ($action === 'quiz_supprimer') {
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
    } elseif ($action === 'user_reset_mdp') {
        $target_id = (int) ($_POST['user_id'] ?? 0);
        $stmt_u = $target_id > 0 ? mysqli_prepare($db, 'SELECT id, pseudo, email FROM utilisateurs WHERE id = ? LIMIT 1') : null;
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
                    $corps_reset = "Bonjour {$cible['pseudo']},\n\nVoici votre nouveau mot de passe temporaire sur BioScope : {$nouveau_mdp}";
                    $mail_ok = bioscope_envoyer_mail_smtp($cible['email'], 'Réinitialisation de votre mot de passe — BioScope', $corps_reset);
                    bioscope_enregistrer_activite($db, $admin_id, $admin_pseudo, 'Reset mot de passe envoyé à ' . $cible['pseudo'] . ' (' . $cible['email'] . ')');
                    $succes = $mail_ok
                        ? 'Nouveau mot de passe envoyé par e-mail à ' . $cible['email'] . '.'
                        : 'Mot de passe mis à jour en base, mais SMTP local non joignable.';
                }
                mysqli_stmt_close($stmt_upd);
            }
        }
    } elseif ($action === 'user_supprimer') {
        $target_id = (int) ($_POST['user_id'] ?? 0);
        if ($target_id <= 0) {
            $erreurs[] = 'Compte invalide.';
        } elseif ($target_id === $admin_id) {
            $erreurs[] = 'Vous ne pouvez pas supprimer votre propre compte administrateur actif.';
        } else {
            $stmt_del_u = mysqli_prepare($db, 'DELETE FROM utilisateurs WHERE id = ?');
            if ($stmt_del_u) {
                mysqli_stmt_bind_param($stmt_del_u, 'i', $target_id);
                if (mysqli_stmt_execute($stmt_del_u)) {
                    bioscope_enregistrer_activite($db, $admin_id, $admin_pseudo, 'Suppression du compte #' . $target_id);
                    $succes = 'Le compte utilisateur a bien été supprimé.';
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
$revisions_compte = ($db && $admin_id > 0) ? bioscope_get_revisions_utilisateur($db, $admin_id) : [];

$fiche_edition = null;
if ($db && isset($_GET['edit_fiche'])) {
    foreach ($fiches as $f) {
        if ((int) $f['id'] === (int) $_GET['edit_fiche']) {
            $fiche_edition = $f;
            break;
        }
    }
}

$question_edition = null;
if ($db && isset($_GET['edit_quiz'])) {
    foreach ($quiz_questions as $qq) {
        if ((int) $qq['id'] === (int) $_GET['edit_quiz']) {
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
                <a href="reviser.php">Fiches à réviser (<?= count($revisions_compte) ?>)</a>
                <a href="quiz.php">Mini-Quiz</a>
                <a href="compte.php">Mon compte (<?= e($admin_pseudo) ?>)</a>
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

        <section class="card">
            <h2>Contenu de la page d'Accueil</h2>
            <form method="post" action="admin.php" class="form-stack">
                <input type="hidden" name="action" value="accueil_modifier">
                <label>Badge / Sur-titre <input type="text" name="kicker" value="<?= e($accueil_contenu['kicker']) ?>" required></label>
                <label>Titre principal <input type="text" name="titre_hero" value="<?= e($accueil_contenu['titre_hero']) ?>" required></label>
                <label>Texte d'introduction <textarea name="texte_hero" rows="3" required><?= e($accueil_contenu['texte_hero']) ?></textarea></label>
                <label>Titre « 3 étapes » <input type="text" name="titre_etapes" value="<?= e($accueil_contenu['titre_etapes']) ?>" required></label>
                <label>Intro étapes <input type="text" name="intro_etapes" value="<?= e($accueil_contenu['intro_etapes']) ?>" required></label>
                <label>Titre « Domaines d'échelle » <input type="text" name="titre_domaines" value="<?= e($accueil_contenu['titre_domaines']) ?>" required></label>
                <label>Intro domaines <input type="text" name="intro_domaines" value="<?= e($accueil_contenu['intro_domaines']) ?>" required></label>
                <label>Titre encart communauté <input type="text" name="titre_cta" value="<?= e($accueil_contenu['titre_cta']) ?>" required></label>
                <label>Texte encart communauté <textarea name="texte_cta" rows="2" required><?= e($accueil_contenu['texte_cta']) ?></textarea></label>
                <div class="actions-row">
                    <button type="submit" class="btn btn-primary">Enregistrer le contenu de l'accueil</button>
                </div>
            </form>
        </section>

        <section class="card">
            <h2>Gestion des Catégories (CRUD)</h2>
            <form method="post" action="admin.php" class="inline-form">
                <input type="hidden" name="action" value="cat_ajouter">
                <input type="text" name="nom" placeholder="Nouvelle catégorie (ex: Moléculaire)" required>
                <button type="submit" class="btn btn-primary">Ajouter</button>
            </form>
            <table class="table">
                <thead><tr><th>ID</th><th>Nom</th><th>Actions</th></tr></thead>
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

        <section class="card">
            <h2>Gestion des Tags (Many-to-Many)</h2>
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
                <label>Échelle <input type="text" name="echelle" value="<?= e($fiche_edition['echelle'] ?? '') ?>" required></label>
                <label>Titre <input type="text" name="titre" value="<?= e($fiche_edition['titre'] ?? '') ?>" required></label>
                <label>Taille <input type="text" name="taille" value="<?= e($fiche_edition['taille'] ?? '') ?>" required></label>
                <label>Comparaison visuelle <input type="text" name="comparaison" value="<?= e($fiche_edition['comparaison'] ?? '') ?>" required></label>
                <label>Anecdote scientifique <textarea name="anecdote" rows="3" required><?= e($fiche_edition['anecdote'] ?? '') ?></textarea></label>
                <label>Image illustrative (JPG, PNG, WEBP, GIF — max 3 Mo) <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"></label>

                <?php if ($fiche_edition && !empty($fiche_edition['image_path'])): ?>
                    <div class="current-img-box">
                        <img src="<?= e($fiche_edition['image_path']) ?>" alt="<?= e($fiche_edition['titre']) ?>" class="admin-thumb">
                        <label class="checkbox-item"><input type="checkbox" name="supprimer_image" value="1"> Supprimer l'image actuelle</label>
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
                <thead><tr><th>ID</th><th>Aperçu</th><th>Titre</th><th>Catégorie</th><th>Échelle</th><th>Tags</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($fiches as $f): ?>
                        <tr>
                            <td><?= (int) $f['id'] ?></td>
                            <td><?= !empty($f['image_path']) ? '<img src="' . e($f['image_path']) . '" alt="' . e($f['titre']) . '" class="admin-thumb">' : '<span class="muted-text">Aucune</span>' ?></td>
                            <td><?= e($f['titre']) ?></td>
                            <td><?= e($f['categorie_nom']) ?></td>
                            <td><?= e($f['echelle']) ?></td>
                            <td><?php foreach ($f['tags'] as $tg): ?><span class="tag-badge"><?= e($tg['nom']) ?></span><?php endforeach; ?></td>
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

        <section class="card">
            <h2><?= $question_edition ? 'Modifier la question #' . (int) $question_edition['id'] : 'Ajouter une Question au Mini-Quiz' ?></h2>
            <form method="post" action="admin.php" class="form-stack">
                <input type="hidden" name="action" value="<?= $question_edition ? 'quiz_modifier' : 'quiz_ajouter' ?>">
                <?php if ($question_edition): ?>
                    <input type="hidden" name="id" value="<?= (int) $question_edition['id'] ?>">
                <?php endif; ?>
                <label>Question <input type="text" name="question" value="<?= e($question_edition['question'] ?? '') ?>" required></label>
                <label>Choix A <input type="text" name="choix_a" value="<?= e($question_edition['choix_a'] ?? '') ?>" required></label>
                <label>Choix B <input type="text" name="choix_b" value="<?= e($question_edition['choix_b'] ?? '') ?>" required></label>
                <label>Choix C <input type="text" name="choix_c" value="<?= e($question_edition['choix_c'] ?? '') ?>" required></label>
                <label>Bonne réponse
                    <?php $rep = $question_edition['bonne_reponse'] ?? 'a'; ?>
                    <select name="bonne_reponse" required>
                        <option value="a" <?= $rep === 'a' ? 'selected' : '' ?>>Choix A</option>
                        <option value="b" <?= $rep === 'b' ? 'selected' : '' ?>>Choix B</option>
                        <option value="c" <?= $rep === 'c' ? 'selected' : '' ?>>Choix C</option>
                    </select>
                </label>
                <div class="actions-row">
                    <button type="submit" class="btn btn-primary"><?= $question_edition ? 'Enregistrer la question' : 'Ajouter la question' ?></button>
                    <?php if ($question_edition): ?><a href="admin.php" class="btn btn-secondary">Annuler</a><?php endif; ?>
                </div>
            </form>

            <table class="table">
                <thead><tr><th>ID</th><th>Question</th><th>Réponse</th><th>Actions</th></tr></thead>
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

        <section class="card">
            <h2>Comptes inscrits &amp; Sécurité</h2>
            <p class="section-intro">Les mots de passe sont masqués. Vous pouvez envoyer une réinitialisation par e-mail ou supprimer un compte.</p>

            <table class="table">
                <thead><tr><th>ID</th><th>Pseudo</th><th>E-mail</th><th>Rôle</th><th>Mot de passe</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($utilisateurs as $u): ?>
                        <?php $uid = (int) $u['id']; ?>
                        <tr>
                            <td><?= $uid ?></td>
                            <td><?= e($u['pseudo']) ?><?= $uid === $admin_id ? ' <span class="badge-cat">Vous</span>' : '' ?></td>
                            <td><?= e($u['email']) ?></td>
                            <td><?= e($u['role']) ?></td>
                            <td><span class="muted-text">••••••••••••</span></td>
                            <td class="actions-cell">
                                <form method="post" action="admin.php" style="display:inline;" onsubmit="return confirm('Envoyer un nouveau mot de passe par e-mail à <?= e($u['email']) ?> ?');">
                                    <input type="hidden" name="action" value="user_reset_mdp">
                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                    <button type="submit" class="btn btn-secondary">Reset MDP (Email)</button>
                                </form>
                                <?php if ($uid !== $admin_id): ?>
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

            <h3>Journal récent des activités</h3>
            <?php if (empty($activites_log)): ?>
                <p class="muted-text">Aucune activité enregistrée pour le moment.</p>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Date</th><th>Auteur</th><th>Action</th></tr></thead>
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