<?php
require_once __DIR__ . '/fonctions.php';
bioscope_demarrer_session();

// Protection stricte de la route admin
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

    /* --- CRUD FICHES + MANY-TO-MANY TAGS --- */
    if ($action === 'fiche_ajouter') {
        $categorie_id = (int) ($_POST['categorie_id'] ?? 0);
        $echelle = trim($_POST['echelle'] ?? '');
        $titre = trim($_POST['titre'] ?? '');
        $taille = trim($_POST['taille'] ?? '');
        $comparaison = trim($_POST['comparaison'] ?? '');
        $anecdote = trim($_POST['anecdote'] ?? '');
        $tag_ids = $_POST['tags'] ?? [];

        if ($categorie_id <= 0 || $echelle === '' || $titre === '' || $taille === '' || $comparaison === '' || $anecdote === '') {
            $erreurs[] = 'Tous les champs de la fiche sont obligatoires.';
        } else {
            $stmt = mysqli_prepare($db, 'INSERT INTO fiches (categorie_id, echelle, titre, taille, comparaison, anecdote) VALUES (?, ?, ?, ?, ?, ?)');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'isssss', $categorie_id, $echelle, $titre, $taille, $comparaison, $anecdote);
                if (mysqli_stmt_execute($stmt)) {
                    $nouvelle_fiche_id = mysqli_insert_id($db);
                    bioscope_synchroniser_tags_fiche($db, $nouvelle_fiche_id, is_array($tag_ids) ? $tag_ids : []);
                    $succes = 'Fiche créée avec ses tags.';
                } else {
                    $erreurs[] = 'Erreur lors de la création de la fiche.';
                }
                mysqli_stmt_close($stmt);
            }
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
        $tag_ids = $_POST['tags'] ?? [];

        if ($id <= 0 || $categorie_id <= 0 || $echelle === '' || $titre === '' || $taille === '' || $comparaison === '' || $anecdote === '') {
            $erreurs[] = 'Tous les champs sont requis pour modifier la fiche.';
        } else {
            $stmt = mysqli_prepare($db, 'UPDATE fiches SET categorie_id = ?, echelle = ?, titre = ?, taille = ?, comparaison = ?, anecdote = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'isssssi', $categorie_id, $echelle, $titre, $taille, $comparaison, $anecdote, $id);
                if (mysqli_stmt_execute($stmt)) {
                    bioscope_synchroniser_tags_fiche($db, $id, is_array($tag_ids) ? $tag_ids : []);
                    $succes = 'Fiche mise à jour.';
                } else {
                    $erreurs[] = 'Erreur lors de la modification de la fiche.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($action === 'fiche_supprimer') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = mysqli_prepare($db, 'DELETE FROM fiches WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    $succes = 'Fiche supprimée.';
                } else {
                    $erreurs[] = 'Impossible de supprimer cette fiche.';
                }
                mysqli_stmt_close($stmt);
            }
        }
    }
}

$categories = $db ? bioscope_get_categories($db) : [];
$tags = $db ? bioscope_get_tags($db) : [];
$fiches = $db ? bioscope_get_fiches($db) : [];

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
            <a href="index.php" class="logo">BioScope</a>
            <nav>
                <a href="index.php">Explorer</a>
                <a href="compte.php">Compte (<?= e($_SESSION['pseudo']) ?>)</a>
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

        <!-- 3. CRUD FICHES -->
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
            <form method="post" action="admin.php" class="form-stack">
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
                        <th>Titre</th>
                        <th>Catégorie</th>
                        <th>Échelle</th>
                        <th>Taille</th>
                        <th>Tags</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fiches as $f): ?>
                        <tr>
                            <td><?= (int) $f['id'] ?></td>
                            <td><?= e($f['titre']) ?></td>
                            <td><?= e($f['categorie_nom']) ?></td>
                            <td><?= e($f['echelle']) ?></td>
                            <td><?= e($f['taille']) ?></td>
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
    </main>
</body>
</html>