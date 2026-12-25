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
          p.id AS owner_id, p.prenom AS owner_prenom, p.nom AS owner_nom, p.genre AS owner_genre,
          (SELECT chemin_thumb FROM photos WHERE id=p.photo_id LIMIT 1) AS owner_thumb,
          COALESCE(
            (SELECT chemin_thumb FROM auto_photos WHERE id=a.photo_id AND auto_id=a.id LIMIT 1),
            (SELECT chemin_thumb FROM auto_photos WHERE auto_id=a.id ORDER BY ordre LIMIT 1)
          ) AS thumb
        FROM autos a
        LEFT JOIN personnes p ON p.id=a.personne_id
        ORDER BY a.annee IS NULL, a.annee ASC, a.created_at ASC
    ")->fetchAll();
    json_out($rows);
}

if ($method === 'GET' && $id) {
    $st = $db->prepare("
        SELECT a.*,
          p.id AS owner_id, p.prenom AS owner_prenom, p.nom AS owner_nom, p.genre AS owner_genre,
          (SELECT chemin_thumb FROM photos WHERE id=p.photo_id LIMIT 1) AS owner_thumb
        FROM autos a
        LEFT JOIN personnes p ON p.id=a.personne_id
        WHERE a.id=?
    "); $st->execute([$id]); $a = $st->fetch();
    if (!$a) json_error('Introuvable', 404);

    $ph = $db->prepare('SELECT * FROM auto_photos WHERE auto_id=? ORDER BY ordre'); $ph->execute([$id]); $a['photos'] = $ph->fetchAll();
    json_out($a);
}

$nomAuto = fn(array $a) => trim($a['marque'] . ' ' . ($a['modele'] ?? ''));

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b = body() + ($id ? ligne_ou_404($db, 'autos', $id) : []);
    if (empty($b['marque'])) json_error('Marque requise');
    $valeurs = [$b['marque'], champ($b, 'modele'), champ($b, 'annee'), champ($b, 'couleur'), champ($b, 'description'), champ($b, 'personne_id')];
    if ($id) {
        $db->prepare('UPDATE autos SET marque=?, modele=?, annee=?, couleur=?, description=?, personne_id=? WHERE id=?')->execute([...$valeurs, $id]);
        log_modification('auto', 'modification', $nomAuto($b), $user['nom'], $id);
        json_out(['ok' => true]);
    }
    $db->prepare('INSERT INTO autos (marque, modele, annee, couleur, description, personne_id) VALUES (?,?,?,?,?,?)')->execute($valeurs);
    $aid = (int)$db->lastInsertId();
    log_modification('auto', 'ajout', $nomAuto($b), $user['nom'], $aid);
    json_out(['id' => $aid]);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin', 'editeur');
    $ligne = ligne_ou_404($db, 'autos', $id);
    supprimer_avec_photos($db, 'auto', $id);
    log_modification('auto', 'suppression', $nomAuto($ligne), $user['nom'], $id);
    json_out(['ok' => true]);
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'auto', 'auto', $id, $subid, $nomAuto);

json_error('Requête non reconnue', 400);
