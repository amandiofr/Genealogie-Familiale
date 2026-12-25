<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/photos.php';
header('Content-Type: application/json; charset=utf-8');

$user   = require_auth();
$db     = pdo();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id']    ?? 0);
$sub    = $_GET['sub']   ?? '';
$subid  = (int)($_GET['subid'] ?? 0);

// ── GET liste ────────────────────────────────────────────────────────────────
if ($method === 'GET' && !$id) {
    $rows = $db->query("
        SELECT e.*,
          (SELECT COUNT(*) FROM evenement_personnes WHERE evenement_id=e.id) AS nb_personnes,
          (SELECT GROUP_CONCAT(DISTINCT personne_id) FROM evenement_personnes WHERE evenement_id=e.id) AS personne_ids,
          COALESCE(
            (SELECT chemin_thumb FROM evenement_photos WHERE id=e.photo_id LIMIT 1),
            (SELECT chemin_thumb FROM evenement_photos WHERE evenement_id=e.id ORDER BY ordre ASC, id ASC LIMIT 1)
          ) AS thumb
        FROM evenements e ORDER BY e.date_debut ASC, e.created_at ASC
    ")->fetchAll();
    foreach ($rows as &$row) {
        $row['personne_ids'] = $row['personne_ids']
            ? array_map('intval', explode(',', $row['personne_ids'])) : [];
    }
    json_out($rows);
}

// ── GET détail ───────────────────────────────────────────────────────────────
if ($method === 'GET' && $id) {
    $st = $db->prepare('SELECT * FROM evenements WHERE id=?');
    $st->execute([$id]); $e = $st->fetch();
    if (!$e) json_error('Introuvable', 404);

    $pp = $db->prepare("
        SELECT p.id,p.prenom,p.nom,p.genre,ep.role, ph.chemin_thumb
        FROM evenement_personnes ep
        JOIN personnes p ON p.id=ep.personne_id
        LEFT JOIN photos ph ON ph.id=p.photo_id
        WHERE ep.evenement_id=?
    ");
    $pp->execute([$id]); $e['personnes'] = $pp->fetchAll();

    $ph = $db->prepare('SELECT * FROM evenement_photos WHERE evenement_id=? ORDER BY ordre');
    $ph->execute([$id]); $e['photos'] = $ph->fetchAll();

    // Résoudre la photo préférée (thumb pour l'avatar)
    $e['thumb'] = null;
    foreach ($e['photos'] as $p) {
        if ($e['photo_id'] && $p['id'] == $e['photo_id']) { $e['thumb'] = $p['chemin_thumb']; break; }
    }
    if (!$e['thumb'] && !empty($e['photos'])) $e['thumb'] = $e['photos'][0]['chemin_thumb'];

    json_out($e);
}

// ── Description lisible pour le journal ──────────────────────────────────────
function buildEvtDesc(array $b, PDO $db): string {
    $prenoms = [];
    if (!empty($b['personnes'])) {
        $ids = array_values(array_map('intval', array_column($b['personnes'], 'id')));
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st = $db->prepare("SELECT prenom FROM personnes WHERE id IN ($ph)");
            $st->execute($ids);
            $prenoms = $st->fetchAll(PDO::FETCH_COLUMN);
        }
    }
    $who    = $prenoms ? implode(' & ', array_slice($prenoms, 0, 3)) : '';
    $lieu   = trim($b['lieu'] ?? '');
    $year   = !empty($b['date_debut']) ? substr($b['date_debut'], 0, 4) : '';
    $plural = count($prenoms) > 1;

    switch ($b['type'] ?? '') {
        case 'demenagement':
            $verb  = $plural ? 'déménagent à' : 'déménage à';
            $parts = array_filter([$who ?: null, $verb, $lieu ?: null, $year ? "en $year" : null]);
            return implode(' ', $parts) ?: $b['titre'];
        case 'mariage':
            $verb  = $plural ? 'se marient' : 'se marie';
            $parts = array_filter([$who ?: null, $verb, $lieu ? "à $lieu" : null, $year ? "en $year" : null]);
            return implode(' ', $parts) ?: $b['titre'];
        case 'reunion':
            $parts = array_filter(['Réunion', $lieu ? "à $lieu" : null, $year ? "en $year" : null, $who ? "— $who" : null]);
            return implode(' ', $parts) ?: $b['titre'];
        default:
            return $year && !str_contains($b['titre'], $year) ? "{$b['titre']} ($year)" : $b['titre'];
    }
}

/** Un déménagement se saisit dans la fiche d'une personne : il est journalisé comme une modification de cette personne. */
function journal_evenement(PDO $db, string $action, array $b, string $auteur, int $id): void {
    if (!isset($b['personnes'])) {
        $st = $db->prepare('SELECT personne_id AS id FROM evenement_personnes WHERE evenement_id=?');
        $st->execute([$id]);
        $b['personnes'] = $st->fetchAll();
    }
    if ($b['type'] === 'demenagement') log_modification('personne', 'modification', buildEvtDesc($b, $db), $auteur, (int)($b['personnes'][0]['id'] ?? 0));
    else log_modification('evenement', $action, buildEvtDesc($b, $db), $auteur, $id);
}

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b = body() + ($id ? ligne_ou_404($db, 'evenements', $id) : []);
    if (empty($b['titre']) || empty($b['type'])) json_error('Titre et type requis');
    $nouveau = !$id;
    $id = en_transaction($db, function () use ($db, $b, $id) {
        $valeurs = [$b['titre'], $b['type'], champ($b, 'date_debut'), champ($b, 'date_fin'), champ($b, 'lieu'), champ($b, 'description')];
        if ($id) $db->prepare('UPDATE evenements SET titre=?,type=?,date_debut=?,date_fin=?,lieu=?,description=? WHERE id=?')->execute([...$valeurs, $id]);
        else {
            $db->prepare('INSERT INTO evenements (titre,type,date_debut,date_fin,lieu,description) VALUES (?,?,?,?,?,?)')->execute($valeurs);
            $id = (int)$db->lastInsertId();
        }
        if (isset($b['personnes'])) {
            // Les formulaires n'envoient pas les rôles : garder ceux des participants conservés
            $st = $db->prepare('SELECT personne_id, role FROM evenement_personnes WHERE evenement_id=?');
            $st->execute([$id]);
            $roles = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            $db->prepare('DELETE FROM evenement_personnes WHERE evenement_id=?')->execute([$id]);
            $ins = $db->prepare('INSERT IGNORE INTO evenement_personnes (evenement_id,personne_id,role) VALUES (?,?,?)');
            foreach ($b['personnes'] as $p) $ins->execute([$id, $p['id'], $p['role'] ?? $roles[(int)$p['id']] ?? null]);
        }
        return $id;
    });
    journal_evenement($db, $nouveau ? 'ajout' : 'modification', $b, $user['nom'], $id);
    json_out($nouveau ? ['id' => $id] : ['ok' => true]);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin', 'editeur');
    $ligne = ligne_ou_404($db, 'evenements', $id);
    supprimer_avec_photos($db, 'evenement', $id);
    log_modification('evenement', 'suppression', $ligne['titre'], $user['nom'], $id);
    json_out(['ok' => true]);
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'evenement', 'evenement', $id, $subid, fn($l) => $l['titre']);

json_error('Requête non reconnue', 400);
