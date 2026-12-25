<?php
require_once __DIR__ . '/../config.php';

session_start_once();
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';

// ── Connexion ─────────────────────────────────────────────────────────────────
function set_remember_cookie(string $token, int $expire): void {
    setcookie(REMEMBER_COOKIE, $token, [
        'expires'  => $expire,
        'path'     => '/',
        'secure'   => est_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Ouvre une session neuve pour ce compte et garde l'appareil connecté un an. */
function connecter(array $user): void {
    $db = pdo();
    $db->exec('DELETE FROM remember_tokens WHERE expires_at < NOW()');
    session_regenerate_id(true);
    $token  = bin2hex(random_bytes(32));
    $expire = time() + REMEMBER_DUREE;
    $db->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?,?,?)')
       ->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', $expire)]);
    $_SESSION = ['token_id' => (int)$db->lastInsertId()];
    set_remember_cookie($token, $expire);
    json_out(['user' => ['id' => $user['id'], 'nom' => $user['nom'], 'email' => $user['email'], 'role' => $user['role']]]);
}

// ── Limite des tentatives de connexion (par adresse IP) ──────────────────────
// 5 échecs en 15 minutes bloquent la connexion depuis cette IP pendant 15 minutes.
const LOGIN_MAX_FAILS = 5;
const LOGIN_WINDOW    = 900;

function login_throttle_file(): ?string {
    $dir = sys_get_temp_dir() . '/familia_login';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return null;
    return $dir . '/' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.json';
}
function login_recent_fails(?string $file): array {
    if (!$file || !is_file($file)) return [];
    $fails = json_decode((string)@file_get_contents($file), true);
    if (!is_array($fails)) return [];
    $since = time() - LOGIN_WINDOW;
    return array_values(array_filter($fails, fn($t) => is_int($t) && $t > $since));
}
function login_check_blocked(): void {
    $fails = login_recent_fails(login_throttle_file());
    if (count($fails) >= LOGIN_MAX_FAILS) {
        $wait = max(1, (int)ceil((max($fails) + LOGIN_WINDOW - time()) / 60));
        json_error("Trop de tentatives. Réessayer dans $wait min.", 429);
    }
}
function login_record_fail(): void {
    $file = login_throttle_file();
    if (!$file) return;
    $fails = login_recent_fails($file);
    $fails[] = time();
    @file_put_contents($file, json_encode($fails), LOCK_EX);
}
function login_reset_fails(): void {
    $file = login_throttle_file();
    if ($file && is_file($file)) @unlink($file);
}

// ── POST /api/auth.php?action=login ──────────────────────────────────────────
if ($action === 'login' && method_is('POST')) {
    login_check_blocked();
    $b        = body();
    $email    = trim($b['email'] ?? '');
    $password = $b['password'] ?? '';

    if (!$email || !$password) json_error('Champs requis manquants');

    $st = pdo()->prepare('SELECT * FROM utilisateurs WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        login_record_fail();
        json_error('Email ou mot de passe incorrect', 401);
    }
    login_reset_fails();

    connecter($user);
}

// ── POST /api/auth.php?action=logout ─────────────────────────────────────────
if ($action === 'logout' && method_is('POST')) {
    utilisateur_courant(); // retrouve l'appareil, même si la session a expiré
    if (!empty($_SESSION['token_id'])) pdo()->prepare('DELETE FROM remember_tokens WHERE id=?')->execute([$_SESSION['token_id']]);
    set_remember_cookie('', time() - 3600);
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true]);
}

// ── GET /api/auth.php?action=me ───────────────────────────────────────────────
if ($action === 'me' && method_is('GET')) {
    $user = utilisateur_courant();
    if ($user) {
        // Repousse aussi l'expiration du cookie, sans changer le token
        if (!empty($_COOKIE[REMEMBER_COOKIE])) set_remember_cookie($_COOKIE[REMEMBER_COOKIE], time() + REMEMBER_DUREE);
        json_out(['user' => $user]);
    }
    json_error('Non authentifié', 401);
}

// ── GET /api/auth.php?action=autologin&token=xxxx ────────────────────────────
if ($action === 'autologin' && method_is('GET')) {
    $token = $_GET['token'] ?? '';
    if (!$token) json_error('Token manquant', 400);
    $hash = hash('sha256', $token);
    $st = pdo()->prepare('SELECT id, nom, email, role FROM utilisateurs WHERE autologin_token = ?');
    $st->execute([$hash]);
    $user = $st->fetch();
    if (!$user) json_error('Lien invalide ou révoqué', 401);
    connecter($user);
}

// ── POST /api/auth.php?action=gen_autologin ───────────────────────────────────
if ($action === 'gen_autologin' && method_is('POST')) {
    require_role('admin');
    $b   = body();
    $uid = (int)($b['user_id'] ?? 0);
    if (!$uid) json_error('user_id requis');
    $token = bin2hex(random_bytes(32));
    $hash  = hash('sha256', $token);
    pdo()->prepare('UPDATE utilisateurs SET autologin_token=? WHERE id=?')->execute([$hash, $uid]);
    json_out(['token' => $token]);
}

// ── POST /api/auth.php?action=revoke_autologin ────────────────────────────────
if ($action === 'revoke_autologin' && method_is('POST')) {
    require_role('admin');
    $b   = body();
    $uid = (int)($b['user_id'] ?? 0);
    if (!$uid) json_error('user_id requis');
    pdo()->prepare('UPDATE utilisateurs SET autologin_token=NULL WHERE id=?')->execute([$uid]);
    deconnecter_appareils($uid); // y compris ceux connectés par mot de passe : rien ne les distingue en base
    json_out(['ok' => true]);
}

// ── PUT /api/auth.php?action=password ─────────────────────────────────────────
if ($action === 'password' && method_is('PUT')) {
    $user = require_auth();
    $b    = body();
    $row  = pdo()->prepare('SELECT password FROM utilisateurs WHERE id=?');
    $row->execute([$user['id']]);
    $row  = $row->fetch();
    if (!password_verify($b['ancien'] ?? '', $row['password'])) {
        json_error('Ancien mot de passe incorrect');
    }
    $hash = hacher_mot_de_passe((string)($b['nouveau'] ?? ''));
    pdo()->prepare('UPDATE utilisateurs SET password=? WHERE id=?')->execute([$hash, $user['id']]);
    deconnecter_appareils((int)$user['id']);
    json_out(['ok' => true]);
}

json_error('Action inconnue', 404);
