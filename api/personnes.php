<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$user   = require_auth();
$db     = pdo();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id']    ?? 0);
$sub    = $_GET['sub']   ?? '';   // 'photos' | 'liens'
$subid  = (int)($_GET['subid'] ?? 0);

// ── GET liste ────────────────────────────────────────────────────────────────
if ($method === 'GET' && !$id) {
    if (!empty($_GET['hors_arbre'])) {
        $rows = $db->query("
            SELECT p.*, ph.chemin_thumb
            FROM   personnes p
            LEFT JOIN photos ph ON ph.id = p.photo_id
            WHERE  p.hors_arbre = 1
            ORDER BY p.nom, p.prenom
        ")->fetchAll();
    } else {
        $rows = $db->query("
            SELECT p.*, ph.chemin_thumb
            FROM   personnes p
            LEFT JOIN photos ph ON ph.id = p.photo_id
            WHERE  p.hors_arbre = 0
            ORDER BY p.generation, p.nom, p.prenom
        ")->fetchAll();
    }
    json_out($rows);
}

// ── GET fiche complète ───────────────────────────────────────────────────────
if ($method === 'GET' && $id) {
    $st = $db->prepare('SELECT * FROM personnes WHERE id=?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) json_error('Introuvable', 404);

    // Photos
    $ph = $db->prepare('SELECT * FROM photos WHERE personne_id=? ORDER BY ordre,id');
    $ph->execute([$id]); $p['photos'] = $ph->fetchAll();

    // Liens avec infos de l'autre personne
    $li = $db->prepare("
        SELECT l.id AS lien_id, l.personne_a, l.personne_b, l.type, l.date_debut, l.date_fin, l.notes,
               pe.prenom, pe.nom, pe.genre, pe.naissance, pe.deces, pe.vivant,
               ph2.chemin_thumb
        FROM liens l
        JOIN personnes pe ON pe.id = IF(l.personne_a=?, l.personne_b, l.personne_a)
        LEFT JOIN photos ph2 ON ph2.id = pe.photo_id
        WHERE l.personne_a=? OR l.personne_b=?
    ");
    $li->execute([$id, $id, $id]); $p['liens'] = $li->fetchAll();

    // Frères et sœurs (enfants des mêmes parents)
    $sib = $db->prepare("
        SELECT DISTINCT pe.id, pe.prenom, pe.nom, pe.genre, pe.naissance, pe.deces, pe.vivant,
               ph2.chemin_thumb
        FROM liens l
        JOIN personnes pe ON pe.id = l.personne_b
        LEFT JOIN photos ph2 ON ph2.id = pe.photo_id
        WHERE l.type = 'parent_enfant'
          AND l.personne_a IN (
              SELECT personne_a FROM liens
              WHERE personne_b = ? AND type = 'parent_enfant'
          )
          AND pe.id != ?
        ORDER BY pe.naissance IS NULL, pe.naissance ASC
    ");
    $sib->execute([$id, $id]); $p['freres_soeurs'] = $sib->fetchAll();

    // Événements
    $ev = $db->prepare("
        SELECT e.*,
          (SELECT COUNT(*) FROM evenement_personnes WHERE evenement_id=e.id) AS nb_personnes,
          (SELECT GROUP_CONCAT(DISTINCT personne_id) FROM evenement_personnes WHERE evenement_id=e.id) AS personne_ids
        FROM evenements e
        JOIN evenement_personnes ep ON ep.evenement_id=e.id
        WHERE ep.personne_id=? ORDER BY e.date_debut ASC
    ");
    $ev->execute([$id]); $p['evenements'] = $ev->fetchAll();
    foreach ($p['evenements'] as &$evRow) {
        $evRow['personne_ids'] = $evRow['personne_ids']
            ? array_map('intval', explode(',', $evRow['personne_ids'])) : [];
    }
    unset($evRow);

    // Anecdotes
    $an = $db->prepare("
        SELECT a.* FROM anecdotes a
        JOIN anecdote_personnes ap ON ap.anecdote_id=a.id
        WHERE ap.personne_id=? ORDER BY a.date_anec DESC
    ");
    $an->execute([$id]); $p['anecdotes'] = $an->fetchAll();

    // Photos où la personne est taguée (toutes sources sauf ses propres photos)
    $tagged = $db->prepare("
        SELECT pt.photo_source AS source, pt.photo_id,
               COALESCE(ph_p.chemin_thumb, ph_e.chemin_thumb, ph_a.chemin_thumb, ph_au.chemin_thumb, ph_t.chemin_thumb, ph_rc.chemin_thumb) AS chemin_thumb,
               COALESCE(ph_p.chemin,       ph_e.chemin,       ph_a.chemin,       ph_au.chemin,       ph_t.chemin,       ph_rc.chemin)       AS chemin,
               COALESCE(ph_p.personne_id, ph_e.evenement_id, ph_a.anecdote_id, ph_au.auto_id, ph_t.tresor_id, ph_rc.recette_id) AS parent_id,
               COALESCE(
                   CONCAT(pr.prenom, ' ', pr.nom),
                   ev.titre,
                   an.titre,
                   CONCAT(au.marque, IFNULL(CONCAT(' ', NULLIF(au.modele, '')), '')),
                   tr.titre,
                   rc.titre
               ) AS parent_name,
               pr.prenom AS pr_prenom, pr.nom AS pr_nom
        FROM photo_tags pt
        LEFT JOIN photos             ph_p  ON pt.photo_source='person'    AND ph_p.id  = pt.photo_id
        LEFT JOIN evenement_photos   ph_e  ON pt.photo_source='evenement' AND ph_e.id  = pt.photo_id
        LEFT JOIN anecdote_photos    ph_a  ON pt.photo_source='anecdote'  AND ph_a.id  = pt.photo_id
        LEFT JOIN auto_photos        ph_au ON pt.photo_source='auto'      AND ph_au.id = pt.photo_id
        LEFT JOIN tresor_photos      ph_t  ON pt.photo_source='tresor'    AND ph_t.id  = pt.photo_id
        LEFT JOIN recette_photos     ph_rc ON pt.photo_source='recette'   AND ph_rc.id = pt.photo_id
        LEFT JOIN personnes          pr    ON pt.photo_source='person'    AND pr.id    = ph_p.personne_id
        LEFT JOIN evenements         ev    ON pt.photo_source='evenement' AND ev.id    = ph_e.evenement_id
        LEFT JOIN anecdotes          an    ON pt.photo_source='anecdote'  AND an.id    = ph_a.anecdote_id
        LEFT JOIN autos              au    ON pt.photo_source='auto'      AND au.id    = ph_au.auto_id
        LEFT JOIN tresors            tr    ON pt.photo_source='tresor'    AND tr.id    = ph_t.tresor_id
        LEFT JOIN recettes           rc    ON pt.photo_source='recette'   AND rc.id    = ph_rc.recette_id
        WHERE pt.personne_id = ?
          AND NOT (pt.photo_source = 'person' AND ph_p.personne_id = ?)
        ORDER BY COALESCE(ev.date_debut, an.date_anec, tr.date_tresor, rc.date_recette, CAST(au.annee AS CHAR)) DESC
    ");
    $tagged->execute([$id, $id]);
    $p['photos_taggees'] = array_map(function ($r) {
        if ($r['source'] === 'person' && $r['pr_prenom'] !== null) $r['parent_name'] = trim($r['pr_prenom'] . ' ' . nom_famille($r['pr_nom']));
        unset($r['pr_prenom'], $r['pr_nom']);
        return $r;
    }, $tagged->fetchAll());

    json_out($p);
}

// ── POST créer ───────────────────────────────────────────────────────────────
if ($method === 'POST' && !$id) {
    require_role('admin', 'editeur');
    $b = body();
    if (empty($b['prenom'])) json_error('Prénom requis');
    if (!isset($b['nom'])) $b['nom'] = '';

    $horsArbre = !empty($b['hors_arbre']) ? 1 : 0;
    $st = $db->prepare("
        INSERT INTO personnes (prenom,nom,nom_naiss,genre,naissance,lieu_naiss,deces,lieu_deces,vivant,generation,profession,biographie,hors_arbre)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
    ");
    $st->execute([
        $b['prenom'], $b['nom'],
        $b['nom_naiss']  ?: null,
        $b['genre']      ?? 'male',
        $b['naissance']  ?: null,
        $b['lieu_naiss'] ?: null,
        $b['deces']      ?: null,
        $b['lieu_deces'] ?: null,
        isset($b['deces']) && $b['deces'] ? 0 : 1,
        (int)($b['generation'] ?? 0),
        $b['profession'] ?: null,
        $b['biographie'] ?: null,
        $horsArbre,
    ]);
    $newId = $db->lastInsertId();
    log_modification('personne', 'ajout', "{$b['prenom']} " . nom_famille($b['nom']), $user['nom'], $newId);
    if ($user['role'] !== 'admin' && !$horsArbre) {
        $db->prepare('INSERT IGNORE INTO arbre_utilisateurs (arbre_id, utilisateur_id) VALUES (?,?)')
           ->execute(['p_' . $newId, $user['id']]);
    }
    json_out(['id' => $newId]);
}

// ── PUT modifier ─────────────────────────────────────────────────────────────
if ($method === 'PUT' && $id && !$sub) {
    require_role('admin', 'editeur');
    $b = body();
    if (!isset($b['nom'])) $b['nom'] = '';
    $db->prepare("
        UPDATE personnes SET prenom=?,nom=?,nom_naiss=?,genre=?,naissance=?,lieu_naiss=?,
               deces=?,lieu_deces=?,vivant=?,generation=?,profession=?,biographie=?
        WHERE id=?
    ")->execute([
        $b['prenom'], $b['nom'],
        $b['nom_naiss']  ?: null,
        $b['genre']      ?? 'male',
        $b['naissance']  ?: null,
        $b['lieu_naiss'] ?: null,
        $b['deces']      ?: null,
        $b['lieu_deces'] ?: null,
        isset($b['deces']) && $b['deces'] ? 0 : 1,
        (int)($b['generation'] ?? 0),
        $b['profession'] ?: null,
        $b['biographie'] ?: null,
        $id,
    ]);
    log_modification('personne', 'modification', "{$b['prenom']} " . nom_famille($b['nom']), $user['nom'], $id);
    json_out(['ok' => true]);
}

// ── PUT reorder fratrie ──────────────────────────────────────────────────────
if ($method === 'PUT' && ($_GET['action'] ?? '') === 'reorder') {
    require_role('admin');
    $b = body();
    $order = $b['order'] ?? [];
    if (!is_array($order) || empty($order)) json_error('order requis');
    $st = $db->prepare('UPDATE personnes SET arbre_ordre=? WHERE id=?');
    foreach ($order as $idx => $pid) {
        $st->execute([$idx, (int)$pid]);
    }
    json_out(['ok' => true]);
}

// ── DELETE supprimer ─────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin');
    $p = $db->prepare('SELECT prenom, nom FROM personnes WHERE id=?');
    $p->execute([$id]); $p = $p->fetch();
    $db->prepare('DELETE FROM personnes WHERE id=?')->execute([$id]);
    if ($p) log_modification('personne', 'suppression', "{$p['prenom']} " . nom_famille($p['nom']), $user['nom'], $id);
    json_out(['ok' => true]);
}

// ════════════════════════════════════════════════════════════════════
//  SOUS-RESSOURCES
// ════════════════════════════════════════════════════════════════════

// ── LIENS ────────────────────────────────────────────────────────────────────
if ($sub === 'liens') {
    require_role('admin', 'editeur');

    if ($method === 'POST') {
        $b = body();
        try {
            $db->prepare("INSERT INTO liens (personne_a,personne_b,type,date_debut,date_fin,notes) VALUES (?,?,?,?,?,?)")
               ->execute([$id, $b['personne_b'], $b['type'], $b['date_debut'] ?: null, $b['date_fin'] ?: null, $b['notes'] ?: null]);
            json_out(['id' => $db->lastInsertId()]);
        } catch (PDOException) {
            json_error('Lien déjà existant', 409);
        }
    }

    if ($method === 'PUT' && $subid) {
        $b = body();
        $db->prepare('UPDATE liens SET type=?,date_debut=?,date_fin=?,notes=? WHERE id=? AND (personne_a=? OR personne_b=?)')
           ->execute([$b['type'], $b['date_debut'] ?: null, $b['date_fin'] ?: null, $b['notes'] ?: null, $subid, $id, $id]);
        json_out(['ok' => true]);
    }

    if ($method === 'DELETE' && $subid) {
        $db->prepare('DELETE FROM liens WHERE id=? AND (personne_a=? OR personne_b=?)')->execute([$subid, $id, $id]);
        json_out(['ok' => true]);
    }
}

// ── PHOTOS ───────────────────────────────────────────────────────────────────
if ($sub === 'photos') {
    require_role('admin', 'editeur');

    if ($method === 'POST') {
        if (empty($_FILES['photo'])) json_error('Aucun fichier');
        $result = save_photo($_FILES['photo'], $id);
        $pn = $db->prepare('SELECT prenom, nom FROM personnes WHERE id=?'); $pn->execute([$id]); $pn = $pn->fetch(); $pn = $pn ? trim($pn['prenom'] . ' ' . nom_famille($pn['nom'])) : '';
        log_modification('personne', 'ajout', 'Photo : ' . $pn, $user['nom'], $id);
        json_out($result);
    }

    // Définir photo principale
    if ($method === 'PUT' && $subid) {
        $db->prepare('UPDATE personnes SET photo_id=? WHERE id=?')->execute([$subid, $id]);
        json_out(['ok' => true]);
    }

    if ($method === 'DELETE' && $subid) {
        $photo = $db->prepare('SELECT * FROM photos WHERE id=?');
        $photo->execute([$subid]); $photo = $photo->fetch();
        if ($photo) {
            delete_file($photo['chemin']); delete_file($photo['chemin_thumb']);
            $db->prepare('DELETE FROM photos WHERE id=?')->execute([$subid]);
            // Réassigner photo principale si besoin
            $p = $db->prepare('SELECT photo_id FROM personnes WHERE id=?');
            $p->execute([$id]); $p = $p->fetch();
            if ((int)$p['photo_id'] === $subid) {
                $next = $db->prepare('SELECT id FROM photos WHERE personne_id=? ORDER BY ordre LIMIT 1');
                $next->execute([$id]); $next = $next->fetch();
                $db->prepare('UPDATE personnes SET photo_id=? WHERE id=?')->execute([$next['id'] ?? null, $id]);
            }
        }
        json_out(['ok' => true]);
    }
}

json_error('Requête non reconnue', 400);

// ─────────────────────────────────────────────────────────────
//  Helpers photo
// ─────────────────────────────────────────────────────────────
function save_photo(array $file, int $personne_id): array {
    global $db;
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Erreur upload');
    if ($file['size']  > MAX_UPLOAD_SIZE)  json_error('Fichier trop volumineux (max 20 Mo)');
    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, ['image/jpeg','image/png','image/webp','image/gif'], true)) json_error('Format non supporté');

    $name  = bin2hex(random_bytes(12));
    $dest  = UPLOAD_DIR . $name . '.jpg';
    $thumb = THUMB_DIR  . $name . '_thumb.jpg';

    // Redimensionnement avec GD (disponible sur tous les hébergements mutualisés)
    $src_img = match($mime) {
        'image/png'  => imagecreatefrompng($file['tmp_name']),
        'image/gif'  => imagecreatefromgif($file['tmp_name']),
        'image/webp' => imagecreatefromwebp($file['tmp_name']),
        default      => imagecreatefromjpeg($file['tmp_name']),
    };
    if (!$src_img) json_error('Impossible de lire l\'image');

    $ow = imagesx($src_img); $oh = imagesy($src_img);

    // Original max 1600px
    if ($ow > 1600 || $oh > 1600) {
        $ratio  = min(1600/$ow, 1600/$oh);
        $nw = (int)round($ow * $ratio); $nh = (int)round($oh * $ratio);
        $img = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($img, $src_img, 0,0,0,0, $nw,$nh,$ow,$oh);
        imagejpeg($img, $dest, 85); imagedestroy($img);
    } else {
        imagejpeg($src_img, $dest, 85);
    }

    // Thumbnail 300×300 crop center
    $tw = 300; $th = 300;
    $ratio_c = max($tw/$ow, $th/$oh);
    $cw = (int)round($tw/$ratio_c); $ch = (int)round($th/$ratio_c);
    $cx = (int)round(($ow-$cw)/2);  $cy = (int)round(($oh-$ch)/2);
    $timg = imagecreatetruecolor($tw, $th);
    imagecopyresampled($timg, $src_img, 0,0,$cx,$cy, $tw,$th,$cw,$ch);
    imagejpeg($timg, $thumb, 80); imagedestroy($timg);
    imagedestroy($src_img);

    $chemin       = UPLOAD_URL . $name . '.jpg';
    $chemin_thumb = THUMB_URL  . $name . '_thumb.jpg';

    $st = $db->prepare('INSERT INTO photos (personne_id,chemin,chemin_thumb,legende,date_photo,ordre) VALUES (?,?,?,?,?,?)');
    $st->execute([$personne_id, $chemin, $chemin_thumb, $_POST['legende'] ?? null, $_POST['date_photo'] ?? null, (int)($_POST['ordre'] ?? 0)]);
    $photo_id = $db->lastInsertId();

    // Première photo → photo principale
    $p = $db->prepare('SELECT photo_id FROM personnes WHERE id=?');
    $p->execute([$personne_id]); $p = $p->fetch();
    if (!$p['photo_id']) $db->prepare('UPDATE personnes SET photo_id=? WHERE id=?')->execute([$photo_id, $personne_id]);

    return ['id' => $photo_id, 'chemin' => $chemin, 'chemin_thumb' => $chemin_thumb];
}

function delete_file(?string $path): void {
    if (!$path) return;
    $full = __DIR__ . '/../' . $path;
    if (file_exists($full)) @unlink($full);
}
