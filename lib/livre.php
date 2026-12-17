<?php
// ─────────────────────────────────────────────────────────────
//  LIVRE DE FAMILLE — page imprimable (Enregistrer en PDF)
//  Contenu : membres des arbres et liens familiaux.
//  Exclus : événements, anecdotes, trésors, recettes, voitures, albums.
// ─────────────────────────────────────────────────────────────

const LIVRE_MOIS = ['janvier','février','mars','avril','mai','juin','juillet',
                    'août','septembre','octobre','novembre','décembre'];

function livre_e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** 1950-03-12 → 12 mars 1950 ; 1950-03 → mars 1950 ; 1950 → 1950 */
function livre_date(?string $d): string {
    $d = trim((string)$d);
    if ($d === '') return '';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) {
        $j = (int)$m[3];
        return ($j === 1 ? '1er' : $j) . ' ' . LIVRE_MOIS[(int)$m[2] - 1] . ' ' . $m[1];
    }
    if (preg_match('/^(\d{4})-(\d{2})$/', $d, $m)) return LIVRE_MOIS[(int)$m[2] - 1] . ' ' . $m[1];
    return $d;
}

function livre_texte(?string $s): string {
    return nl2br(livre_e(trim((string)$s)));
}

/**
 * Arbres comme sur le site (api/arbres.php) : un arbre par couple-racine
 * (ni l'un ni l'autre n'a de parents) et par personne seule sans parents,
 * avec toute sa descendance, puis les conjoints de ces descendants.
 */
function livre_arbres(array $membresIds, array $estMembre, array $byId, array $parents,
                      array $enfants, array $conjoints, array $liens): array {
    $aParent = fn(int $id) => !empty($parents[$id]);

    $couples = []; $dansCouple = [];
    usort($liens, fn($x, $y) => (int)$x['id'] <=> (int)$y['id']);
    foreach ($liens as $l) {
        if (!in_array($l['type'], ['conjoint', 'fiancailles'], true)) continue;
        $a = (int)$l['personne_a']; $b = (int)$l['personne_b'];
        if (!isset($estMembre[$a], $estMembre[$b])) continue;
        if (!$aParent($a) && !$aParent($b)) {
            $couples[] = [$a, $b];
            $dansCouple[$a] = $dansCouple[$b] = true;
        }
    }
    $conjointDEnfant = [];
    foreach ($conjoints as $id => $cs) {
        foreach ($cs as $c) if ($aParent($c['id'])) $conjointDEnfant[$id] = true;
    }
    $seuls = [];
    $ids = $membresIds; sort($ids);
    foreach ($ids as $id) {
        if (!$aParent($id) && !isset($dansCouple[$id]) && !isset($conjointDEnfant[$id])) $seuls[] = [$id];
    }

    $arbres = [];
    foreach (array_merge($couples, $seuls) as $racine) {
        $vus = array_fill_keys($racine, true);
        $file = $racine;
        while ($file) {
            $pid = array_shift($file);
            foreach ($enfants[$pid] ?? [] as $cid) {
                if (!isset($vus[$cid])) { $vus[$cid] = true; $file[] = $cid; }
            }
        }
        $directs = array_values(array_filter(array_keys($vus), fn($id) => isset($estMembre[$id])));
        $tous = array_fill_keys($directs, true);
        foreach ($directs as $id) {
            foreach ($conjoints[$id] ?? [] as $c) if (isset($estMembre[$c['id']])) $tous[$c['id']] = true;
        }

        $r = array_map(fn($id) => $byId[$id], $racine);
        if (count($r) === 2 && $r[0]['genre'] === 'female') $r = [$r[1], $r[0]];
        $plein = function (array $p) {
            $s = trim($p['prenom'] . ' ' . $p['nom']);
            if ($p['nom_naiss'] && $p['nom_naiss'] !== $p['nom']) $s .= ', née ' . $p['nom_naiss'];
            return $s;
        };
        $arbres[] = [
            'cle'     => mb_strtolower(implode(' ', array_column($r, 'prenom'))),
            'titre'   => 'Famille de ' . implode(' et ', array_column($r, 'prenom')),
            'sous'    => implode(' & ', array_map($plein, $r)),
            'directs' => $directs,
            'membres' => array_keys($tous),
        ];
    }
    // Les plus grands arbres d'abord : la famille principale ouvre le livre
    usort($arbres, fn($x, $y) => [count($y['membres']), $x['cle']] <=> [count($x['membres']), $y['cle']]);
    return $arbres;
}

