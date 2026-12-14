<?php
require_once __DIR__ . '/db.php';

$messages = [];
$has_error = false;

$conn = bioscope_connect_server();
if (!$conn) {
    $has_error = true;
    $messages[] = 'Impossible de joindre le serveur MySQL. Vérifiez que MySQL est démarré dans Laragon.';
} else {
    $sql_db = 'CREATE DATABASE IF NOT EXISTS `' . mysqli_real_escape_string($conn, DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    if (!mysqli_query($conn, $sql_db)) {
        $has_error = true;
        $messages[] = 'Erreur lors de la création de la base de données.';
    }
    mysqli_close($conn);
}

if (!$has_error) {
    $db = bioscope_connect_db();
    if (!$db) {
        $has_error = true;
        $messages[] = 'Impossible de se connecter à la base de données sélectionnée.';
    } else {
        $queries = [
            "CREATE TABLE IF NOT EXISTS categories (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(100) NOT NULL UNIQUE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS fiches (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                categorie_id INT UNSIGNED NOT NULL,
                echelle VARCHAR(100) NOT NULL,
                titre VARCHAR(150) NOT NULL,
                taille VARCHAR(100) NOT NULL,
                comparaison VARCHAR(255) NOT NULL,
                anecdote TEXT NOT NULL,
                CONSTRAINT fk_fiches_categorie
                    FOREIGN KEY (categorie_id) REFERENCES categories(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS tags (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(80) NOT NULL UNIQUE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS fiche_tag (
                fiche_id INT UNSIGNED NOT NULL,
                tag_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (fiche_id, tag_id),
                CONSTRAINT fk_ft_fiche
                    FOREIGN KEY (fiche_id) REFERENCES fiches(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_ft_tag
                    FOREIGN KEY (tag_id) REFERENCES tags(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS utilisateurs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                pseudo VARCHAR(80) NOT NULL,
                email VARCHAR(150) NOT NULL UNIQUE,
                mot_de_passe VARCHAR(255) NOT NULL,
                role ENUM('user', 'admin') NOT NULL DEFAULT 'user'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($queries as $sql) {
            if (!mysqli_query($db, $sql)) {
                $has_error = true;
                $messages[] = 'Erreur lors de la création d\'une table.';
                break;
            }
        }

        // Données initiales si categories est vide
        if (!$has_error) {
            $res_cat = mysqli_query($db, 'SELECT COUNT(*) AS total FROM categories');
            $row_cat = $res_cat ? mysqli_fetch_assoc($res_cat) : ['total' => 0];
            if ($res_cat) {
                mysqli_free_result($res_cat);
            }

            if ((int) $row_cat['total'] === 0) {
                mysqli_query($db, "INSERT INTO categories (nom) VALUES ('Microscopique'), ('Cellulaire'), ('Organisme')");
                mysqli_query($db, "INSERT INTO tags (nom) VALUES ('ADN'), ('Bactérie'), ('Plante'), ('Échelle nanométrique')");

                $stmt_fiche = mysqli_prepare($db, 'INSERT INTO fiches (categorie_id, echelle, titre, taille, comparaison, anecdote) VALUES (?, ?, ?, ?, ?, ?)');
                if ($stmt_fiche) {
                    $cat1 = 1;
                    $ech1 = 'Microscopique';
                    $tit1 = 'Bactérie Escherichia coli';
                    $tai1 = '~2 µm';
                    $cmp1 = 'Environ 40 fois plus petite que l\'épaisseur d\'un cheveu humain';
                    $ane1 = 'Elle se divise en environ 20 minutes dans des conditions idéales.';
                    mysqli_stmt_bind_param($stmt_fiche, 'isssss', $cat1, $ech1, $tit1, $tai1, $cmp1, $ane1);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche1_id = mysqli_insert_id($db);

                    $cat2 = 2;
                    $ech2 = 'Cellulaire';
                    $tit2 = 'Cellule végétale de feuille';
                    $tai2 = '~30 µm';
                    $cmp2 = 'Comparable à un grain de pollen fin';
                    $ane2 = 'Sa paroi cellulosique lui donne sa rigidité et permet la turgescence.';
                    mysqli_stmt_bind_param($stmt_fiche, 'isssss', $cat2, $ech2, $tit2, $tai2, $cmp2, $ane2);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche2_id = mysqli_insert_id($db);

                    $cat3 = 3;
                    $ech3 = 'Organisme';
                    $tit3 = 'Séquoia géant';
                    $tai3 = '~80 à 100 m';
                    $cmp3 = 'Plus haut qu\'un immeuble de 25 étages';
                    $ane3 = 'Son écorce épaisse et riche en tanins résiste naturellement au feu.';
                    mysqli_stmt_bind_param($stmt_fiche, 'isssss', $cat3, $ech3, $tit3, $tai3, $cmp3, $ane3);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche3_id = mysqli_insert_id($db);

                    mysqli_stmt_close($stmt_fiche);

                    // Associations many-to-many
                    $stmt_ft = mysqli_prepare($db, 'INSERT IGNORE INTO fiche_tag (fiche_id, tag_id) VALUES (?, ?)');
                    if ($stmt_ft) {
                        $pairs = [
                            [$fiche1_id, 1],
                            [$fiche1_id, 2],
                            [$fiche2_id, 3],
                            [$fiche3_id, 3]
                        ];
                        foreach ($pairs as $pair) {
                            $f_id = (int) $pair[0];
                            $t_id = (int) $pair[1];
                            mysqli_stmt_bind_param($stmt_ft, 'ii', $f_id, $t_id);
                            mysqli_stmt_execute($stmt_ft);
                        }
                        mysqli_stmt_close($stmt_ft);
                    }
                }
                $messages[] = 'Catégories, tags et fiches d\'exemple insérés.';
            }

            // Compte admin par défaut s'il n'existe pas encore
            $check_admin = mysqli_prepare($db, 'SELECT id FROM utilisateurs WHERE email = ? LIMIT 1');
            if ($check_admin) {
                $admin_email = 'admin@bioscope.local';
                mysqli_stmt_bind_param($check_admin, 's', $admin_email);
                mysqli_stmt_execute($check_admin);
                mysqli_stmt_store_result($check_admin);
                if (mysqli_stmt_num_rows($check_admin) === 0) {
                    $ins_admin = mysqli_prepare($db, 'INSERT INTO utilisateurs (pseudo, email, mot_de_passe, role) VALUES (?, ?, ?, ?)');
                    if ($ins_admin) {
                        $pseudo = 'AdminBioScope';
                        $hash = password_hash('Admin123!', PASSWORD_DEFAULT);
                        $role = 'admin';
                        mysqli_stmt_bind_param($ins_admin, 'ssss', $pseudo, $admin_email, $hash, $role);
                        mysqli_stmt_execute($ins_admin);
                        mysqli_stmt_close($ins_admin);
                        $messages[] = 'Compte admin créé (admin@bioscope.local / Admin123!).';
                    }
                }
                mysqli_stmt_close($check_admin);
            }

            if (!$has_error) {
                $messages[] = 'Installation terminée avec succès.';
            }
        }
        mysqli_close($db);
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Installation — BioScope</title>
</head>
<body>
    <h1>Initialisation de BioScope</h1>
    <ul>
        <?php foreach ($messages as $msg): ?>
            <li><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></li>
        <?php endforeach; ?>
    </ul>
    <p><a href="index.php">Aller à la page principale</a></p>
</body>
</html>