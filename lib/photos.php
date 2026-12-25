<?php
// ─────────────────────────────────────────────────────────────
//  PHOTOS — envoi, photo principale et suppression, pour toutes les rubriques
// ─────────────────────────────────────────────────────────────

// source (celle de photo_tags et reactions) → table des photos, colonne du parent, table du parent
const PHOTO_SOURCES = [
    'person'    => ['photos',           'personne_id',  'personnes'],
    'evenement' => ['evenement_photos', 'evenement_id', 'evenements'],
    'anecdote'  => ['anecdote_photos',  'anecdote_id',  'anecdotes'],
    'tresor'    => ['tresor_photos',    'tresor_id',    'tresors'],
    'recette'   => ['recette_photos',   'recette_id',   'recettes'],
    'auto'      => ['auto_photos',      'auto_id',      'autos'],
];
const PHOTO_MAX   = 1600; // plus grand côté de la photo gardée
const PHOTO_VIGN  = 300;  // côté de la vignette carrée

/**
 * Traite « sub=photos » d'une rubrique : POST envoi, PUT photo principale, DELETE suppression.
 * $nomParent reçoit la ligne du parent et renvoie son nom pour le journal.
 */
function photos_api(PDO $db, array $user, string $source, string $typeJournal, int $id, int $photoId, callable $nomParent): void {
    [$table, $fk, $tableParent] = PHOTO_SOURCES[$source];
    require_role('admin', 'editeur');
    $st = $db->prepare("SELECT * FROM $tableParent WHERE id=?");
    $st->execute([$id]);
    $parent = $st->fetch();
    if (!$parent) json_error('Introuvable', 404);

    if (method_is('POST')) {
        [$chemin, $vignette] = photo_enregistrer(photo_recue());
        $cols = [$fk => $id, 'chemin' => $chemin, 'chemin_thumb' => $vignette,
                 'legende' => champ($_POST, 'legende'), 'ordre' => (int)($_POST['ordre'] ?? 0)];
        if ($source === 'person') $cols['date_photo'] = champ($_POST, 'date_photo');
        $db->prepare("INSERT INTO $table (" . implode(',', array_keys($cols)) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
           ->execute(array_values($cols));
        $nouvelle = $db->lastInsertId();
        // Première photo → photo principale
        if (!$parent['photo_id']) $db->prepare("UPDATE $tableParent SET photo_id=? WHERE id=?")->execute([$nouvelle, $id]);
        log_modification($typeJournal, 'ajout', 'Photo : ' . $nomParent($parent), $user['nom'], $id);
        json_out(['id' => $nouvelle, 'chemin' => $chemin, 'chemin_thumb' => $vignette]);
    }

    $st = $db->prepare("SELECT * FROM $table WHERE id=? AND $fk=?");
    $st->execute([$photoId, $id]);
    $photo = $st->fetch();
    if (!$photo) json_error('Photo introuvable', 404);

    if (method_is('PUT')) {
        $db->prepare("UPDATE $tableParent SET photo_id=? WHERE id=?")->execute([$photoId, $id]);
        json_out(['ok' => true]);
    }
    if (method_is('DELETE')) {
        en_transaction($db, function () use ($db, $table, $fk, $tableParent, $source, $photoId, $id, $parent) {
            $db->prepare('DELETE FROM photo_tags WHERE photo_source=? AND photo_id=?')->execute([$source, $photoId]);
            $db->prepare("DELETE FROM $table WHERE id=?")->execute([$photoId]);
            if ((int)$parent['photo_id'] === $photoId) {
                $st = $db->prepare("SELECT id FROM $table WHERE $fk=? ORDER BY ordre, id LIMIT 1");
                $st->execute([$id]);
                $db->prepare("UPDATE $tableParent SET photo_id=? WHERE id=?")->execute([$st->fetchColumn() ?: null, $id]);
            }
        });
        photo_effacer_fichiers($db, [$photo]);
        json_out(['ok' => true]);
    }
}

/**
 * Supprime une fiche avec ses photos, les personnes identifiées dessus et ses réactions.
 * Les fichiers ne sont effacés qu'une fois la base à jour.
 */
function supprimer_avec_photos(PDO $db, string $source, int $id): void {
    [$table, $fk, $tableParent] = PHOTO_SOURCES[$source];
    $st = $db->prepare("SELECT id, chemin, chemin_thumb FROM $table WHERE $fk=?");
    $st->execute([$id]);
    $photos = $st->fetchAll();
    en_transaction($db, function () use ($db, $table, $fk, $tableParent, $source, $id, $photos) {
        $tags = $db->prepare('DELETE FROM photo_tags WHERE photo_source=? AND photo_id=?');
        foreach ($photos as $p) $tags->execute([$source, $p['id']]);
        $db->prepare('DELETE FROM reactions WHERE source=? AND source_id=?')->execute([$source, $id]);
        $db->prepare("DELETE FROM $table WHERE $fk=?")->execute([$id]);
        $db->prepare("DELETE FROM $tableParent WHERE id=?")->execute([$id]);
    });
    photo_effacer_fichiers($db, $photos);
}

/** Un fichier peut servir à deux photos (import JSON sur le même site) : il n'est effacé que s'il ne sert plus. */
function photo_effacer_fichiers(PDO $db, array $photos): void {
    foreach ($photos as $p) {
        foreach (['chemin', 'chemin_thumb'] as $col) {
            $chemin = (string)$p[$col];
            if (!photo_chemin_valide($chemin) || photo_fichier_utilise($db, $chemin)) continue;
            $fichier = __DIR__ . '/../' . $chemin;
            if (is_file($fichier)) @unlink($fichier);
        }
    }
}

function photo_fichier_utilise(PDO $db, string $chemin): bool {
    foreach (PHOTO_SOURCES as [$table]) {
        $st = $db->prepare("SELECT 1 FROM $table WHERE chemin=? OR chemin_thumb=? LIMIT 1");
        $st->execute([$chemin, $chemin]);
        if ($st->fetch()) return true;
    }
    return false;
}

/** Seulement un fichier de uploads/ ou uploads/thumbs/ (ni sous-dossier, ni fichier caché). */
function photo_chemin_valide(?string $chemin): bool {
    return (bool)preg_match('#^uploads/(thumbs/)?[^/.\\\\][^/\\\\]*$#', (string)$chemin);
}

/** Fichier reçu dans le champ « photo », ou réponse d'erreur. */
function photo_recue(): array {
    $f = $_FILES['photo'] ?? null;
    // Envoi plus gros que post_max_size : PHP vide $_FILES sans rien dire
    if (!$f && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !$_POST) json_error('Fichier trop volumineux', 413);
    if (!$f) json_error('Aucun fichier');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > MAX_UPLOAD_SIZE) json_error('Fichier trop volumineux', 413);
    if ($f['error'] !== UPLOAD_ERR_OK) json_error('Erreur upload');
    return $f;
}

