<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/gedcom.php';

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
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="famille_' . date('Y-m-d') . '.json"');
    $data = [
        'exported_at'         => date('c'),
        'version'             => '2.0',
        'personnes'           => $db->query('SELECT * FROM personnes')->fetchAll(),
        'liens'               => $db->query('SELECT * FROM liens')->fetchAll(),
        'evenements'          => $db->query('SELECT * FROM evenements')->fetchAll(),
        'evenement_personnes' => $db->query('SELECT * FROM evenement_personnes')->fetchAll(),
        'evenement_photos'    => $db->query('SELECT * FROM evenement_photos')->fetchAll(),
        'anecdotes'           => $db->query('SELECT * FROM anecdotes')->fetchAll(),
        'anecdote_personnes'  => $db->query('SELECT * FROM anecdote_personnes')->fetchAll(),
        'anecdote_photos'     => $db->query('SELECT * FROM anecdote_photos')->fetchAll(),
        'tresors'             => $db->query('SELECT * FROM tresors')->fetchAll(),
        'tresor_personnes'    => $db->query('SELECT * FROM tresor_personnes')->fetchAll(),
        'tresor_photos'       => $db->query('SELECT * FROM tresor_photos')->fetchAll(),
        'recettes'            => $db->query('SELECT * FROM recettes')->fetchAll(),
        'recette_photos'      => $db->query('SELECT * FROM recette_photos')->fetchAll(),
        'autos'               => $db->query('SELECT * FROM autos')->fetchAll(),
        'auto_photos'         => $db->query('SELECT * FROM auto_photos')->fetchAll(),
        'reactions'           => $db->query('SELECT * FROM reactions')->fetchAll(),
        'photo_tags'          => $db->query('SELECT * FROM photo_tags')->fetchAll(),
    ];
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

