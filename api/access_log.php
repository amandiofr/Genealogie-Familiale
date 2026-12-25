<?php
require_once __DIR__ . '/../config.php';
$currentUser = require_auth();
header('Content-Type: application/json; charset=utf-8');
$db = pdo();

const CONSULTATIONS_TYPES = ['vue', 'personne', 'evenement', 'anecdote', 'tresor', 'recette', 'auto'];

if (method_is('POST')) {
    $b = body();
    if (!in_array($b['type'] ?? '', CONSULTATIONS_TYPES, true)) json_error('Type inconnu');
    $db->prepare('INSERT INTO access_log (utilisateur_id, login, nom, ip, type, element_id, element_name) VALUES (?,?,?,?,?,?,?)')
       ->execute([
           $currentUser['id'],
           $currentUser['email'],
           $currentUser['nom'],
           $_SERVER['REMOTE_ADDR'] ?? null, // pas X-Forwarded-For : le visiteur peut y écrire ce qu'il veut
           $b['type'],
           (int)($b['element_id'] ?? 0) ?: null,
           isset($b['element_name']) ? mb_substr((string)$b['element_name'], 0, 255) : null,
       ]);
    json_out(['ok' => true]);
}

if (method_is('GET')) {
    require_role('admin');
    $limit  = max(1, min((int)($_GET['limit'] ?? 100), 200));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $st = $db->prepare('SELECT * FROM access_log ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
    $st->execute([$limit, $offset]);
    json_out($st->fetchAll());
}

json_error('Méthode non supportée', 405);