/** Redresse, réduit et enregistre la photo et sa vignette. Renvoie [chemin, chemin de la vignette]. */
function photo_enregistrer(array $fichier): array {
    $tmp  = $fichier['tmp_name'];
    $info = @getimagesize($tmp);
    $lire = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng',
             'image/webp' => 'imagecreatefromwebp', 'image/gif' => 'imagecreatefromgif'][$info['mime'] ?? ''] ?? null;
    if (!$lire) json_error($info ? 'Format non supporté' : 'Impossible de lire l\'image');
    photo_verifier_memoire($info[0], $info[1]);
    $src = @$lire($tmp);
    if (!$src) json_error('Impossible de lire l\'image');

    $ratio = min(PHOTO_MAX / $info[0], PHOTO_MAX / $info[1], 1);
    $img   = photo_copier($src, 0, 0, $info[0], $info[1], max(1, (int)round($info[0] * $ratio)), max(1, (int)round($info[1] * $ratio)));
    unset($src);
    if ($info['mime'] === 'image/jpeg') $img = photo_redresser($img, photo_orientation($tmp));

    $l = imagesx($img); $h = imagesy($img); $cote = min($l, $h);
    $vignette = photo_copier($img, intdiv($l - $cote, 2), intdiv($h - $cote, 2), $cote, $cote, PHOTO_VIGN, PHOTO_VIGN);

    $nom = bin2hex(random_bytes(12));
    if (!@imagejpeg($img, UPLOAD_DIR . $nom . '.jpg', 85) || !@imagejpeg($vignette, THUMB_DIR . $nom . '_thumb.jpg', 80)) {
        @unlink(UPLOAD_DIR . $nom . '.jpg');
        json_error('Enregistrement de la photo impossible', 500);
    }
    return [UPLOAD_URL . $nom . '.jpg', THUMB_URL . $nom . '_thumb.jpg'];
}