function livre_fiche(array $p, int $numero, array $parentsIds, array $conjointsL, array $enfantsIds,
                     callable $ref, callable $parNaissance, callable $nomComplet, string $imgBase, array $genreDe): string {
    $f = $p['genre'] === 'female';
    $l = [];
    if ($p['nom_naiss'] && $p['nom_naiss'] !== $p['nom']) $l[] = ['Nom de naissance', livre_e($p['nom_naiss'])];
    $nais = trim(livre_date($p['naissance']) . ($p['lieu_naiss'] ? ' à ' . $p['lieu_naiss'] : ''));
    if ($nais !== '') $l[] = [$f ? 'Née' : 'Né', livre_e($nais)];
    $dec = trim(livre_date($p['deces']) . ($p['lieu_deces'] ? ' à ' . $p['lieu_deces'] : ''));
    if ($dec !== '') $l[] = [$f ? 'Décédée' : 'Décédé', livre_e($dec)];
    elseif (empty($p['vivant'])) $l[] = [$f ? 'Décédée' : 'Décédé', 'date inconnue'];
    if ($p['profession']) $l[] = ['Profession', livre_e($p['profession'])];
    if ($parentsIds) {
        $parentsIds = $parNaissance($parentsIds);
        usort($parentsIds, fn($x, $y) => ($genreDe[$x] === 'male' ? 0 : 1) <=> ($genreDe[$y] === 'male' ? 0 : 1));
        $l[] = ['Parents', implode('<br>', array_map($ref, $parentsIds))];
    }
    if ($conjointsL) {
        $jour = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$d);
        $cs = [];
        foreach ($conjointsL as $c) {
            $s = $ref($c['id']);
            $dl = $c['lien'];
            $det = [];
            if ($dl['type'] === 'fiancailles') $det[] = 'fiançailles';
            if ($dl['date_debut']) $det[] = ($jour($dl['date_debut']) ? 'depuis le ' : 'depuis ') . livre_date($dl['date_debut']);
            if ($dl['date_fin'])   $det[] = ($jour($dl['date_fin']) ? 'jusqu’au ' : 'jusqu’en ') . livre_date($dl['date_fin']);
            if ($det) $s .= ' <span class="mut">— ' . livre_e(implode(', ', $det)) . '</span>';
            $cs[] = $s;
        }
        $l[] = [count($cs) > 1 ? 'Conjoints' : 'Conjoint', implode('<br>', $cs)];
    }
    if ($enfantsIds) $l[] = ['Enfants', implode('<br>', array_map($ref, $parNaissance($enfantsIds)))];

    $photo = $p['chemin_thumb']
        ? '<img class="portrait" src="' . livre_e($imgBase . $p['chemin_thumb']) . '" alt="">'
        : '<div class="portrait vide">' . livre_e(mb_substr($p['prenom'], 0, 1) . mb_substr($p['nom'], 0, 1)) . '</div>';
    $rows = '';
    foreach ($l as [$k, $v]) $rows .= '<tr><th>' . $k . '</th><td>' . $v . '</td></tr>';
    $bio = $p['biographie'] ? '<div class="bio">' . livre_texte($p['biographie']) . '</div>' : '';

    return '<section class="fiche" id="p' . (int)$p['id'] . '">' . $photo
        . '<div class="corps"><h4><span class="n">' . $numero . '</span>' . livre_e($nomComplet($p)) . '</h4>'
        . '<table>' . $rows . '</table></div>' . $bio . '</section>';
}

