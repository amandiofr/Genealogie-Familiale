<?php
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$user   = require_role('admin');
$db     = pdo();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

// GET — liste
if ($method === 'GET' && !$id) {
    $rows = $db->query('SELECT id,nom,email,role,created_at FROM utilisateurs ORDER BY id')->fetchAll();
    // Inclure les arbres assignés pour chaque utilisateur
    $auRows = $db->query('SELECT utilisateur_id, arbre_id FROM arbre_utilisateurs')->fetchAll();
    $auMap = [];
    foreach ($auRows as $r) $auMap[$r['utilisateur_id']][] = $r['arbre_id'];
    foreach ($rows as &$u) $u['arbres'] = $auMap[$u['id']] ?? [];
    json_out($rows);
}

/** Enregistre un compte ; l'e-mail et le rôle sont contrôlés avant. */
function compte_enregistrer(PDO $db, string $sql, array $valeurs): void {
    try {
        $db->prepare($sql)->execute($valeurs);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') json_error('Email déjà utilisé', 409);
        throw $e;
    }
}
function compte_verifier(array $b): void {
    if (trim($b['nom'] ?? '') === '' || trim($b['email'] ?? '') === '') json_error('Champs requis manquants');
    if (!in_array($b['role'] ?? '', ['admin', 'editeur', 'lecteur'], true)) json_error('Rôle invalide');
}
function est_dernier_admin(PDO $db, array $compte): bool {
    return $compte['role'] === 'admin' && $db->query("SELECT COUNT(*) FROM utilisateurs WHERE role='admin'")->fetchColumn() <= 1;
}

// POST — créer
if ($method === 'POST') {
    $b = body() + ['role' => 'lecteur'];
    if (empty($b['password'])) json_error('Champs requis manquants');
    compte_verifier($b);
    compte_enregistrer($db, 'INSERT INTO utilisateurs (nom,email,password,role) VALUES (?,?,?,?)',
        [trim($b['nom']), trim($b['email']), hacher_mot_de_passe($b['password']), $b['role']]);
    json_out(['id' => $db->lastInsertId()]);
}

// PUT — modifier (un champ absent garde sa valeur)
if ($method === 'PUT' && $id) {
    $compte = ligne_ou_404($db, 'utilisateurs', $id);
    $b      = body();
    $hash   = empty($b['password']) ? $compte['password'] : hacher_mot_de_passe($b['password']);
    $b     += $compte;
    compte_verifier($b);
    if ($b['role'] !== 'admin' && est_dernier_admin($db, $compte)) json_error('Impossible de retirer le dernier administrateur');

    en_transaction($db, function () use ($db, $b, $hash, $id, $compte) {
        compte_enregistrer($db, 'UPDATE utilisateurs SET nom=?,email=?,role=?,password=? WHERE id=?',
            [trim($b['nom']), trim($b['email']), $b['role'], $hash, $id]);
        if ($hash !== $compte['password']) deconnecter_appareils($id);
        if (is_array($b['arbres'] ?? null)) {
            $db->prepare('DELETE FROM arbre_utilisateurs WHERE utilisateur_id=?')->execute([$id]);
            $st = $db->prepare('INSERT IGNORE INTO arbre_utilisateurs (arbre_id, utilisateur_id) VALUES (?,?)');
            foreach (array_filter($b['arbres']) as $arbreId) $st->execute([$arbreId, $id]);
        }
    });
    json_out(['ok' => true]);
}

// DELETE — supprimer
if ($method === 'DELETE' && $id) {
    if (est_dernier_admin($db, ligne_ou_404($db, 'utilisateurs', $id))) json_error('Impossible de supprimer le dernier administrateur');
    $db->prepare('DELETE FROM utilisateurs WHERE id=?')->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Méthode non supportée', 405);