/** Copie redimensionnée sur fond blanc (un PNG transparent devenait noir en JPEG). */
function photo_copier(GdImage $src, int $x, int $y, int $l, int $h, int $nl, int $nh): GdImage {
    $img = imagecreatetruecolor($nl, $nh);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    imagecopyresampled($img, $src, 0, 0, $x, $y, $nl, $nh, $l, $h);
    return $img;
}

/** GD décompresse toute l'image en mémoire (environ 5 octets par point) : refuser plutôt que planter. */
function photo_verifier_memoire(int $l, int $h): void {
    $besoin = $l * $h * 5 + PHOTO_MAX * PHOTO_MAX * 10 + memory_get_usage();
    $limite = fn() => octets_ini((string)ini_get('memory_limit'));
    if ($limite() > 0 && $besoin > $limite()) @ini_set('memory_limit', '512M');
    if ($limite() > 0 && $besoin > $limite()) json_error('Photo trop grande', 413);
}
/** « 128M » → octets ; -1 = sans limite. */
function octets_ini(string $v): int {
    return (int)$v * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr(trim($v), -1))] ?? 1);
}

/** Orientation EXIF d'un JPEG (1 à 8, 1 = droite), lue sans l'extension exif, absente de certains hébergeurs. */
function photo_orientation(string $fichier): int {
    $d = (string)@file_get_contents($fichier, false, null, 0, 131072);
    if (substr($d, 0, 2) !== "\xFF\xD8") return 1;
    for ($p = 2; $p + 4 <= strlen($d) && $d[$p] === "\xFF"; $p += 2 + $taille) {
        $marque = ord($d[$p + 1]);
        $taille = unpack('n', $d, $p + 2)[1];
        if ($marque === 0xDA || $taille < 2) return 1; // début de l'image : plus d'en-tête
        if ($marque !== 0xE1 || substr($d, $p + 4, 6) !== "Exif\0\0") continue;
        $t   = substr($d, $p + 10, $taille - 8);       // bloc TIFF
        $u16 = substr($t, 0, 2) === 'II' ? 'v' : 'n';
        $u32 = $u16 === 'v' ? 'V' : 'N';
        if (strlen($t) < 8) return 1;
        $ifd = unpack($u32, $t, 4)[1];
        if ($ifd + 2 > strlen($t)) return 1;
        $nb  = unpack($u16, $t, $ifd)[1];
        for ($i = 0, $e = $ifd + 2; $i < $nb && $e + 12 <= strlen($t); $i++, $e += 12) {
            if (unpack($u16, $t, $e)[1] !== 0x0112) continue;
            $o = unpack($u16, $t, $e + 8)[1];
            return $o >= 1 && $o <= 8 ? $o : 1;
        }
        return 1;
    }
    return 1;
}

function photo_redresser(GdImage $img, int $orientation): GdImage {
    // Rotation (sens inverse des aiguilles d'une montre), puis miroir horizontal
    [$angle, $miroir] = [1 => [0, false], 2 => [0, true], 3 => [180, false], 4 => [180, true],
                         5 => [270, true], 6 => [270, false], 7 => [90, true], 8 => [90, false]][$orientation] ?? [0, false];
    if ($angle)  $img = imagerotate($img, $angle, 0) ?: $img;
    if ($miroir) imageflip($img, IMG_FLIP_HORIZONTAL);
    return $img;
}
