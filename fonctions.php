<?php
require_once __DIR__ . '/db.php';

function e(string $valeur): string {
    return htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8');
}

function bioscope_demarrer_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/* =========================
   IMAGES DE FICHES (ADMIN)
   ========================= */

function bioscope_uploader_image_fiche(array $fichier, string &$erreur): ?string {
    $erreur = '';
    if (!isset($fichier['error']) || $fichier['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK) {
        $erreur = 'Erreur lors du téléversement de l\'image.';
        return null;
    }
    if ($fichier['size'] > 3 * 1024 * 1024) {
        $erreur = 'L\'image dépasse la taille maximale autorisée (3 Mo).';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $fichier['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];
    if (!isset($extensions[$mime])) {
        $erreur = 'Format d\'image non autorisé (JPG, PNG, WEBP ou GIF).';
        return null;
    }

    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $erreur = 'Impossible de créer le dossier uploads.';
        return null;
    }

    $nom = 'fiche_' . uniqid('', true) . '.' . $extensions[$mime];
    if (!move_uploaded_file($fichier['tmp_name'], $dir . '/' . $nom)) {
        $erreur = 'Impossible d\'enregistrer l\'image sur le serveur.';
        return null;
    }

    return 'uploads/' . $nom;
}

function bioscope_supprimer_fichier_image(?string $image_path): void {
    if (!$image_path) {
        return;
    }
    $chemin = str_replace('\\', '/', $image_path);
    if (strpos($chemin, 'uploads/') !== 0 || strpos($chemin, '..') !== false) {
        return;
    }
    $full = __DIR__ . '/' . $chemin;
    if (is_file($full)) {
        @unlink($full);
    }
}

function bioscope_get_image_fiche(mysqli $db, int $fiche_id): ?string {
    $img = null;
    $stmt = mysqli_prepare($db, 'SELECT image_path FROM fiches WHERE id = ? LIMIT 1');
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $fiche_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            $img = $row['image_path'];
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
    }
    return $img;
}

/* =========================
   FICHES / CATÉGORIES / TAGS / QUIZ
   ========================= */

function bioscope_fetch_all(mysqli $db, string $sql): array {
    $lignes = [];
    $res = mysqli_query($db, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $lignes[] = $row;
        }
        mysqli_free_result($res);
    }
    return $lignes;
}

function bioscope_get_categories(mysqli $db): array {
    return bioscope_fetch_all($db, 'SELECT id, nom FROM categories ORDER BY nom ASC');
}

function bioscope_get_tags(mysqli $db): array {
    return bioscope_fetch_all($db, 'SELECT id, nom FROM tags ORDER BY nom ASC');
}

function bioscope_get_tags_par_fiche(mysqli $db, int $fiche_id): array {
    $tags = [];
    $stmt = mysqli_prepare($db, 'SELECT t.id, t.nom FROM tags t INNER JOIN fiche_tag ft ON ft.tag_id = t.id WHERE ft.fiche_id = ? ORDER BY t.nom ASC');
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $fiche_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $tags[] = $row;
            }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
    }
    return $tags;
}

function bioscope_get_fiches(mysqli $db, int $categorie_id = 0, string $echelle = '', string $recherche = ''): array {
    $fiches = [];
    $sql = 'SELECT DISTINCT f.id, f.categorie_id, f.echelle, f.titre, f.taille, f.comparaison, f.anecdote, f.image_path, c.nom AS categorie_nom
            FROM fiches f
            INNER JOIN categories c ON c.id = f.categorie_id
            LEFT JOIN fiche_tag ft ON ft.fiche_id = f.id
            LEFT JOIN tags t ON t.id = ft.tag_id
            WHERE 1=1';
    $types = '';
    $params = [];

    if ($categorie_id > 0) {
        $sql .= ' AND f.categorie_id = ?';
        $types .= 'i';
        $params[] = $categorie_id;
    }
    if ($echelle !== '') {
        $sql .= ' AND f.echelle = ?';
        $types .= 's';
        $params[] = $echelle;
    }
    if ($recherche !== '') {
        $motif = '%' . $recherche . '%';
        $sql .= ' AND (f.titre LIKE ? OR f.taille LIKE ? OR f.comparaison LIKE ? OR f.anecdote LIKE ? OR t.nom LIKE ?)';
        $types .= 'sssss';
        $params = array_merge($params, [$motif, $motif, $motif, $motif, $motif]);
    }
    $sql .= ' ORDER BY f.id ASC';

    $stmt = mysqli_prepare($db, $sql);
    if ($stmt) {
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $row['tags'] = bioscope_get_tags_par_fiche($db, (int) $row['id']);
                $fiches[] = $row;
            }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
    }
    return $fiches;
}

