<?php
// ─────────────────────────────────────────────────────────────
//  ARBRES — calcul partagé par le site, les notifications et le livre de famille
// ─────────────────────────────────────────────────────────────

/**
 * Un arbre par couple-racine (ni l'un ni l'autre n'a de parents) et par personne seule sans
 * parents ni conjoint descendant d'un autre arbre. $membresIds : personnes qui ne sont pas « hors arbre ».
 *
 * Chaque arbre : id (« c_<lien> » ou « p_<personne> »), racine, membres (racine et descendance),
 * conjoints (époux et fiancés des membres).
 */
function arbres_calculer(array $liens, array $membresIds): array {
    $estMembre = array_fill_keys(array_map('intval', $membresIds), true);
    $aParent = []; $enfants = []; $unions = [];
    foreach ($liens as $l) {
        $a = (int)$l['personne_a']; $b = (int)$l['personne_b'];
        if ($l['type'] === 'parent_enfant') { $aParent[$b] = true; $enfants[$a][] = $b; }
        elseif (isset($estMembre[$a], $estMembre[$b])) {
            // Deux liens pour le même couple (fiancés puis mariés) : un seul arbre, celui du mariage
            $couple = min($a, $b) . '-' . max($a, $b);
            if (!isset($unions[$couple]) || $l['type'] === 'conjoint') $unions[$couple] = [(int)$l['id'], $a, $b];
        }
    }
    usort($unions, fn($x, $y) => $x[0] <=> $y[0]);

    $racines = []; $dansCouple = []; $conjointDEnfant = []; $conjoints = [];
    foreach ($unions as [$lienId, $a, $b]) {
        $conjoints[$a][] = $b; $conjoints[$b][] = $a;
        if (isset($aParent[$a])) $conjointDEnfant[$b] = true;
        if (isset($aParent[$b])) $conjointDEnfant[$a] = true;
        if (!isset($aParent[$a]) && !isset($aParent[$b])) {
            $racines['c_' . $lienId] = [$a, $b];
            $dansCouple[$a] = $dansCouple[$b] = true;
        }
    }
    $ids = array_keys($estMembre); sort($ids);
    foreach ($ids as $id) {
        if (!isset($aParent[$id]) && !isset($dansCouple[$id]) && !isset($conjointDEnfant[$id])) $racines['p_' . $id] = [$id];
    }

    $arbres = [];
    foreach ($racines as $arbreId => $racine) {
        $vus = array_fill_keys($racine, true);
        for ($file = $racine; $file;) {
            foreach ($enfants[array_shift($file)] ?? [] as $e) {
                if (!isset($vus[$e])) { $vus[$e] = true; $file[] = $e; }
            }
        }
        $membres = array_values(array_filter(array_keys($vus), fn($id) => isset($estMembre[$id])));
        $cs = [];
        foreach ($membres as $id) foreach ($conjoints[$id] ?? [] as $c) if (!isset($vus[$c])) $cs[$c] = true;
        $arbres[] = ['id' => $arbreId, 'racine' => $racine, 'membres' => $membres, 'conjoints' => array_keys($cs)];
    }
    return $arbres;
}

/** Arbres calculés sur la base entière. */
function arbres_du_site(PDO $db): array {
    return arbres_calculer(
        $db->query('SELECT id, personne_a, personne_b, type FROM liens')->fetchAll(),
        $db->query('SELECT id FROM personnes WHERE hors_arbre=0')->fetchAll(PDO::FETCH_COLUMN)
    );
}

/**
 * L'identifiant d'un arbre change quand sa racine change (parent ajouté, mariage) : les réglages
 * et le journal qui citent l'ancien suivent le nouvel arbre où se trouve l'ancienne racine.
 * Renvoie [ancien id => nouvel id].
 */
function arbres_migrer(PDO $db, array $arbres): array {
    $cites = [];
    foreach (['arbre_utilisateurs', 'notification_email_arbres', 'modification_log'] as $table) { // pas d'UNION : refusé si les classements de texte diffèrent
        array_push($cites, ...$db->query("SELECT DISTINCT arbre_id FROM $table WHERE arbre_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    }
    $cites = array_unique($cites);
    $migrations = [];
    foreach (array_diff($cites, array_column($arbres, 'id')) as $ancien) {
        $personnes = [];
        if (preg_match('/^p_(\d+)$/', (string)$ancien, $m)) $personnes = [(int)$m[1]];
        elseif (preg_match('/^c_(\d+)$/', (string)$ancien, $m)) {
            $st = $db->prepare('SELECT personne_a, personne_b FROM liens WHERE id=?');
            $st->execute([(int)$m[1]]);
            $personnes = array_map('intval', array_values($st->fetch() ?: []));
        }
        // D'abord un arbre dont l'ancienne racine descend, sinon celui où elle est entrée par mariage
        foreach (['membres', 'conjoints'] as $place) foreach ($personnes as $p) {
            foreach ($arbres as $a) if (in_array($p, $a[$place], true)) { $migrations[$ancien] = $a['id']; break 3; }
        }
    }
    if ($migrations) en_transaction($db, function () use ($db, $migrations) {
        foreach ($migrations as $ancien => $nouveau) {
            foreach (['arbre_utilisateurs' => 'utilisateur_id', 'notification_email_arbres' => 'email_id'] as $table => $col) {
                $st = $db->prepare("SELECT $col FROM $table WHERE arbre_id=?");
                $st->execute([$ancien]);
                $ins = $db->prepare("INSERT IGNORE INTO $table (arbre_id, $col) VALUES (?,?)");
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) $ins->execute([$nouveau, $v]);
                $db->prepare("DELETE FROM $table WHERE arbre_id=?")->execute([$ancien]);
            }
            $db->prepare('UPDATE modification_log SET arbre_id=? WHERE arbre_id=?')->execute([$nouveau, $ancien]);
        }
    });
    return $migrations;
}