function build_livre_html(PDO $db, bool $autoPrint = true, string $imgBase = '../'): string {
    $toutes = $db->query("
        SELECT p.*, ph.chemin_thumb
        FROM personnes p
        LEFT JOIN photos ph ON ph.id = p.photo_id
    ")->fetchAll();
    $liens = $db->query('SELECT * FROM liens')->fetchAll();

    $byId = [];
    foreach ($toutes as $p) $byId[(int)$p['id']] = $p;

    $membresIds = array_map(fn($p) => (int)$p['id'], array_filter($toutes, fn($p) => empty($p['hors_arbre'])));
    $estMembre  = array_fill_keys($membresIds, true);

    // Liens indexés
    $parents = $enfants = $conjoints = [];
    foreach ($liens as $l) {
        $a = (int)$l['personne_a']; $b = (int)$l['personne_b'];
        if (!isset($byId[$a], $byId[$b])) continue;
        if ($l['type'] === 'parent_enfant') {
            $enfants[$a][] = $b;
            $parents[$b][] = $a;
        } elseif (in_array($l['type'], ['conjoint', 'fiancailles'], true)) {
            $conjoints[$a][] = ['id' => $b, 'lien' => $l];
            $conjoints[$b][] = ['id' => $a, 'lien' => $l];
        }
    }

    // Comme les fiches du site : le conjoint d'un parent est aussi affiché comme
    // parent, et les enfants d'un conjoint comme enfants (liens déduits).
    $parentsAff = $parents; $enfantsAff = $enfants;
    foreach ($parents as $enfant => $ps) {
        foreach ($ps as $pid) {
            foreach ($conjoints[$pid] ?? [] as $c) {
                if ($c['id'] !== $enfant && !in_array($c['id'], $parentsAff[$enfant], true)) $parentsAff[$enfant][] = $c['id'];
            }
        }
    }
    foreach ($conjoints as $id => $cs) {
        foreach ($cs as $c) {
            foreach ($enfants[$c['id']] ?? [] as $e) {
                if ($e !== $id && !in_array($e, $enfantsAff[$id] ?? [], true)) $enfantsAff[$id][] = $e;
            }
        }
    }

    // ── Chapitres = arbres du site (même calcul qu'api/arbres.php) ──
    $arbres = livre_arbres($membresIds, $estMembre, $byId, $parents, $enfants, $conjoints, $liens);

    // Arbre d'exemple : aucun de ses membres n'a de nom de famille (« Grand pa »,
    // « Mary »…). On l'écarte, avec ceux qui n'appartiennent à aucun autre arbre.
    $exemple = fn(array $a) => !array_filter($a['membres'], fn($id) => trim((string)$byId[$id]['nom']) !== '');
    $gardes  = array_values(array_filter($arbres, fn($a) => !$exemple($a)));
    $dansGarde = [];
    foreach ($gardes as $a) foreach ($a['membres'] as $id) $dansGarde[$id] = true;
    $exclus = [];
    foreach ($arbres as $a) {
        if ($exemple($a)) foreach ($a['membres'] as $id) if (!isset($dansGarde[$id])) $exclus[$id] = true;
    }
    $arbres = $gardes;
    $membresIds = array_values(array_filter($membresIds, fn($id) => !isset($exclus[$id])));

    // Chaque personne a sa fiche dans un seul chapitre : le plus grand arbre dont
    // elle descend, sinon le plus grand arbre où elle est conjointe.
    $chapitreDe = [];
    foreach (['directs', 'membres'] as $cle) {
        foreach ($arbres as $i => $a) {
            foreach ($a[$cle] as $id) $chapitreDe[$id] ??= $i;
        }
    }
    $autres = array_values(array_filter($membresIds, fn($id) => !isset($chapitreDe[$id])));
    if ($autres) {
        $arbres[] = ['titre' => 'Autres membres', 'sous' => '', 'directs' => $autres, 'membres' => $autres];
        foreach ($autres as $id) $chapitreDe[$id] = count($arbres) - 1;
    }

    $triGen = function (array $ids) use ($byId): array {
        usort($ids, fn($x, $y) =>
            [(int)$byId[$x]['generation'], (string)$byId[$x]['naissance'] === '', (string)$byId[$x]['naissance'], $byId[$x]['nom'], $byId[$x]['prenom']]
        <=> [(int)$byId[$y]['generation'], (string)$byId[$y]['naissance'] === '', (string)$byId[$y]['naissance'], $byId[$y]['nom'], $byId[$y]['prenom']]);
        return $ids;
    };

    // Numérotation continue, chapitre après chapitre
    $num = []; $n = 0;
    foreach ($arbres as $i => &$a) {
        $a['propres'] = $triGen(array_values(array_filter($a['membres'], fn($id) => $chapitreDe[$id] === $i)));
        $a['ailleurs'] = $triGen(array_values(array_filter($a['membres'], fn($id) => $chapitreDe[$id] !== $i)));
        foreach ($a['propres'] as $id) $num[$id] = ++$n;
    }
    unset($a);

    $nomComplet = fn(array $p) => trim($p['prenom'] . ' ' . $p['nom']);
    $genreDe = array_map(fn($p) => $p['genre'], $byId);
    $ref = function (int $id) use ($byId, $num, $nomComplet): string {
        $p = $byId[$id];
        $s = '<b>' . livre_e($nomComplet($p)) . '</b>';
        if ($p['naissance'] || $p['deces']) {
            $s .= ' <span class="mut">(' . livre_e(($p['naissance'] ? substr($p['naissance'], 0, 4) : '?')
                . ($p['deces'] ? '–' . substr($p['deces'], 0, 4) : '')) . ')</span>';
        }
        if (isset($num[$id])) $s .= ' <span class="num">→ n° ' . $num[$id] . '</span>';
        return $s;
    };
    $parNaissance = function (array $ids) use ($byId): array {
        $ids = array_values(array_unique($ids));
        usort($ids, fn($x, $y) => [(string)$byId[$x]['naissance'] === '', (string)$byId[$x]['naissance']]
                               <=> [(string)$byId[$y]['naissance'] === '', (string)$byId[$y]['naissance']]);
        return $ids;
    };

    // ── Fiches, chapitre par chapitre ─────────────────────────
    $fiches = '';
    $nbGenMax = 0;
    foreach ($arbres as $ci => $arbre) {
        $fiches .= '<section class="chapitre"><div class="chap-tete">'
            . '<h2 class="chap">' . livre_e($arbre['titre']) . '</h2>'
            . ($arbre['sous'] ? '<div class="chap-sous">' . livre_e($arbre['sous']) . '</div>' : '')
            . '<div class="chap-sous">' . count($arbre['membres']) . ' personnes</div></div>';

        // Générations relatives à l'arbre
        $gensArbre = array_values(array_unique(array_map(fn($id) => (int)$byId[$id]['generation'], $arbre['membres'])));
        sort($gensArbre);
        $nbGenMax = max($nbGenMax, count($gensArbre));
        $genCourante = null;
        foreach ($arbre['propres'] as $id) {
            $p = $byId[$id];
            if ($genCourante !== (int)$p['generation']) {
                $genCourante = (int)$p['generation'];
                $fiches .= '<h3 class="gen">Génération ' . (array_search($genCourante, $gensArbre, true) + 1) . '</h3>';
            }
            $fiches .= livre_fiche($p, $num[$id], $parentsAff[$id] ?? [], $conjoints[$id] ?? [], $enfantsAff[$id] ?? [],
                                   $ref, $parNaissance, $nomComplet, $imgBase, $genreDe);
        }
        if ($arbre['ailleurs']) {
            $fiches .= '<div class="ailleurs"><b>Font aussi partie de cet arbre</b> (fiche dans un autre arbre) :<br>'
                . implode(' · ', array_map($ref, $arbre['ailleurs'])) . '</div>';
        }
        $fiches .= '</section>';
    }

    $date = livre_date(date('Y-m-d'));
    $print = $autoPrint ? '<script>window.addEventListener("load",()=>setTimeout(()=>window.print(),300));</script>' : '';

    return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<title>Livre de famille — {$date}</title>
<style>
@page { size: A4; margin: 16mm 15mm 18mm; }
* { box-sizing: border-box; }
body { font-family: Georgia, 'Times New Roman', serif; color: #222; font-size: 10.5pt; line-height: 1.4; margin: 0; background: #fff; }
.aide { font-family: system-ui, sans-serif; background: #fff8e1; border: 1px solid #e0c060; padding: 10px 14px; margin: 12px; border-radius: 6px; font-size: 10pt; }
@media print { .aide { display: none; } }
h3.gen { break-after: avoid; page-break-after: avoid; font-weight: normal; font-size: 14pt; color: #555; border-bottom: 1px solid #ccc; padding-bottom: 2px; margin: 16px 0 6px; }
.chapitre + .chapitre { break-before: page; page-break-before: always; }
.chap-tete { text-align: center; margin: 6mm 0 8mm; }
h2.chap { font-weight: normal; font-size: 24pt; margin: 4px 0; }
.chap-sous { color: #666; font-size: 10.5pt; }
.ailleurs { margin-top: 12px; font-size: 9.5pt; color: #444; line-height: 1.6; page-break-inside: avoid; }
.fiche { display: grid; grid-template-columns: 24mm 1fr; column-gap: 5mm; padding: 8px 0 10px; border-bottom: 1px solid #ddd; page-break-inside: avoid; }
.portrait { width: 24mm; height: 30mm; object-fit: cover; border-radius: 3px; border: 1px solid #ccc; }
.portrait.vide { display: flex; align-items: center; justify-content: center; background: #f2f0ea; color: #999; font-size: 16pt; }
h4 { margin: 0 0 4px; font-size: 13.5pt; font-weight: bold; }
h4 .n { display: inline-block; min-width: 9mm; color: #8a6d3b; font-weight: normal; }
table { border-collapse: collapse; }
th { text-align: left; vertical-align: top; font-weight: normal; color: #666; padding: 1px 10px 1px 0; white-space: nowrap; font-size: 9.5pt; width: 31mm; }
td { vertical-align: top; padding: 1px 0; }
.bio { grid-column: 1 / -1; margin-top: 6px; font-size: 9.5pt; text-align: justify; color: #333; }
.mut { color: #777; font-weight: normal; }
.num { color: #8a6d3b; font-size: 9pt; white-space: nowrap; }
</style>
</head>
<body>
<div class="aide">Pour obtenir le PDF : dans la fenêtre d'impression, choisis « Enregistrer au format PDF » comme imprimante. Pense à cocher « Graphiques d'arrière-plan » et à décocher « En-têtes et pieds de page ».</div>

{$fiches}

{$print}
</body>
</html>
HTML;
}
