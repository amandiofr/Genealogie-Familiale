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
        SELECT r.*,
          COALESCE(
            (SELECT chemin_thumb FROM recette_photos WHERE id=r.photo_id AND recette_id=r.id LIMIT 1),
            (SELECT chemin_thumb FROM recette_photos WHERE recette_id=r.id ORDER BY ordre LIMIT 1)
          ) AS thumb
        FROM recettes r
        ORDER BY r.titre ASC
    ")->fetchAll();
    json_out($rows);
}

if ($method === 'GET' && $id) {
    $st = $db->prepare('SELECT * FROM recettes WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
    if (!$r) json_error('Introuvable', 404);

    $ph = $db->prepare('SELECT * FROM recette_photos WHERE recette_id=? ORDER BY ordre'); $ph->execute([$id]); $r['photos'] = $ph->fetchAll();
    json_out($r);
}

// ── POST créer / PUT modifier (un champ absent garde sa valeur) ──────────────
if (($method === 'POST' && !$id || $method === 'PUT' && $id) && !$sub) {
    require_role('admin', 'editeur');
    $b = body() + ($id ? ligne_ou_404($db, 'recettes', $id) : []);
    if (empty($b['titre']) || empty($b['contenu'])) json_error('Titre et contenu requis');
    $valeurs = [$b['titre'], champ($b, 'description'), champ($b, 'ingredients'), $b['contenu'], champ($b, 'date_recette'), champ($b, 'auteur')];
    if ($id) {
        $db->prepare('UPDATE recettes SET titre=?,description=?,ingredients=?,contenu=?,date_recette=?,auteur=? WHERE id=?')->execute([...$valeurs, $id]);
        log_modification('recette', 'modification', $b['titre'], $user['nom'], $id);
        json_out(['ok' => true]);
    }
    $db->prepare('INSERT INTO recettes (titre,description,ingredients,contenu,date_recette,auteur) VALUES (?,?,?,?,?,?)')->execute($valeurs);
    $rid = (int)$db->lastInsertId(); // avant log_modification(), qui insère aussi une ligne
    log_modification('recette', 'ajout', $b['titre'], $user['nom'], $rid);
    json_out(['id' => $rid]);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id && !$sub) {
    require_role('admin', 'editeur');
    $ligne = ligne_ou_404($db, 'recettes', $id);
    supprimer_avec_photos($db, 'recette', $id);
    log_modification('recette', 'suppression', $ligne['titre'], $user['nom'], $id);
    json_out(['ok' => true]);
}

if ($sub === 'photos' && $id) photos_api($db, $user, 'recette', 'recette', $id, $subid, fn($l) => $l['titre']);

json_error('Requête non reconnue', 400);
