<?php
// ─────────────────────────────────────────────────────────────
//  SAUVEGARDE — tables exportées (JSON, CSV) et relues par l'import JSON
//  Les photos sont décrites ici mais leurs fichiers sont dans uploads/, à copier à part.
// ─────────────────────────────────────────────────────────────

// table → colonnes, dans l'ordre où l'import les écrit (une table après celles qu'elle cite)
const SAUVEGARDE_TABLES = [
    'personnes'           => ['id','prenom','nom','nom_naiss','genre','naissance','lieu_naiss','deces','lieu_deces','vivant','generation','arbre_ordre','profession','biographie','photo_id','hors_arbre'],
    'liens'               => ['id','personne_a','personne_b','type','date_debut','date_fin','notes'],
    'photos'              => ['id','personne_id','chemin','chemin_thumb','legende','date_photo','ordre'],
    'evenements'          => ['id','titre','type','date_debut','date_fin','lieu','description','photo_id'],
    'evenement_personnes' => ['evenement_id','personne_id','role'],
    'evenement_photos'    => ['id','evenement_id','chemin','chemin_thumb','legende','ordre'],
    'anecdotes'           => ['id','titre','contenu','date_anec','auteur','photo_id'],
    'anecdote_personnes'  => ['anecdote_id','personne_id'],
    'anecdote_photos'     => ['id','anecdote_id','chemin','chemin_thumb','legende','ordre'],
    'tresors'             => ['id','titre','contenu','date_tresor','auteur','photo_id'],
    'tresor_personnes'    => ['tresor_id','personne_id'],
    'tresor_photos'       => ['id','tresor_id','chemin','chemin_thumb','legende','ordre'],
    'recettes'            => ['id','titre','description','ingredients','contenu','date_recette','auteur','photo_id'],
    'recette_photos'      => ['id','recette_id','chemin','chemin_thumb','legende','ordre'],
    'autos'               => ['id','marque','modele','annee','couleur','description','personne_id','photo_id'],
    'auto_photos'         => ['id','auto_id','chemin','chemin_thumb','legende','ordre'],
    'reactions'           => ['id','source','source_id','display_name','emoji','created_at'],
    'photo_tags'          => ['id','photo_source','photo_id','personne_id','x','y','w','h'],
];
// colonne citant une autre table ; photo_id, source_id et photo_tags sont traités à part
const SAUVEGARDE_REFS = [
    'personne_id' => 'personnes', 'personne_a' => 'personnes', 'personne_b' => 'personnes',
    'evenement_id' => 'evenements', 'anecdote_id' => 'anecdotes', 'tresor_id' => 'tresors',
    'recette_id' => 'recettes', 'auto_id' => 'autos',
];

function sauvegarde_json(PDO $db): string {
    $data = ['exported_at' => date('c'), 'version' => '2.1'];
    foreach (array_keys(SAUVEGARDE_TABLES) as $table) $data[$table] = $db->query("SELECT * FROM $table")->fetchAll();
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
}

/** Contenu CSV d'une table, lisible dans Excel (UTF-8 avec BOM, point-virgule). */
function sauvegarde_csv(PDO $db, string $table): string {
    $cols = SAUVEGARDE_TABLES[$table];
    $f = fopen('php://temp', 'r+');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, $cols, ';', '"', '');
    foreach ($db->query("SELECT * FROM $table")->fetchAll() as $ligne) {
        fputcsv($f, array_map(fn($c) => $ligne[$c] ?? '', $cols), ';', '"', '');
    }
    rewind($f);
    return stream_get_contents($f);
}

/**
 * Ajoute le contenu d'un export JSON à la base, avec de nouveaux numéros. Renvoie le nombre de personnes.
 * Une colonne absente (export plus ancien) prend sa valeur par défaut.
 */
function import_json(array $data, PDO $db): int {
    return en_transaction($db, function () use ($data, $db) {
        $ids = []; // table → [ancien id => nouvel id]
        foreach (SAUVEGARDE_TABLES as $table => $cols) {
            $ids[$table] = [];
            $aPhotos = in_array($table, array_column(PHOTO_SOURCES, 2), true);
            foreach ($data[$table] ?? [] as $ligne) {
                $valeurs = array_intersect_key($ligne, array_flip($cols));
                unset($valeurs['id']);
                if ($aPhotos) unset($valeurs['photo_id']); // photo principale : une fois les photos écrites
                foreach (SAUVEGARDE_REFS as $col => $citee) {
                    if (!isset($valeurs[$col])) continue;
                    $valeurs[$col] = $ids[$citee][$valeurs[$col]] ?? null;
                    if ($valeurs[$col] === null && $table !== 'autos') continue 2; // fiche citée absente du fichier
                }
                $source = PHOTO_SOURCES[$ligne['source'] ?? $ligne['photo_source'] ?? ''] ?? null;
                if ($table === 'reactions')  $valeurs['source_id'] = $ids[$source[2] ?? ''][$ligne['source_id']] ?? null;
                if ($table === 'photo_tags') $valeurs['photo_id']  = $ids[$source[0] ?? ''][$ligne['photo_id']] ?? null;
                if ($table === 'reactions' && !$valeurs['source_id'] || $table === 'photo_tags' && !$valeurs['photo_id']) continue;
                if (array_key_exists('chemin', $valeurs) && !photo_chemin_valide($valeurs['chemin'])) continue;

                $db->prepare("INSERT INTO $table (" . implode(',', array_keys($valeurs)) . ') VALUES (' . implode(',', array_fill(0, count($valeurs), '?')) . ')')
                   ->execute(array_values($valeurs));
                if (isset($ligne['id'])) $ids[$table][$ligne['id']] = (int)$db->lastInsertId();
            }
        }
        foreach (PHOTO_SOURCES as [$tablePhotos, , $table]) {
            $maj = $db->prepare("UPDATE $table SET photo_id=? WHERE id=?");
            foreach ($data[$table] ?? [] as $ligne) {
                $photo = $ids[$tablePhotos][$ligne['photo_id'] ?? 0] ?? null;
                if ($photo) $maj->execute([$photo, $ids[$table][$ligne['id']]]);
            }
        }
        return count($ids['personnes']);
    });
}
