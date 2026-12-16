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
                image_path VARCHAR(255) DEFAULT NULL,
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS quiz_questions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                question TEXT NOT NULL,
                choix_a VARCHAR(255) NOT NULL,
                choix_b VARCHAR(255) NOT NULL,
                choix_c VARCHAR(255) NOT NULL,
                bonne_reponse ENUM('a', 'b', 'c') NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS quiz_reponses_utilisateur (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                utilisateur_id INT UNSIGNED NOT NULL,
                question_id INT UNSIGNED NOT NULL,
                reponse_choisie ENUM('a', 'b', 'c') NOT NULL,
                est_correcte TINYINT(1) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_user_question (utilisateur_id, question_id),
                CONSTRAINT fk_qr_user
                    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_qr_question
                    FOREIGN KEY (question_id) REFERENCES quiz_questions(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS revisions_utilisateur (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                utilisateur_id INT UNSIGNED NOT NULL,
                fiche_id INT UNSIGNED NOT NULL,
                statut VARCHAR(30) NOT NULL DEFAULT 'À revoir',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_user_fiche (utilisateur_id, fiche_id),
                CONSTRAINT fk_rev_user
                    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
                    ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_rev_fiche
                    FOREIGN KEY (fiche_id) REFERENCES fiches(id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS activites_log (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED DEFAULT NULL,
                pseudo VARCHAR(80) NOT NULL,
                action_texte VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($queries as $sql) {
            if (!mysqli_query($db, $sql)) {
                $has_error = true;
                $messages[] = 'Erreur lors de la création d\'une table.';
                break;
            }
        }

        // Si la table fiches existait déjà sans image_path, ajoute la colonne proprement
        if (!$has_error) {
            $res_col = mysqli_query($db, "SHOW COLUMNS FROM fiches LIKE 'image_path'");
            if ($res_col) {
                $col_exists = mysqli_num_rows($res_col) > 0;
                mysqli_free_result($res_col);
                if (!$col_exists) {
                    mysqli_query($db, 'ALTER TABLE fiches ADD COLUMN image_path VARCHAR(255) DEFAULT NULL AFTER anecdote');
                }
            }
        }

        // Dossier uploads
        if (!$has_error) {
            $upload_dir = __DIR__ . '/uploads';
            if (!is_dir($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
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

                $stmt_fiche = mysqli_prepare($db, 'INSERT INTO fiches (categorie_id, echelle, titre, taille, comparaison, anecdote, image_path) VALUES (?, ?, ?, ?, ?, ?, ?)');
                if ($stmt_fiche) {
                    $cat1 = 1;
                    $ech1 = 'Microscopique';
                    $tit1 = 'Bactérie Escherichia coli';
                    $tai1 = '~2 µm';
                    $cmp1 = 'Environ 40 fois plus petite que l\'épaisseur d\'un cheveu humain';
                    $ane1 = 'Elle se divise en environ 20 minutes dans des conditions idéales.';
                    $img1 = null;
                    mysqli_stmt_bind_param($stmt_fiche, 'issssss', $cat1, $ech1, $tit1, $tai1, $cmp1, $ane1, $img1);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche1_id = mysqli_insert_id($db);

                    $cat2 = 2;
                    $ech2 = 'Cellulaire';
                    $tit2 = 'Cellule végétale de feuille';
                    $tai2 = '~30 µm';
                    $cmp2 = 'Comparable à un grain de pollen fin';
                    $ane2 = 'Sa paroi cellulosique lui donne sa rigidité et permet la turgescence.';
                    $img2 = null;
                    mysqli_stmt_bind_param($stmt_fiche, 'issssss', $cat2, $ech2, $tit2, $tai2, $cmp2, $ane2, $img2);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche2_id = mysqli_insert_id($db);

                    $cat3 = 3;
                    $ech3 = 'Organisme';
                    $tit3 = 'Séquoia géant';
                    $tai3 = '~80 à 100 m';
                    $cmp3 = 'Plus haut qu\'un immeuble de 25 étages';
                    $ane3 = 'Son écorce épaisse et riche en tanins résiste naturellement au feu.';
                    $img3 = null;
                    mysqli_stmt_bind_param($stmt_fiche, 'issssss', $cat3, $ech3, $tit3, $tai3, $cmp3, $ane3, $img3);
                    mysqli_stmt_execute($stmt_fiche);
                    $fiche3_id = mysqli_insert_id($db);

                    mysqli_stmt_close($stmt_fiche);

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

            // Questions initiales du quiz si quiz_questions est vide
            $res_q = mysqli_query($db, 'SELECT COUNT(*) AS total FROM quiz_questions');
            $row_q = $res_q ? mysqli_fetch_assoc($res_q) : ['total' => 0];
            if ($res_q) {
                mysqli_free_result($res_q);
            }

            if ((int) $row_q['total'] === 0) {
                $stmt_q = mysqli_prepare($db, 'INSERT INTO quiz_questions (question, choix_a, choix_b, choix_c, bonne_reponse) VALUES (?, ?, ?, ?, ?)');
                if ($stmt_q) {
                    $questions_init = [
                        ['Quelle est l\'ordre de grandeur de la bactérie Escherichia coli ?', 'Environ 2 µm', 'Environ 2 cm', 'Environ 2 m', 'a'],
                        ['À quelle échelle appartient une cellule végétale de feuille (~30 µm) ?', 'Organisme', 'Cellulaire', 'Planétaire', 'b'],
                        ['Quelle hauteur peut atteindre un Séquoia géant ?', '80 à 100 cm', '8 à 10 m', '80 à 100 m', 'c']
                    ];
                    foreach ($questions_init as $qi) {
                        $qq = $qi[0];
                        $ca = $qi[1];
                        $cb = $qi[2];
                        $cc = $qi[3];
                        $br = $qi[4];
                        mysqli_stmt_bind_param($stmt_q, 'sssss', $qq, $ca, $cb, $cc, $br);
                        mysqli_stmt_execute($stmt_q);
                    }
                    mysqli_stmt_close($stmt_q);
                    $messages[] = 'Questions initiales du mini-quiz insérées.';
                }
            }

            // Contenu initial de la page d'accueil si accueil_contenu est vide
            $res_acc = mysqli_query($db, 'SELECT COUNT(*) AS total FROM accueil_contenu');
            $row_acc = $res_acc ? mysqli_fetch_assoc($res_acc) : ['total' => 0];
            if ($res_acc) {
                mysqli_free_result($res_acc);
            }

            if ((int) $row_acc['total'] === 0) {
                $stmt_acc = mysqli_prepare($db, 'INSERT INTO accueil_contenu (id, kicker, titre_hero, texte_hero, titre_etapes, intro_etapes, titre_domaines, intro_domaines, titre_cta, texte_cta) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                if ($stmt_acc) {
                    $acc_id = 1;
                    $acc_kicker = 'Plateforme éducative de biologie';
                    $acc_titre_hero = 'Du micromètre au mètre : visualisez les ordres de grandeur du vivant';
                    $acc_texte_hero = 'En biologie, il est souvent difficile d\'imaginer la taille réelle d\'une bactérie, d\'une cellule végétale ou d\'un organisme géant. BioScope vous aide à situer chaque structure biologique grâce à des repères visuels concrets, des comparaisons du quotidien et des outils de révision interactifs.';
                    $acc_titre_etapes = 'Une approche simple pour apprendre et retenir';
                    $acc_intro_etapes = 'BioScope est conçu comme un compagnon de révision progressif en trois étapes :';
                    $acc_titre_domaines = 'Parcourir par domaine d\'échelle';
                    $acc_intro_domaines = 'Choisissez un niveau d\'observation pour accéder directement aux fiches correspondantes :';
                    $acc_titre_cta = 'Envie de rejoindre la communauté BioScope ?';
                    $acc_texte_cta = 'Créez votre espace personnel en quelques secondes pour enregistrer votre profil et recevoir votre confirmation par e-mail.';

                    mysqli_stmt_bind_param(
                        $stmt_acc,
                        'isssssssss',
                        $acc_id,
                        $acc_kicker,
                        $acc_titre_hero,
                        $acc_texte_hero,
                        $acc_titre_etapes,
                        $acc_intro_etapes,
                        $acc_titre_domaines,
                        $acc_intro_domaines,
                        $acc_titre_cta,
                        $acc_texte_cta
                    );
                    mysqli_stmt_execute($stmt_acc);
                    mysqli_stmt_close($stmt_acc);
                    $messages[] = 'Contenu initial de la page d\'accueil inséré.';
                }
            }

            // Compte admin par défaut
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
                $messages[] = 'Installation / mise à jour terminée avec succès.';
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