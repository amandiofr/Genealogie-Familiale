<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/arbres.php';
header('Content-Type: application/json; charset=utf-8');

$user = require_auth();
$db   = pdo();

$arbres     = arbres_du_site($db);
$migrations = arbres_migrer($db, $arbres);

// Arbres affichés pour ce compte (simple confort : un admin les voit tous)
if ($user['role'] !== 'admin') {
    $st = $db->prepare('SELECT arbre_id FROM arbre_utilisateurs WHERE utilisateur_id=?');
    $st->execute([$user['id']]);
    $choisis = $st->fetchAll(PDO::FETCH_COLUMN);
    $arbres  = array_values(array_filter($arbres, fn($a) => in_array($a['id'], $choisis, true)));
}

$personnes = $db->query('SELECT id, prenom, genre FROM personnes')->fetchAll(PDO::FETCH_UNIQUE);
$arbres = array_map(function ($a) use ($personnes) {
    // Un couple est nommé père puis mère
    $noms = $a['racine'];
    if (count($noms) === 2 && $personnes[$noms[0]]['genre'] !== 'male') $noms = array_reverse($noms);
    return [
        'id'       => $a['id'],
        'prenom_a' => $personnes[$noms[0]]['prenom'],
        'prenom_b' => isset($noms[1]) ? $personnes[$noms[1]]['prenom'] : null,
        'racine'   => $a['racine'],
        'membres'  => $a['membres'],
    ];
}, $arbres);

json_out(['arbres' => $arbres, 'migrations' => (object)$migrations]);
