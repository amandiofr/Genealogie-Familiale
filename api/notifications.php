<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

require_role('admin');
$db     = pdo();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

// ── GET liste des emails avec leurs arbres ────────────────────────────────────
if ($method === 'GET') {
    $emails = $db->query("SELECT id, email FROM notification_emails ORDER BY created_at")->fetchAll();
    $subs   = $db->query("SELECT email_id, arbre_id FROM notification_email_arbres")->fetchAll();
    $subMap = [];
    foreach ($subs as $s) $subMap[(int)$s['email_id']][] = $s['arbre_id'];
    foreach ($emails as &$e) {
        $e['id']     = (int)$e['id'];
        $e['arbres'] = $subMap[$e['id']] ?? [];
    }
    json_out($emails);
}

// ── POST ajouter un email ─────────────────────────────────────────────────────
if ($method === 'POST') {
    $b     = body();
    $email = trim($b['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Adresse email invalide');
    try {
        $db->prepare("INSERT INTO notification_emails (email) VALUES (?)")->execute([$email]);
        json_out(['id' => (int)$db->lastInsertId(), 'email' => $email, 'arbres' => []]);
    } catch (\PDOException) {
        json_error('Email déjà enregistré', 409);
    }
}

// ── PUT mettre à jour les arbres d'un email (liste vide = tous les arbres, y compris futurs) ───────────────────────────────────
if ($method === 'PUT' && $id) {
    $b      = body();
    $arbres = is_array($b['arbres'] ?? null) ? array_values(array_filter(array_map('trim', $b['arbres']))) : [];
    ligne_ou_404($db, 'notification_emails', $id);
    en_transaction($db, function () use ($db, $id, $arbres) {
        $db->prepare('DELETE FROM notification_email_arbres WHERE email_id=?')->execute([$id]);
        $ins = $db->prepare('INSERT IGNORE INTO notification_email_arbres (email_id, arbre_id) VALUES (?,?)');
        foreach ($arbres as $a) $ins->execute([$id, $a]);
    });
    json_out(['ok' => true]);
}

// ── DELETE supprimer un email ─────────────────────────────────────────────────
if ($method === 'DELETE' && $id) {
    $db->prepare("DELETE FROM notification_emails WHERE id=?")->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Requête non reconnue', 400);
