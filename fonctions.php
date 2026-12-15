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
   COOKIES : FICHES À RÉVISER
   ========================= */

function bioscope_lire_cookie_revision(): array {
    if (empty($_COOKIE['bioscope_revision'])) {
        return [];
    }
    $data = json_decode($_COOKIE['bioscope_revision'], true);
    if (!is_array($data)) {
        return [];
    }
    $propre = [];
    foreach ($data as $fiche_id => $statut) {
        $id = (int) $fiche_id;
        if ($id > 0 && in_array($statut, ['À revoir', 'Ok'], true)) {
            $propre[$id] = $statut;
        }
    }
    return $propre;
}

function bioscope_sauver_cookie_revision(array $liste): void {
    $expire = time() + (30 * 24 * 3600);
    if (empty($liste)) {
        setcookie('bioscope_revision', '', time() - 3600, '/');
        unset($_COOKIE['bioscope_revision']);
        return;
    }
    $json = json_encode($liste);
    setcookie('bioscope_revision', $json, $expire, '/');
    $_COOKIE['bioscope_revision'] = $json;
}

function bioscope_ajouter_revision(int $fiche_id): void {
    if ($fiche_id <= 0) {
        return;
    }
    $liste = bioscope_lire_cookie_revision();
    if (!isset($liste[$fiche_id])) {
        $liste[$fiche_id] = 'À revoir';
    }
    bioscope_sauver_cookie_revision($liste);
}

function bioscope_modifier_revision(int $fiche_id, string $statut): void {
    if ($fiche_id <= 0 || !in_array($statut, ['À revoir', 'Ok'], true)) {
        return;
    }
    $liste = bioscope_lire_cookie_revision();
    if (isset($liste[$fiche_id])) {
        $liste[$fiche_id] = $statut;
        bioscope_sauver_cookie_revision($liste);
    }
}

function bioscope_supprimer_revision(int $fiche_id): void {
    $liste = bioscope_lire_cookie_revision();
    if (isset($liste[$fiche_id])) {
        unset($liste[$fiche_id]);
        bioscope_sauver_cookie_revision($liste);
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

    $extensions_autorisees = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif'
    ];

    if (!isset($extensions_autorisees[$mime])) {
        $erreur = 'Format d\'image non autorisé (utilisez JPG, PNG, WEBP ou GIF).';
        return null;
    }

    $dossier_uploads = __DIR__ . '/uploads';
    if (!is_dir($dossier_uploads) && !@mkdir($dossier_uploads, 0755, true)) {
        $erreur = 'Impossible de créer le dossier uploads.';
        return null;
    }

    $nom_fichier = 'fiche_' . uniqid('', true) . '.' . $extensions_autorisees[$mime];
    $chemin_complet = $dossier_uploads . '/' . $nom_fichier;

    if (!move_uploaded_file($fichier['tmp_name'], $chemin_complet)) {
        $erreur = 'Impossible d\'enregistrer l\'image sur le serveur.';
        return null;
    }

    return 'uploads/' . $nom_fichier;
}

function bioscope_supprimer_fichier_image(?string $image_path): void {
    if (!$image_path) {
        return;
    }
    $chemin_normalise = str_replace('\\', '/', $image_path);
    if (strpos($chemin_normalise, 'uploads/') !== 0 || strpos($chemin_normalise, '..') !== false) {
        return;
    }
    $full = __DIR__ . '/' . $chemin_normalise;
    if (is_file($full)) {
        @unlink($full);
    }
}

/* =========================
   REQUÊTES FICHES / CATÉGORIES / TAGS / QUIZ
   ========================= */

function bioscope_get_categories(mysqli $db): array {
    $categories = [];
    $res = mysqli_query($db, 'SELECT id, nom FROM categories ORDER BY nom ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $categories[] = $row;
        }
        mysqli_free_result($res);
    }
    return $categories;
}

function bioscope_get_tags(mysqli $db): array {
    $tags = [];
    $res = mysqli_query($db, 'SELECT id, nom FROM tags ORDER BY nom ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $tags[] = $row;
        }
        mysqli_free_result($res);
    }
    return $tags;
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
        $params[] = $motif;
        $params[] = $motif;
        $params[] = $motif;
        $params[] = $motif;
        $params[] = $motif;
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
    $questions = [];
    $res = mysqli_query($db, 'SELECT id, question, choix_a, choix_b, choix_c, bonne_reponse FROM quiz_questions ORDER BY id ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $questions[] = $row;
        }
        mysqli_free_result($res);
    }
    return $questions;
}

/* =========================
   ENVOI D'E-MAIL VIA SMTP (PROCÉDURAL)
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
    $banniere = bioscope_lire_reponse_smtp($socket);
    if (strpos($banniere, '220') !== 0) {
        fclose($socket);
        return false;
    }

    $commandes = [
        "EHLO 127.0.0.1\r\n" => '250',
        'MAIL FROM:<' . SMTP_FROM . ">\r\n" => '250',
        'RCPT TO:<' . $destinataire . ">\r\n" => '250',
        "DATA\r\n" => '354'
    ];

    foreach ($commandes as $cmd => $code_attendu) {
        fwrite($socket, $cmd);
        $rep = bioscope_lire_reponse_smtp($socket);
        if (strpos($rep, $code_attendu) !== 0) {
            fclose($socket);
            return false;
        }
    }

    $sujet_encode = '=?UTF-8?B?' . base64_encode($sujet) . '?=';
    $headers = 'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM . ">\r\n"
             . 'To: <' . $destinataire . ">\r\n"
             . 'Subject: ' . $sujet_encode . "\r\n"
             . "MIME-Version: 1.0\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n\r\n";

    $message = $headers . $corps . "\r\n.\r\n";
    fwrite($socket, $message);
    $rep_data = bioscope_lire_reponse_smtp($socket);

    fwrite($socket, "QUIT\r\n");
    fclose($socket);

    return strpos($rep_data, '250') === 0;
}