<?php
// ─────────────────────────────────────────────────────────────
//  GEDCOM 5.5.1 — export et import (utilisé par api/export.php)
// ─────────────────────────────────────────────────────────────

const GED_MOIS = ['JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'];

// ── Dates ─────────────────────────────────────────────────────

/** 1950-03-12 → 12 MAR 1950 ; 1950-03 → MAR 1950 ; 1950 → 1950 */
function iso_to_ged(?string $iso): string {
    if (!preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', (string)$iso, $m) || $m[1] === '0000') return '';
    $mois = GED_MOIS[(int)($m[2] ?? 0) - 1] ?? null;
    $jour = (int)($m[3] ?? 0);
    if (!$mois) return $m[1];
    return ($jour ? "$jour " : '') . "$mois {$m[1]}";
}

/**
 * Date GEDCOM → AAAA-MM-JJ (colonnes DATE), ou null si elle n'est pas lisible.
 * Jour ou mois absent : 1er du mois, 1er janvier (MySQL refuse « 1950 » et « 1950-03 »).
 */
function ged_to_iso(?string $str): ?string {
    $str = preg_replace('/^(ABT|CAL|EST|BEF|AFT|INT)\.?\s+/i', '', trim((string)$str));
    if (!preg_match('/^(?:(?:(\d{1,2})\s+)?([A-Z]{3})\s+)?(\d{4})$/i', $str, $m)) return null;
    $mois = 1;
    if ($m[2] !== '') {
        $mi = array_search(strtoupper($m[2]), GED_MOIS, true);
        if ($mi === false) return null;
        $mois = $mi + 1;
    }
    $jour = $m[1] !== '' ? (int)$m[1] : 1;
    return checkdate($mois, $jour, (int)$m[3]) ? sprintf('%s-%02d-%02d', $m[3], $mois, $jour) : null;
}

/** Vrai si la date a un jour, un mois et une année, sans « vers », « avant »… */
function ged_date_exacte(string $str): bool {
    return (bool)preg_match('/^\d{1,2}\s+[A-Z]{3}\s+\d{4}$/i', trim($str)) && ged_to_iso($str) !== null;
}

// ── Export ────────────────────────────────────────────────────

/** Valeur sur une seule ligne ; « @ » est doublé, comme le demande la norme. */
function ged_val(?string $s): string {
    return str_replace('@', '@@', trim(preg_replace('/\s+/u', ' ', (string)$s)));
}

/** Nom de famille ou prénom : la barre oblique délimite le nom de famille. */
function ged_nom(?string $s): string {
    return ged_val(str_replace('/', ' ', (string)$s));
}

/**
 * Texte long : CONT pour un vrai retour à la ligne, CONC pour la suite d'une ligne trop longue
 * (255 octets au plus). La coupe tombe entre deux caractères, jamais contre une espace.
 */
function ged_texte(int $niveau, string $tag, string $texte): array {
    $sortie = [];
    foreach (preg_split('/\r\n|\r|\n/', str_replace('@', '@@', $texte)) as $i => $ligne) {
        $prefixe = $i === 0 ? "$niveau $tag" : ($niveau + 1) . ' CONT';
        while (strlen($ligne) > 240) {
            $bout = mb_strcut($ligne, 0, 240, 'UTF-8');
            $suivant = mb_substr(substr($ligne, strlen($bout)), 0, 1, 'UTF-8');
            if (preg_match('/^.*\S(?=\S)/su', $bout . $suivant, $m)) $bout = $m[0];
            $sortie[] = "$prefixe $bout";
            $ligne    = substr($ligne, strlen($bout));
            $prefixe  = ($niveau + 1) . ' CONC';
        }
        $sortie[] = rtrim("$prefixe $ligne");
    }
    return $sortie;
}

/**
 * Familles à exporter : une par couple, avec les enfants de CE couple.
 * Enfant d'un seul parent connu : rattaché au couple de ce parent s'il n'en a qu'un
 * (même déduction que sur le site), sinon à une famille monoparentale.
 */
function ged_familles(array $byId, array $liens): array {
    $familles = []; $parPaire = []; $couplesDe = []; $parents = [];
    $ajouter = function (array $ids, ?array $lien) use (&$familles, $byId): int {
        [$a, $b] = [$ids[0], $ids[1] ?? null];
        $echange = $byId[$a]['genre'] === 'female' || ($b !== null && $byId[$b]['genre'] === 'male' && $byId[$a]['genre'] !== 'male');
        if ($echange) [$a, $b] = [$b, $a];
        $familles[count($familles) + 1] = ['husb' => $a, 'wife' => $b, 'lien' => $lien, 'children' => []];
        return count($familles);
    };
    $cle = fn(int $a, int $b) => min($a, $b) . '-' . max($a, $b);

    // Mariages avant fiançailles : les enfants vont dans la famille du mariage
    usort($liens, fn($x, $y) => [$x['type'] !== 'conjoint', (int)$x['id']] <=> [$y['type'] !== 'conjoint', (int)$y['id']]);
    foreach ($liens as $l) {
        $a = (int)$l['personne_a']; $b = (int)$l['personne_b'];
        if (!isset($byId[$a], $byId[$b]) || $a === $b) continue;
        if ($l['type'] === 'parent_enfant') { $parents[$b][$a] = $a; continue; }
        $fid = $ajouter([$a, $b], $l);
        if (isset($parPaire[$cle($a, $b)])) continue;
        $parPaire[$cle($a, $b)] = $couplesDe[$a][] = $couplesDe[$b][] = $fid;
    }

    $monoparentale = [];
    foreach ($parents as $enfant => $ps) {
        $ps = array_values($ps);
        // Deux parents : de préférence une paire qui forme déjà un couple
        if (count($ps) >= 2) {
            $paire = null;
            foreach ($ps as $i => $a) foreach (array_slice($ps, $i + 1) as $b) {
                if (!$paire && isset($parPaire[$cle($a, $b)])) $paire = [$a, $b];
            }
            $paire ??= [$ps[0], $ps[1]];
            $k = $cle(...$paire);
            $parPaire[$k] ??= $ajouter($paire, null);
            $familles[$parPaire[$k]]['children'][] = $enfant;
            $ps = array_diff($ps, $paire);
        } elseif (count($couplesDe[$ps[0]] ?? []) === 1) {
            $familles[$couplesDe[$ps[0]][0]]['children'][] = $enfant;
            continue;
        }
        foreach ($ps as $p) {
            $monoparentale[$p] ??= $ajouter([$p], null);
            $familles[$monoparentale[$p]]['children'][] = $enfant;
        }
    }
    return $familles;
}

function build_gedcom(PDO $db): string {
    $byId = [];
    foreach ($db->query('SELECT * FROM personnes ORDER BY id')->fetchAll() as $p) $byId[(int)$p['id']] = $p;
    $familles = ged_familles($byId, $db->query('SELECT * FROM liens ORDER BY id')->fetchAll());

    $fams = $famc = [];
    foreach ($familles as $fid => $f) {
        foreach (['husb', 'wife'] as $r) if ($f[$r]) $fams[$f[$r]][] = $fid;
        foreach ($f['children'] as $cid) $famc[$cid][] = $fid;
    }

    $L = ['0 HEAD', '1 SOUR GENEALOGIE-FAMILIALE', '2 VERS 1.0', '1 DATE ' . iso_to_ged(date('Y-m-d')), '1 SUBM @S1@',
          '1 GEDC', '2 VERS 5.5.1', '2 FORM LINEAGE-LINKED', '1 CHAR UTF-8', '1 LANG French',
          '0 @S1@ SUBM', '1 NAME Genealogie-Familiale'];

    $evenement = function (string $ligne, ?string $date, ?string $lieu) use (&$L) {
        $L[] = $ligne;
        if (($d = iso_to_ged($date)) !== '') $L[] = "2 DATE $d";
        if (($l = ged_val($lieu)) !== '')    $L[] = "2 PLAC $l";
    };

    foreach ($byId as $id => $p) {
        $prenom = ged_nom($p['prenom']); $nom = ged_nom($p['nom']); $naiss = ged_nom($p['nom_naiss']);
        $L[] = "0 @I{$id}@ INDI";
        array_push($L, "1 NAME $prenom /$nom/", "2 GIVN $prenom", "2 SURN $nom");
        if ($naiss !== '') array_push($L, "1 NAME $prenom /$naiss/", '2 TYPE birth', "2 GIVN $prenom", "2 SURN $naiss");
        $L[] = '1 SEX ' . (['female' => 'F', 'male' => 'M'][$p['genre']] ?? 'U');
        if ($p['naissance'] || $p['lieu_naiss']) $evenement('1 BIRT', $p['naissance'], $p['lieu_naiss']);
        if (!$p['vivant'] || $p['deces'])        $evenement('1 DEAT Y', $p['deces'], $p['lieu_deces']);
        if (($o = ged_val($p['profession'])) !== '') $L[] = "1 OCCU $o";
        if (trim((string)$p['biographie']) !== '') array_push($L, ...ged_texte(1, 'NOTE', $p['biographie']));
        foreach ($fams[$id] ?? [] as $fid) $L[] = "1 FAMS @F{$fid}@";
        foreach ($famc[$id] ?? [] as $fid) $L[] = "1 FAMC @F{$fid}@";
    }

    foreach ($familles as $fid => $f) {
        $L[] = "0 @F{$fid}@ FAM";
        if ($f['husb']) $L[] = "1 HUSB @I{$f['husb']}@";
        if ($f['wife']) $L[] = "1 WIFE @I{$f['wife']}@";
        if ($l = $f['lien']) {
            $evenement('1 ' . ($l['type'] === 'fiancailles' ? 'ENGA' : 'MARR') . ' Y', $l['date_debut'], null);
            if (trim((string)$l['notes']) !== '') array_push($L, ...ged_texte(2, 'NOTE', $l['notes']));
            if ($l['date_fin']) $evenement('1 DIV Y', $l['date_fin'], null);
        }
        foreach ($f['children'] as $cid) $L[] = "1 CHIL @I{$cid}@";
    }

    $L[] = '0 TRLR';
    return implode("\r\n", $L) . "\r\n";
}

// ── Import ────────────────────────────────────────────────────

/** Contenu en UTF-8, quel que soit l'encodage du fichier. */
function ged_utf8(string $c): string {
    if (str_starts_with($c, "\xFF\xFE")) return mb_convert_encoding(substr($c, 2), 'UTF-8', 'UTF-16LE');
    if (str_starts_with($c, "\xFE\xFF")) return mb_convert_encoding(substr($c, 2), 'UTF-8', 'UTF-16BE');
    if (str_starts_with($c, "\xEF\xBB\xBF")) $c = substr($c, 3);
    if (mb_check_encoding($c, 'UTF-8')) return $c;
    if (preg_match('/^\s*1\s+CHAR\s+ANSEL/mi', $c)) {
        throw new InvalidArgumentException('Encodage ANSEL non pris en charge : réexportez le fichier en UTF-8');
    }
    return mb_convert_encoding($c, 'UTF-8', 'Windows-1252');
}

/** Fichier → arbre de lignes : ['tag','val','xref','sub'=>[…]], selon les niveaux. */
function ged_lire(string $contenu): array {
    $racine = ['sub' => []];
    $pile   = [&$racine];
    foreach (preg_split('/\r\n|\r|\n/', ged_utf8($contenu)) as $brut) {
        if (!preg_match('/^\s*(\d+)\s+(?:(@[^@]+@)\s+)?(\w+)(?: (.*))?$/', $brut, $m)) continue;
        $niveau = (int)$m[1];
        if ($niveau >= count($pile)) continue; // niveau sauté : ligne sans parent
        array_splice($pile, $niveau + 1);
        $pile[$niveau]['sub'][] = ['tag' => strtoupper($m[3]), 'val' => $m[4] ?? '', 'xref' => $m[2], 'sub' => []];
        $pile[] = &$pile[$niveau]['sub'][array_key_last($pile[$niveau]['sub'])];
    }
    return $racine['sub'];
}

function ged_tous(array $n, string $tag): array {
    return array_values(array_filter($n['sub'], fn($s) => $s['tag'] === $tag));
}

/** Texte complet d'une ligne avec ses CONT / CONC. */
function ged_texte_lu(array $n): string {
    $t = $n['val'];
    foreach ($n['sub'] as $s) {
        if ($s['tag'] === 'CONT') $t .= "\n" . $s['val'];
        if ($s['tag'] === 'CONC') $t .= $s['val'];
    }
    return trim(str_replace('@@', '@', $t));
}

/** Valeur de la première sous-ligne $tag, limitée à la taille de la colonne. */
function ged_champ(?array $n, string $tag, int $max): ?string {
    $s = $n ? (ged_tous($n, $tag)[0] ?? null) : null;
    $v = $s ? mb_substr(ged_texte_lu($s), 0, $max) : '';
    return $v !== '' ? $v : null;
}

/**
 * Génération de chaque personne, absente du format GEDCOM : 0 pour les plus anciens de chaque famille,
 * +1 par enfant, la même dans un couple. $liens : [a, b, type]. Renvoie [id => génération].
 */
function ged_generations(array $ids, array $liens): array {
    $voisins = [];
    foreach ($liens as [$a, $b, $type]) {
        $ecart = $type === 'parent_enfant' ? 1 : 0;
        $voisins[$a][] = [$b, $ecart];
        $voisins[$b][] = [$a, -$ecart];
    }
    $gen = [];
    foreach ($ids as $depart) {
        if (isset($gen[$depart])) continue;
        $famille = [$depart => 0];
        for ($file = [$depart]; $file;) {
            $p = array_shift($file);
            foreach ($voisins[$p] ?? [] as [$v, $ecart]) {
                if (isset($famille[$v])) continue;
                $famille[$v] = $famille[$p] + $ecart;
                $file[] = $v;
            }
        }
        $min = min($famille);
        foreach ($famille as $id => $g) $gen[$id] = $g - $min;
    }
    return $gen;
}

function import_gedcom(string $contenu, PDO $db): int {
    $records = ged_lire($contenu);
    $notes   = [];
    foreach ($records as $r) if ($r['tag'] === 'NOTE') $notes[$r['xref']] = ged_texte_lu($r);

    // Notes d'une ligne : texte direct ou renvoi « @N1@ » vers une note partagée
    $lireNotes = fn(?array $n) => $n ? array_filter(array_map(
        fn($s) => $notes[trim($s['val'])] ?? (preg_match('/^@[^@]+@$/', trim($s['val'])) ? '' : ged_texte_lu($s)),
        ged_tous($n, 'NOTE')), 'strlen') : [];
    // Date d'un événement ; incomplète ou approximative, sa forme d'origine est gardée dans $restes
    $lireDate = function (?array $n, string $libelle, array &$restes): ?string {
        $brut = (string)ged_champ($n, 'DATE', 200);
        if ($brut !== '' && !ged_date_exacte($brut)) $restes[] = "$libelle (GEDCOM) : $brut";
        return ged_to_iso($brut);
    };

    $db->beginTransaction();
    try {
        $insP = $db->prepare("INSERT INTO personnes (prenom,nom,nom_naiss,genre,naissance,lieu_naiss,deces,lieu_deces,vivant,generation,profession,biographie) VALUES (?,?,?,?,?,?,?,?,?,0,?,?)");
        $insL = $db->prepare("INSERT INTO liens (personne_a,personne_b,type,date_debut,date_fin,notes) VALUES (?,?,?,?,?,?)");

        $ids = [];
        foreach ($records as $r) {
            if ($r['tag'] !== 'INDI') continue;
            $noms = [];
            foreach (ged_tous($r, 'NAME') as $n) {
                $v = ged_texte_lu($n);
                $m = preg_match('#^([^/]*)/([^/]*)/?(.*)$#s', $v, $mm) ? [trim($mm[1] . ' ' . trim($mm[3])), trim($mm[2])] : [$v, ''];
                $noms[] = ['prenom' => $m[0], 'nom' => $m[1], 'type' => strtolower((string)ged_champ($n, 'TYPE', 30))];
            }
            $nom = $noms[0] ?? ['prenom' => '', 'nom' => ''];
            $nomNaiss = null;
            foreach (array_slice($noms, 1) as $n) {
                if (in_array($n['type'], ['birth', 'maiden'], true) && $n['nom'] !== '') $nomNaiss ??= mb_substr($n['nom'], 0, 100);
            }
            $birt = ged_tous($r, 'BIRT')[0] ?? null;
            $deat = ged_tous($r, 'DEAT')[0] ?? null;
            $bio  = array_values($lireNotes($r));
            $naissance = $lireDate($birt, 'Naissance', $bio);
            $deces     = $lireDate($deat, 'Décès', $bio);
            $genre     = ['F' => 'female', 'M' => 'male'][strtoupper((string)ged_champ($r, 'SEX', 1))] ?? 'autre';

            $insP->execute([
                mb_substr($nom['prenom'], 0, 100) ?: '?', mb_substr($nom['nom'], 0, 100) ?: '?', $nomNaiss, $genre,
                $naissance, ged_champ($birt, 'PLAC', 200), $deces, ged_champ($deat, 'PLAC', 200), $deat ? 0 : 1,
                ged_champ($r, 'OCCU', 200), implode("\n", $bio) ?: null,
            ]);
            $ids[$r['xref']] = (int)$db->lastInsertId();
        }

        $liens  = [];
        $faits  = []; // un même lien peut figurer dans deux familles
        $relier = function (int $a, int $b, string $type, ?string $debut = null, ?string $fin = null, ?string $note = null) use ($insL, &$faits, &$liens) {
            $cle = $type === 'parent_enfant' ? "$a-$b" : min($a, $b) . '-' . max($a, $b) . "-$type";
            if ($a === $b || isset($faits[$cle])) return;
            $faits[$cle] = true;
            $insL->execute([$a, $b, $type, $debut, $fin, $note]);
            $liens[] = [$a, $b, $type];
        };
        foreach ($records as $r) {
            if ($r['tag'] !== 'FAM') continue;
            $membres = fn(string $tag) => array_values(array_filter(array_map(fn($s) => $ids[trim($s['val'])] ?? null, ged_tous($r, $tag))));
            $parents = array_merge($membres('HUSB'), $membres('WIFE'));
            if (count($parents) >= 2) {
                $marr  = ged_tous($r, 'MARR')[0] ?? null;
                $enga  = ged_tous($r, 'ENGA')[0] ?? null;
                $union = $marr ?? $enga;
                $notesUnion = array_filter([ged_champ($union, 'PLAC', 200)]);
                array_push($notesUnion, ...array_values($lireNotes($union)));
                $debut = $lireDate($union, $marr ? 'Mariage' : 'Fiançailles', $notesUnion);
                $fin   = $lireDate(ged_tous($r, 'DIV')[0] ?? null, 'Séparation', $notesUnion);
                $relier($parents[0], $parents[1], !$marr && $enga ? 'fiancailles' : 'conjoint', $debut, $fin, implode("\n", $notesUnion) ?: null);
            }
            foreach ($membres('CHIL') as $enfant) foreach ($parents as $p) $relier($p, $enfant, 'parent_enfant');
        }
        $maj = $db->prepare('UPDATE personnes SET generation=? WHERE id=?');
        foreach (ged_generations(array_values($ids), $liens) as $id => $g) if ($g) $maj->execute([$g, $id]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }

    return count($ids);
}