function bioscope_get_quiz_questions(mysqli $db): array {
    return bioscope_fetch_all($db, 'SELECT id, question, choix_a, choix_b, choix_c, bonne_reponse FROM quiz_questions ORDER BY id ASC');
}

/* =========================
   SMTP PROCÉDURAL
   ========================= */

function bioscope_lire_reponse_smtp($socket): string {
    $reponse = '';
    while ($ligne = fgets($socket, 515)) {
        $reponse .= $ligne;
        if (isset($ligne[3]) && $ligne[3] === ' ') {
            break;
        }
    }
    return $reponse;
}

function bioscope_envoyer_mail_smtp(string $destinataire, string $sujet, string $corps): bool {
    $errno = 0;
    $errstr = '';
    $socket = @fsockopen(SMTP_HOST, SMTP_PORT, $errno, $errstr, 5);
    if (!$socket) {
        return false;
    }

    stream_set_timeout($socket, 5);
    if (strpos(bioscope_lire_reponse_smtp($socket), '220') !== 0) {
        fclose($socket);
        return false;
    }

    $commandes = [
        "EHLO 127.0.0.1\r\n" => '250',
        'MAIL FROM:<' . SMTP_FROM . ">\r\n" => '250',
        'RCPT TO:<' . $destinataire . ">\r\n" => '250',
        "DATA\r\n" => '354'
    ];

    foreach ($commandes as $cmd => $code) {
        fwrite($socket, $cmd);
        if (strpos(bioscope_lire_reponse_smtp($socket), $code) !== 0) {
            fclose($socket);
            return false;
        }
    }

    $headers = 'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM . ">\r\n"
             . 'To: <' . $destinataire . ">\r\n"
             . 'Subject: =?UTF-8?B?' . base64_encode($sujet) . "?=\r\n"
             . "MIME-Version: 1.0\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n\r\n";

    fwrite($socket, $headers . $corps . "\r\n.\r\n");
    $rep_data = bioscope_lire_reponse_smtp($socket);
    fwrite($socket, "QUIT\r\n");
    fclose($socket);

    return strpos($rep_data, '250') === 0;
}

/* =========================
   ACCUEIL / COMPTES / LOGS
   ========================= */

function bioscope_get_accueil_contenu_defaut(): array {
    return [
        'kicker' => 'Plateforme éducative de biologie',
        'titre_hero' => 'Du micromètre au mètre : visualisez les ordres de grandeur du vivant',
        'texte_hero' => 'En biologie, il est souvent difficile d\'imaginer la taille réelle d\'une bactérie, d\'une cellule végétale ou d\'un organisme géant. BioScope vous aide à situer chaque structure biologique grâce à des repères visuels concrets, des comparaisons du quotidien et des outils de révision interactifs.',
        'titre_etapes' => 'Une approche simple pour apprendre et retenir',
        'intro_etapes' => 'BioScope est conçu comme un compagnon de révision progressif en trois étapes :',
        'titre_domaines' => 'Parcourir par domaine d\'échelle',
        'intro_domaines' => 'Choisissez un niveau d\'observation pour accéder directement aux fiches correspondantes :',
        'titre_cta' => 'Envie de rejoindre la communauté BioScope ?',
        'texte_cta' => 'Créez votre espace personnel en quelques secondes pour enregistrer votre profil et recevoir votre confirmation par e-mail.'
    ];
}

function bioscope_get_accueil_contenu(mysqli $db): array {
    $defaut = bioscope_get_accueil_contenu_defaut();
    $res = mysqli_query($db, 'SELECT kicker, titre_hero, texte_hero, titre_etapes, intro_etapes, titre_domaines, intro_domaines, titre_cta, texte_cta FROM accueil_contenu WHERE id = 1 LIMIT 1');
    if ($res) {
        $row = mysqli_fetch_assoc($res);
        mysqli_free_result($res);
        if ($row) {
            return $row;
        }
    }
    return $defaut;
}

