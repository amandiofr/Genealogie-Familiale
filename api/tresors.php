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

if ($method === 'GET' && !$id) {
    $rows = $db->query("
        SELECT t.*,
          GROUP_CONCAT(DISTINCT p.prenom ORDER BY p.prenom SEPARATOR ', ') AS personnes_noms,
          GROUP_CONCAT(DISTINCT tp.personne_id) AS personne_ids,
          COALESCE(
            (SELECT chemin_thumb FROM tresor_photos WHERE id=t.photo_id AND tresor_id=t.id LIMIT 1),
            (SELECT chemin_thumb FROM tresor_photos WHERE tresor_id=t.id ORDER BY ordre LIMIT 1)
          ) AS thumb
        FROM tresors t
        LEFT JOIN tresor_personnes tp ON tp.tresor_id=t.id
        LEFT JOIN personnes p ON p.id=tp.personne_id
        GROUP BY t.id
        ORDER BY t.date_tresor IS NULL, t.date_tresor DESC, t.created_at DESC
    ")->fetchAll();
    foreach ($rows as &$row) {
        $row['personne_ids'] = $row['personne_ids']
            ? array_map('intval', explode(',', $row['personne_ids'])) : [];
    }
    json_out($rows);
}

if ($method === 'GET' && $id) {
    $st = $db->prepare('SELECT * FROM tresors WHERE id=?'); $st->execute([$id]); $t = $st->fetch();
    if (!$t) json_error('Introuvable', 404);

    $pp = $db->prepare("SELECT p.id,p.prenom,p.nom,p.genre,ph.chemin_thumb FROM tresor_personnes tp JOIN personnes p ON p.id=tp.personne_id LEFT JOIN photos ph ON ph.id=p.photo_id WHERE tp.tresor_id=?");
    $pp->execute([$id]); $t['personnes'] = $pp->fetchAll();

    $ph = $db->prepare('SELECT * FROM tresor_photos WHERE tresor_id=? ORDER BY ordre'); $ph->execute([$id]); $t['photos'] = $ph->fetchAll();
    json_out($t);
}

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b = body() + ($id ? ligne_ou_404($db, 'tresors', $id) : []);
    if (empty($b['titre']) || empty($b['contenu'])) json_error('Titre et contenu requis');
    $nouveau = !$id;
    $id = en_transaction($db, function () use ($db, $b, $id) {
        $valeurs = [$b['titre'], $b['contenu'], champ($b, 'date_tresor'), champ($b, 'auteur')];
        if ($id) $db->prepare('UPDATE tresors SET titre=?,contenu=?,date_tresor=?,auteur=? WHERE id=?')->execute([...$valeurs, $id]);
        else {
            $db->prepare('INSERT INTO tresors (titre,contenu,date_tresor,auteur) VALUES (?,?,?,?)')->execute($valeurs);
            $id = (int)$db->lastInsertId();
        }
        if (isset($b['personnes'])) remplacer_personnes($db, 'tresor_personnes', 'tresor_id', $id, $b['personnes']);
        return $id;
    });
    log_modification('tresor', $nouveau ? 'ajout' : 'modification', $b['titre'], $user['nom'], $id);
    json_out($nouveau ? ['id' => $id] : ['ok' => true]);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin', 'editeur');
    $ligne = ligne_ou_404($db, 'tresors', $id);
    supprimer_avec_photos($db, 'tresor', $id);
    log_modification('tresor', 'suppression', $ligne['titre'], $user['nom'], $id);
    json_out(['ok' => true]);
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'tresor', 'tresor', $id, $subid, fn($l) => $l['titre']);

json_error('Requête non reconnue', 400);
