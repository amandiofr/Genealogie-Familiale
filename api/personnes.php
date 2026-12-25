<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/photos.php';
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

$nomPersonne = fn(array $p) => trim($p['prenom'] . ' ' . nom_famille($p['nom']));

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b     = body();
    $avant = $id ? ligne_ou_404($db, 'personnes', $id) : [];
    // Décédé sans date connue (import GEDCOM) : reste décédé tant qu'on n'efface pas une date de décès
    $vivant = $b['vivant'] ?? (empty($avant['deces']) ? $avant['vivant'] ?? 1 : 1);
    $b += $avant;
    if (empty($b['prenom'])) json_error('Prénom requis');
    $valeurs = [
        $b['prenom'], $b['nom'] ?? '', champ($b, 'nom_naiss'), $b['genre'] ?? 'male',
        champ($b, 'naissance'), champ($b, 'lieu_naiss'), champ($b, 'deces'), champ($b, 'lieu_deces'),
        champ($b, 'deces') || !$vivant ? 0 : 1, (int)($b['generation'] ?? 0),
        champ($b, 'profession'), champ($b, 'biographie'),
    ];
    $b['nom'] ??= '';

    if ($id) {
        $db->prepare('UPDATE personnes SET prenom=?,nom=?,nom_naiss=?,genre=?,naissance=?,lieu_naiss=?,
                      deces=?,lieu_deces=?,vivant=?,generation=?,profession=?,biographie=? WHERE id=?')->execute([...$valeurs, $id]);
        log_modification('personne', 'modification', $nomPersonne($b), $user['nom'], $id);
        json_out(['ok' => true]);
    }

    // Le premier lien familial peut être créé avec la personne : { lien: { personne_a, personne_b, type } },
    // où la nouvelle personne est le côté laissé vide. Tout est enregistré, ou rien.
    $horsArbre = empty($b['hors_arbre']) ? 0 : 1;
    $newId = en_transaction($db, function () use ($db, $user, $b, $valeurs, $horsArbre) {
        $db->prepare('INSERT INTO personnes (prenom,nom,nom_naiss,genre,naissance,lieu_naiss,deces,lieu_deces,vivant,generation,profession,biographie,hors_arbre)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([...$valeurs, $horsArbre]);
        $newId = (int)$db->lastInsertId();
        if (!empty($b['lien'])) {
            $l = $b['lien'];
            lien_creer($db, (int)(champ($l, 'personne_a') ?? $newId), (int)(champ($l, 'personne_b') ?? $newId), $l);
        } elseif ($user['role'] !== 'admin' && !$horsArbre) {
            $db->prepare('INSERT IGNORE INTO arbre_utilisateurs (arbre_id, utilisateur_id) VALUES (?,?)')
               ->execute(['p_' . $newId, $user['id']]);
        }
        return $newId;
    });
    log_modification('personne', 'ajout', $nomPersonne($b), $user['nom'], $newId);
    json_out(['id' => $newId]);
}

// ── DELETE supprimer ─────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin');
    $p = ligne_ou_404($db, 'personnes', $id);
    supprimer_avec_photos($db, 'person', $id);
    log_modification('personne', 'suppression', $nomPersonne($p), $user['nom'], $id);
    json_out(['ok' => true]);
}

// ── LIENS ────────────────────────────────────────────────────────────────────
if ($sub === 'liens' && $id) {
    require_role('admin', 'editeur');
    $journal = function (string $action, array $l) use ($db, $user, $nomPersonne, $id) {
        $noms = array_map(fn($pid) => $nomPersonne(ligne_ou_404($db, 'personnes', (int)$pid)), [$l['personne_a'], $l['personne_b']]);
        log_modification('lien', $action, implode(' – ', $noms), $user['nom'], $id);
    };

    if ($method === 'POST') {
        $b = body();
        $lienId = lien_creer($db, $id, (int)($b['personne_b'] ?? 0), $b);
        $journal('ajout', ['personne_a' => $id, 'personne_b' => $b['personne_b']]);
        json_out(['id' => $lienId]);
    }

    $lien = ligne_ou_404($db, 'liens', $subid);
    if (!in_array($id, [(int)$lien['personne_a'], (int)$lien['personne_b']], true)) json_error('Introuvable', 404);

    if ($method === 'PUT') {
        $b = body() + $lien;
        lien_verifier($db, (int)$lien['personne_a'], (int)$lien['personne_b'], (string)$b['type'], $subid);
        $db->prepare('UPDATE liens SET type=?,date_debut=?,date_fin=?,notes=? WHERE id=?')
           ->execute([$b['type'], champ($b, 'date_debut'), champ($b, 'date_fin'), champ($b, 'notes'), $subid]);
        $journal('modification', $lien);
        json_out(['ok' => true]);
    }

    if ($method === 'DELETE') {
        $db->prepare('DELETE FROM liens WHERE id=?')->execute([$subid]);
        $journal('suppression', $lien);
        json_out(['ok' => true]);
    }
}

/** Ajoute un lien après contrôle ; $l : type, date_debut, date_fin, notes. */
function lien_creer(PDO $db, int $a, int $b, array $l): int {
    $type = (string)($l['type'] ?? '');
    lien_verifier($db, $a, $b, $type);
    $db->prepare('INSERT INTO liens (personne_a,personne_b,type,date_debut,date_fin,notes) VALUES (?,?,?,?,?,?)')
       ->execute([$a, $b, $type, champ($l, 'date_debut'), champ($l, 'date_fin'), champ($l, 'notes')]);
    return (int)$db->lastInsertId();
}

/** Refuse un lien impossible : personne absente ou liée à elle-même, doublon, parent qui descend de son enfant. */
function lien_verifier(PDO $db, int $a, int $b, string $type, int $saufLien = 0): void {
    if (!in_array($type, ['conjoint', 'parent_enfant', 'fiancailles'], true)) json_error('Type de lien invalide');
    if ($a === $b) json_error('Une personne ne peut pas être liée à elle-même');
    foreach ([$a, $b] as $pid) ligne_ou_404($db, 'personnes', $pid);

    $st = $db->prepare('SELECT id FROM liens WHERE type=? AND id<>? AND (personne_a=? AND personne_b=? OR personne_a=? AND personne_b=?)');
    // Un couple n'a pas de sens : A-B et B-A sont le même lien
    $st->execute([$type, $saufLien, $a, $b, ...($type === 'parent_enfant' ? [$a, $b] : [$b, $a])]);
    if ($st->fetch()) json_error('Lien déjà existant', 409);

    if ($type === 'parent_enfant') {
        $st = $db->prepare("SELECT personne_a FROM liens WHERE type='parent_enfant' AND personne_b=? AND id<>?");
        for ($file = [$a], $vus = [$a => true]; $file;) {
            $st->execute([array_shift($file), $saufLien]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $parent) {
                if ((int)$parent === $b) json_error('Lien impossible : l\'enfant est déjà un ancêtre du parent', 409);
                if (!isset($vus[(int)$parent])) { $vus[(int)$parent] = true; $file[] = (int)$parent; }
            }
        }
    }
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'person', 'personne', $id, $subid, $nomPersonne);

json_error('Requête non reconnue', 400);
