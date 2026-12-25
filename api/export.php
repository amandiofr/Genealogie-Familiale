<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/gedcom.php';
require_once __DIR__ . '/../lib/photos.php';
require_once __DIR__ . '/../lib/sauvegarde.php';

$user   = require_auth();
$db     = pdo();
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// ── EXPORT GEDCOM ─────────────────────────────────────────────────────────────
if ($action === 'gedcom' && $method === 'GET') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="famille_' . date('Y-m-d') . '.ged"');
    echo build_gedcom($db);
    exit;
}

// ── LIVRE DE FAMILLE (page imprimable → PDF) ─────────────────────────────────
if ($action === 'livre' && $method === 'GET') {
    require_once __DIR__ . '/../lib/livre.php';
    header('Content-Type: text/html; charset=utf-8');
    // Langue, traduction automatique et arbre courant choisis sur le site (?lang=pt&tr=1&arbre=c_12)
    echo build_livre_html($db, true, '../', (string)($_GET['lang'] ?? 'fr'), ($_GET['tr'] ?? '1') !== '0',
                          isset($_GET['arbre']) ? (string)$_GET['arbre'] : null);
    exit;
}

// ── EXPORT JSON ───────────────────────────────────────────────────────────────
if ($action === 'json' && $method === 'GET') {
    $json = sauvegarde_json($db);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="famille_' . date('Y-m-d') . '.json"');
    echo $json;
    exit;
}

// ── EXPORT CSV (ZIP multi-fichiers) ───────────────────────────────────────────
if ($action === 'csv' && $method === 'GET') {
    $zip = new ZipArchive();
    $tmp = tempnam(sys_get_temp_dir(), 'fam_csv_');
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (array_keys(SAUVEGARDE_TABLES) as $table) $zip->addFromString("$table.csv", sauvegarde_csv($db, $table));
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="famille_' . date('Y-m-d') . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

/** Contenu du fichier envoyé pour un import. */
function fichier_importe(): string {
    $f = $_FILES['file'] ?? null;
    if (!$f) json_error((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !$_POST ? 'Fichier trop volumineux' : 'Fichier manquant');
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) json_error('Fichier trop volumineux', 413);
    if ($f['error'] !== UPLOAD_ERR_OK) json_error('Erreur upload');
    return file_get_contents($f['tmp_name']);
}

/** Lance un import ; en cas d'échec, rien n'est enregistré et la raison est affichée. */
function importer(callable $import, string $format): int {
    try {
        return $import();
    } catch (InvalidArgumentException $e) {
        json_error($e->getMessage());
    } catch (Throwable $e) {
        error_log("Import $format : " . $e->getMessage());
        json_error('Import impossible, rien n\'a été enregistré : ' . $e->getMessage(), 500);
    }
}

// ── IMPORT GEDCOM ─────────────────────────────────────────────────────────────
if ($action === 'import-gedcom' && $method === 'POST') {
    require_role('admin');
    $contenu = fichier_importe();
    $n = importer(fn() => import_gedcom($contenu, $db), 'GEDCOM');
    if (!$n) json_error('Aucune personne trouvée dans ce fichier GEDCOM');
    json_out(['imported' => $n, 'message' => "$n personne(s) importée(s)"], 200);
}

// ── IMPORT JSON ───────────────────────────────────────────────────────────────
if ($action === 'import-json' && $method === 'POST') {
    require_role('admin');
    $data = json_decode(fichier_importe(), true);
    if (!is_array($data) || !array_intersect_key($data, SAUVEGARDE_TABLES)) json_error('JSON invalide');
    $n = importer(fn() => import_json($data, $db), 'JSON');
    json_out(['imported' => $n, 'message' => "$n personne(s) importée(s)"]);
}

json_error('Action inconnue', 404);
