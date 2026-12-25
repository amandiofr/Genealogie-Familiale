<?php
// ─────────────────────────────────────────────────────────────
//  HELPERS — fonctions utilitaires partagées par toutes les API
// ─────────────────────────────────────────────────────────────

// ── PDO singleton ─────────────────────────────────────────────
function pdo(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// ── Nom de famille affiché ────────────────────────────────────
// Toujours la même forme : initiale en majuscule pour chaque nom
// (« lopes da SILVA-ferreira » → « Lopes da Silva-Ferreira »), particules en minuscules.
// Même règle que fmtNom() dans js/init.js et js/utils.js.
function nom_famille(?string $s): string {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    if ($s === '') return '';
    static $particules = ['de','da','do','das','dos','e','d','di','du','des','del','della','van','von','der','den','y'];
    $cap = fn(string $x) => preg_replace_callback("/(^|[-'’])(\\p{L})/u", fn($m) => $m[1] . mb_strtoupper($m[2]), $x);
    $mots = array_map(function ($w) use ($particules, $cap) {
        if (in_array($w, $particules, true)) return $w;
        if (preg_match("/^(d['’])(.+)$/u", $w, $m)) return $m[1] . $cap($m[2]);
        return $cap($w);
    }, explode(' ', mb_strtolower($s)));
    return implode(' ', $mots);
}

// ── Réponses JSON ─────────────────────────────────────────────
function json_out(mixed $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $msg, int $code = 400): void {
    json_out(['error' => $msg], $code);
}

// ── Requête HTTP ──────────────────────────────────────────────
function method_is(string ...$methods): bool {
    return in_array($_SERVER['REQUEST_METHOD'], $methods, true);
}

function body(): array {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?? [];
}

/** Champ facultatif d'un corps de requête : null s'il est absent ou vide. */
function champ(array $b, string $cle): mixed {
    return ($b[$cle] ?? null) ?: null;
}

/** Ligne $id d'une table, ou réponse 404. */
function ligne_ou_404(PDO $db, string $table, int $id): array {
    $st = $db->prepare("SELECT * FROM $table WHERE id=?");
    $st->execute([$id]);
    $ligne = $st->fetch();
    if (!$ligne) json_error('Introuvable', 404);
    return $ligne;
}

/** Remplace les personnes liées à une anecdote ou à un trésor. */
function remplacer_personnes(PDO $db, string $table, string $col, int $id, array $personneIds): void {
    $db->prepare("DELETE FROM $table WHERE $col=?")->execute([$id]);
    $ins = $db->prepare("INSERT IGNORE INTO $table ($col, personne_id) VALUES (?,?)");
    foreach ($personneIds as $pid) $ins->execute([$id, (int)$pid]);
}

/** Tout ou rien : si une écriture échoue, aucune n'est gardée. */
function en_transaction(PDO $db, callable $f): mixed {
    $db->beginTransaction();
    try {
        $r = $f();
        $db->commit();
        return $r;
    } catch (\Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

// ── Erreurs des API ───────────────────────────────────────────
// Le navigateur attend toujours du JSON : un avertissement PHP affiché dans la réponse la rendrait
// illisible alors que l'enregistrement est fait. Les détails vont dans le journal d'erreurs de PHP.
if (PHP_SAPI !== 'cli' && str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
    ini_set('display_errors', '0');
    set_exception_handler(function (\Throwable $e) {
        error_log((string)$e);
        json_error('Erreur du serveur', 500);
    });
}

// ── Session ───────────────────────────────────────────────────
const REMEMBER_COOKIE = 'GENEALOGIE_REMEMBER';
const REMEMBER_DUREE  = 365 * 24 * 3600; // 1 an

function est_https(): bool {
    return !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true)
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function session_start_once(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('GENEALOGIE_SESS');
        session_set_cookie_params([
            'lifetime' => REMEMBER_DUREE,
            'path'     => '/',
            'secure'   => est_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// ── Authentification ──────────────────────────────────────────
/**
 * Compte connecté, relu en base à chaque requête : un changement de rôle, une suppression ou un
 * accès révoqué compte tout de suite. Chaque connexion a sa ligne dans remember_tokens ; la
 * supprimer déconnecte l'appareil. Sans session (expirée côté serveur), le cookie la rouvre.
 */
function utilisateur_courant(): ?array {
    session_start_once();
    $sql = 'SELECT u.id, u.nom, u.email, u.role, rt.id AS token_id
            FROM remember_tokens rt JOIN utilisateurs u ON u.id = rt.user_id
            WHERE rt.expires_at > NOW() AND ';
    $row = null;
    if (!empty($_SESSION['token_id'])) {
        $st = pdo()->prepare($sql . 'rt.id = ?');
        $st->execute([$_SESSION['token_id']]);
        $row = $st->fetch();
    }
    if (!$row && !empty($_COOKIE[REMEMBER_COOKIE])) {
        $st = pdo()->prepare($sql . 'rt.token_hash = ?');
        $st->execute([hash('sha256', $_COOKIE[REMEMBER_COOKIE])]);
        $row = $st->fetch();
        if ($row) {
            pdo()->prepare('UPDATE remember_tokens SET expires_at=? WHERE id=?')
                 ->execute([date('Y-m-d H:i:s', time() + REMEMBER_DUREE), $row['token_id']]);
        }
    }
    if (!$row) { $_SESSION = []; return null; }
    $_SESSION['token_id'] = (int)$row['token_id'];
    unset($row['token_id'], $_SESSION['user']);
    return $row;
}

/** Mot de passe prêt à enregistrer ; refuse un mot de passe trop court. */
function hacher_mot_de_passe(string $motDePasse): string {
    if (mb_strlen($motDePasse) < 8) json_error('Mot de passe trop court (8 caractères minimum)');
    return password_hash($motDePasse, PASSWORD_BCRYPT);
}

/** Déconnecte tous les appareils d'un compte, sauf celui qui fait la demande si c'est le sien. */
function deconnecter_appareils(int $userId): void {
    pdo()->prepare('DELETE FROM remember_tokens WHERE user_id=? AND id<>?')
         ->execute([$userId, (int)($_SESSION['token_id'] ?? 0)]);
}

function require_auth(): array {
    return utilisateur_courant() ?? json_error('Non authentifié', 401);
}

function require_role(string ...$roles): array {
    $user = require_auth();
    if (!in_array($user['role'], $roles, true)) {
        json_error('Droits insuffisants', 403);
    }
    return $user;
}

// ── Journal des modifications ─────────────────────────────────
function log_modification(string $type, string $action, string $description, ?string $auteur = null, int $object_id = 0): void {
    try {
        $headerAuthor = isset($_SERVER['HTTP_X_AUTHOR_NAME']) ? trim((string)base64_decode($_SERVER['HTTP_X_AUTHOR_NAME'])) : null;
        if ($headerAuthor !== null && $headerAuthor !== '') {
            $auteur = mb_substr($headerAuthor, 0, 100);
        }
        $arbreId = isset($_SERVER['HTTP_X_ARBRE_ID']) ? trim($_SERVER['HTTP_X_ARBRE_ID']) : null;
        if ($arbreId === '') $arbreId = null;
        $db = pdo();
        $db->prepare("INSERT INTO modification_log (type, action, description, auteur, object_id, arbre_id) VALUES (?,?,?,?,?,?)")
           ->execute([$type, $action, mb_substr($description, 0, 500), $auteur, $object_id ?: null, $arbreId]);
        // Debounce : repousser l'envoi d'1h à chaque modification
        $send_after = date('Y-m-d H:i:s', time() + 3600);
        $db->exec('INSERT IGNORE INTO notification_state (id) VALUES (1)');
        $db->prepare('UPDATE notification_state SET send_after=? WHERE id=1')->execute([$send_after]);
    } catch (\Throwable $e) { /* non-bloquant */ }
}
