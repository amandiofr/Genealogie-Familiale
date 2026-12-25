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
        SELECT a.*,
          GROUP_CONCAT(DISTINCT p.prenom ORDER BY p.prenom SEPARATOR ', ') AS personnes_noms,
          GROUP_CONCAT(DISTINCT ap.personne_id) AS personne_ids,
          COALESCE(
            (SELECT chemin_thumb FROM anecdote_photos WHERE id=a.photo_id AND anecdote_id=a.id LIMIT 1),
            (SELECT chemin_thumb FROM anecdote_photos WHERE anecdote_id=a.id ORDER BY ordre LIMIT 1)
          ) AS thumb
        FROM anecdotes a
        LEFT JOIN anecdote_personnes ap ON ap.anecdote_id=a.id
        LEFT JOIN personnes p ON p.id=ap.personne_id
        GROUP BY a.id
        ORDER BY a.date_anec IS NULL, a.date_anec DESC, a.created_at DESC
    ")->fetchAll();
    foreach ($rows as &$row) {
        $row['personne_ids'] = $row['personne_ids']
            ? array_map('intval', explode(',', $row['personne_ids'])) : [];
    }
    json_out($rows);
}

if ($method === 'GET' && $id) {
    $st = $db->prepare('SELECT * FROM anecdotes WHERE id=?'); $st->execute([$id]); $a = $st->fetch();
    if (!$a) json_error('Introuvable',404);

    $pp = $db->prepare("SELECT p.id,p.prenom,p.nom,p.genre,ph.chemin_thumb FROM anecdote_personnes ap JOIN personnes p ON p.id=ap.personne_id LEFT JOIN photos ph ON ph.id=p.photo_id WHERE ap.anecdote_id=?");
    $pp->execute([$id]); $a['personnes'] = $pp->fetchAll();

    $ph = $db->prepare('SELECT * FROM anecdote_photos WHERE anecdote_id=? ORDER BY ordre'); $ph->execute([$id]); $a['photos'] = $ph->fetchAll();
    json_out($a);
}

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b = body() + ($id ? ligne_ou_404($db, 'anecdotes', $id) : []);
    if (empty($b['titre']) || empty($b['contenu'])) json_error('Titre et contenu requis');
    $nouveau = !$id;
    $id = en_transaction($db, function () use ($db, $b, $id) {
        $valeurs = [$b['titre'], $b['contenu'], champ($b, 'date_anec'), champ($b, 'auteur')];
        if ($id) $db->prepare('UPDATE anecdotes SET titre=?,contenu=?,date_anec=?,auteur=? WHERE id=?')->execute([...$valeurs, $id]);
        else {
            $db->prepare('INSERT INTO anecdotes (titre,contenu,date_anec,auteur) VALUES (?,?,?,?)')->execute($valeurs);
            $id = (int)$db->lastInsertId();
        }
        if (isset($b['personnes'])) remplacer_personnes($db, 'anecdote_personnes', 'anecdote_id', $id, $b['personnes']);
        return $id;
    });
    log_modification('anecdote', $nouveau ? 'ajout' : 'modification', $b['titre'], $user['nom'], $id);
    json_out($nouveau ? ['id' => $id] : ['ok' => true]);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin', 'editeur');
    $ligne = ligne_ou_404($db, 'anecdotes', $id);
    supprimer_avec_photos($db, 'anecdote', $id);
    log_modification('anecdote', 'suppression', $ligne['titre'], $user['nom'], $id);
    json_out(['ok' => true]);
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'anecdote', 'anecdote', $id, $subid, fn($l) => $l['titre']);

json_error('Requête non reconnue', 400);