function bioscope_enregistrer_activite(mysqli $db, ?int $user_id, string $pseudo, string $action_texte): void {
    $stmt = mysqli_prepare($db, 'INSERT INTO activites_log (user_id, pseudo, action_texte) VALUES (?, ?, ?)');
    if ($stmt) {
        $uid = ($user_id !== null && $user_id > 0) ? $user_id : null;
        mysqli_stmt_bind_param($stmt, 'iss', $uid, $pseudo, $action_texte);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function bioscope_get_utilisateurs(mysqli $db): array {
    return bioscope_fetch_all($db, 'SELECT id, pseudo, email, role FROM utilisateurs ORDER BY id ASC');
}

function bioscope_get_dernieres_activites(mysqli $db, int $limite = 15): array {
    $limite_safe = max(1, min(100, $limite));
    return bioscope_fetch_all($db, 'SELECT id, user_id, pseudo, action_texte, created_at FROM activites_log ORDER BY id DESC LIMIT ' . $limite_safe);
}

function bioscope_generer_mdp_temporaire(int $longueur = 10): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#';
    $max = strlen($chars) - 1;
    $mdp = '';
    for ($i = 0; $i < $longueur; $i++) {
        $mdp .= $chars[random_int(0, $max)];
    }
    return $mdp;
}

/* =========================
   QUIZ & RÉVISIONS PAR COMPTE
   ========================= */

function bioscope_get_reponses_quiz_utilisateur(mysqli $db, int $utilisateur_id): array {
    if ($utilisateur_id <= 0) {
        return [];
    }
    $reponses = [];
    $stmt = mysqli_prepare($db, 'SELECT question_id, reponse_choisie, est_correcte FROM quiz_reponses_utilisateur WHERE utilisateur_id = ?');
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $utilisateur_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $reponses[(int) $row['question_id']] = [
                    'reponse' => $row['reponse_choisie'],
                    'est_correcte' => (int) $row['est_correcte'] === 1
                ];
            }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
    }
    return $reponses;
}

function bioscope_enregistrer_reponses_quiz_compte(mysqli $db, int $utilisateur_id, array $questions, array $soumissions): bool {
    if ($utilisateur_id <= 0) {
        return false;
    }
    bioscope_reinitialiser_quiz_compte($db, $utilisateur_id);

    $stmt_ins = mysqli_prepare(
        $db,
        'INSERT INTO quiz_reponses_utilisateur (utilisateur_id, question_id, reponse_choisie, est_correcte) VALUES (?, ?, ?, ?)'
    );
    if (!$stmt_ins) {
        return false;
    }

    foreach ($questions as $qq) {
        $qid = (int) $qq['id'];
        $choisie = $soumissions['q_' . $qid] ?? '';
        if (in_array($choisie, ['a', 'b', 'c'], true)) {
            $ok = ($choisie === $qq['bonne_reponse']) ? 1 : 0;
            mysqli_stmt_bind_param($stmt_ins, 'iisi', $utilisateur_id, $qid, $choisie, $ok);
            mysqli_stmt_execute($stmt_ins);
        }
    }
    mysqli_stmt_close($stmt_ins);
    return true;
}

function bioscope_reinitialiser_quiz_compte(mysqli $db, int $utilisateur_id): bool {
    if ($utilisateur_id <= 0) {
        return false;
    }
    $stmt = mysqli_prepare($db, 'DELETE FROM quiz_reponses_utilisateur WHERE utilisateur_id = ?');
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'i', $utilisateur_id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function bioscope_get_revisions_utilisateur(mysqli $db, int $utilisateur_id): array {
    if ($utilisateur_id <= 0) {
        return [];
    }
    $revisions = [];
    $stmt = mysqli_prepare($db, 'SELECT fiche_id, statut FROM revisions_utilisateur WHERE utilisateur_id = ? ORDER BY id ASC');
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $utilisateur_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $revisions[(int) $row['fiche_id']] = $row['statut'];
            }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
    }
    return $revisions;
}

function bioscope_ajouter_revision_compte(mysqli $db, int $utilisateur_id, int $fiche_id): bool {
    if ($utilisateur_id <= 0 || $fiche_id <= 0) {
        return false;
    }
    $statut = 'À revoir';
    $stmt = mysqli_prepare(
        $db,
        'INSERT INTO revisions_utilisateur (utilisateur_id, fiche_id, statut)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE statut = VALUES(statut)'
    );
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'iis', $utilisateur_id, $fiche_id, $statut);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function bioscope_modifier_revision_compte(mysqli $db, int $utilisateur_id, int $fiche_id, string $statut): bool {
    if ($utilisateur_id <= 0 || $fiche_id <= 0 || !in_array($statut, ['À revoir', 'Ok'], true)) {
        return false;
    }
    $stmt = mysqli_prepare($db, 'UPDATE revisions_utilisateur SET statut = ? WHERE utilisateur_id = ? AND fiche_id = ?');
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'sii', $statut, $utilisateur_id, $fiche_id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function bioscope_supprimer_revision_compte(mysqli $db, int $utilisateur_id, int $fiche_id): bool {
    if ($utilisateur_id <= 0 || $fiche_id <= 0) {
        return false;
    }
    $stmt = mysqli_prepare($db, 'DELETE FROM revisions_utilisateur WHERE utilisateur_id = ? AND fiche_id = ?');
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ii', $utilisateur_id, $fiche_id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}