// ── EXPORT CSV (ZIP multi-fichiers) ───────────────────────────────────────────
if ($action === 'csv' && $method === 'GET') {
    $tables = [
        'personnes'           => ['id','prenom','nom','nom_naiss','genre','naissance','lieu_naiss','deces','lieu_deces','vivant','generation','profession','biographie'],
        'liens'               => ['id','personne_a','personne_b','type','date_debut','date_fin','notes'],
        'evenements'          => ['id','titre','type','date_debut','date_fin','lieu','description'],
        'evenement_personnes' => ['evenement_id','personne_id','role'],
        'evenement_photos'    => ['id','evenement_id','chemin','chemin_thumb','legende','ordre'],
        'anecdotes'           => ['id','titre','contenu','date_anec','auteur'],
        'anecdote_personnes'  => ['anecdote_id','personne_id'],
        'anecdote_photos'     => ['id','anecdote_id','chemin','chemin_thumb','legende','ordre'],
        'tresors'             => ['id','titre','contenu','date_tresor','auteur'],
        'tresor_personnes'    => ['tresor_id','personne_id'],
        'tresor_photos'       => ['id','tresor_id','chemin','chemin_thumb','legende','ordre'],
        'recettes'            => ['id','titre','description','ingredients','contenu','date_recette','auteur'],
        'recette_photos'      => ['id','recette_id','chemin','chemin_thumb','legende','ordre'],
        'autos'               => ['id','marque','modele','annee','couleur','description','personne_id'],
        'auto_photos'         => ['id','auto_id','chemin','chemin_thumb','legende','ordre'],
        'reactions'           => ['id','source','source_id','display_name','emoji','created_at'],
        'photo_tags'          => ['id','photo_source','photo_id','personne_id','x','y','w','h'],
    ];

    $zip = new ZipArchive();
    $tmp = tempnam(sys_get_temp_dir(), 'fam_csv_');
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($tables as $table => $cols) {
        $buf = fopen('php://temp', 'r+');
        fprintf($buf, "\xEF\xBB\xBF"); // BOM UTF-8
        fputcsv($buf, $cols, ';');
        foreach ($db->query("SELECT * FROM $table")->fetchAll() as $row) {
            fputcsv($buf, array_map(fn($c) => $row[$c] ?? '', $cols), ';');
        }
        rewind($buf);
        $zip->addFromString("$table.csv", stream_get_contents($buf));
        fclose($buf);
    }

    $zip->close();
    $filename = 'famille_' . date('Y-m-d') . '.zip';
    header('Content-Type: application/zip');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

// ── IMPORT GEDCOM ─────────────────────────────────────────────────────────────
if ($action === 'import-gedcom' && $method === 'POST') {
    require_role('admin');
    if (empty($_FILES['file'])) json_error('Fichier manquant');
    $content = file_get_contents($_FILES['file']['tmp_name']);
    try {
        $n = import_gedcom($content, $db);
    } catch (InvalidArgumentException $e) {
        json_error($e->getMessage());
    } catch (Throwable $e) {
        error_log('Import GEDCOM : ' . $e->getMessage());
        json_error('Import impossible, rien n\'a été enregistré : ' . $e->getMessage(), 500);
    }
    if (!$n) json_error('Aucune personne trouvée dans ce fichier GEDCOM');
    json_out(['imported' => $n, 'message' => "$n personne(s) importée(s)"], 200);
}

// ── IMPORT JSON ───────────────────────────────────────────────────────────────
if ($action === 'import-json' && $method === 'POST') {
    require_role('admin');
    if (empty($_FILES['file'])) json_error('Fichier manquant');
    $data = json_decode(file_get_contents($_FILES['file']['tmp_name']), true);
    if (!$data) json_error('JSON invalide');
    $n = import_json($data, $db);
    json_out(['imported' => $n, 'message' => "$n personne(s) importée(s)"]);
}

json_error('Action inconnue', 404);

// ── Import JSON : écriture en base ────────────────────────────────────────────
function import_json(array $data, PDO $db): int {
    $idMap=$evtMap=$anecMap=[]; $imported=0;
    $db->beginTransaction();
    try {
        $insP=$db->prepare("INSERT INTO personnes (prenom,nom,nom_naiss,genre,naissance,lieu_naiss,deces,lieu_deces,vivant,generation,profession,biographie) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($data['personnes']??[] as $p) {
            $insP->execute([$p['prenom'],$p['nom'],$p['nom_naiss']??null,$p['genre']??'male',$p['naissance']??null,$p['lieu_naiss']??null,$p['deces']??null,$p['lieu_deces']??null,$p['vivant']??1,$p['generation']??0,$p['profession']??null,$p['biographie']??null]);
            $idMap[$p['id']]=$db->lastInsertId(); $imported++;
        }
        $insL=$db->prepare('INSERT IGNORE INTO liens (personne_a,personne_b,type,date_debut,date_fin,notes) VALUES (?,?,?,?,?,?)');
        foreach ($data['liens']??[] as $l) { $a=$idMap[$l['personne_a']]??null;$b=$idMap[$l['personne_b']]??null; if($a&&$b) $insL->execute([$a,$b,$l['type'],$l['date_debut']??null,$l['date_fin']??null,$l['notes']??null]); }
        $insE=$db->prepare('INSERT INTO evenements (titre,type,date_debut,date_fin,lieu,description) VALUES (?,?,?,?,?,?)');
        foreach ($data['evenements']??[] as $e) { $insE->execute([$e['titre'],$e['type'],$e['date_debut']??null,$e['date_fin']??null,$e['lieu']??null,$e['description']??null]); $evtMap[$e['id']]=$db->lastInsertId(); }
        $insEP=$db->prepare('INSERT IGNORE INTO evenement_personnes (evenement_id,personne_id,role) VALUES (?,?,?)');
        foreach ($data['evenement_personnes']??[] as $ep) { $eid=$evtMap[$ep['evenement_id']]??null;$pid=$idMap[$ep['personne_id']]??null; if($eid&&$pid) $insEP->execute([$eid,$pid,$ep['role']??null]); }
        $insA=$db->prepare('INSERT INTO anecdotes (titre,contenu,date_anec,auteur) VALUES (?,?,?,?)');
        foreach ($data['anecdotes']??[] as $a) { $insA->execute([$a['titre'],$a['contenu'],$a['date_anec']??null,$a['auteur']??null]); $anecMap[$a['id']]=$db->lastInsertId(); }
        $insAP=$db->prepare('INSERT IGNORE INTO anecdote_personnes (anecdote_id,personne_id) VALUES (?,?)');
        foreach ($data['anecdote_personnes']??[] as $ap) { $aid=$anecMap[$ap['anecdote_id']]??null;$pid=$idMap[$ap['personne_id']]??null; if($aid&&$pid) $insAP->execute([$aid,$pid]); }
        $tresMap=[];
        $insT=$db->prepare('INSERT INTO tresors (titre,contenu,date_tresor,auteur) VALUES (?,?,?,?)');
        foreach ($data['tresors']??[] as $t) { $insT->execute([$t['titre'],$t['contenu'],$t['date_tresor']??null,$t['auteur']??null]); $tresMap[$t['id']]=$db->lastInsertId(); }
        $insTP=$db->prepare('INSERT IGNORE INTO tresor_personnes (tresor_id,personne_id) VALUES (?,?)');
        foreach ($data['tresor_personnes']??[] as $tp) { $tid=$tresMap[$tp['tresor_id']]??null;$pid=$idMap[$tp['personne_id']]??null; if($tid&&$pid) $insTP->execute([$tid,$pid]); }
        $insRec=$db->prepare('INSERT INTO recettes (titre,description,ingredients,contenu,date_recette,auteur) VALUES (?,?,?,?,?,?)');
        foreach ($data['recettes']??[] as $r) { $insRec->execute([$r['titre'],$r['description']??null,$r['ingredients']??null,$r['contenu'],$r['date_recette']??null,$r['auteur']??null]); }
        $insAu=$db->prepare('INSERT INTO autos (marque,modele,annee,couleur,description,personne_id) VALUES (?,?,?,?,?,?)');
        foreach ($data['autos']??[] as $a) { $pid=$idMap[$a['personne_id']??0]??null; $insAu->execute([$a['marque'],$a['modele']??null,$a['annee']??null,$a['couleur']??null,$a['description']??null,$pid]); }
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    return $imported;
}
