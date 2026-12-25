<?php
// ══════════════════════════════════════════════════════════════════════════════
//  NOTIFY_CRON.PHP — Script de notification par e-mail
//  À lancer par une tâche planifiée OVH, une fois par heure (ligne de commande, sans token) :
//    php /home/votre_compte/www/api/notify_cron.php
//  Ou par une adresse, si NOTIFY_TOKEN est renseigné dans config.php :
//    https://votre-site.fr/api/notify_cron.php?token=VOTRE_TOKEN
//  Anniversaires : un mail par jour, à partir de 8 h. Modifications : un mail par jour au plus,
//  1 h après la dernière. Un envoi entièrement raté est retenté au passage suivant.
// ══════════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/arbres.php';

// ── Protection par token : l'accès HTTP exige NOTIFY_TOKEN, sauf appel par api/dev.php (admin connecté)
if (PHP_SAPI !== 'cli' && empty($GLOBALS['_CRON_INTERNE'])) {
    if (NOTIFY_TOKEN === '' || !hash_equals(NOTIFY_TOKEN, (string)($_GET['token'] ?? ''))) {
        http_response_code(403); echo 'Accès refusé'; exit;
    }
}

$db     = pdo();
$dryRun = !empty($GLOBALS['_CRON_DRY_RUN']); // simulation : aucun mail, aucun état modifié

$arbresDuSite = arbres_du_site($db);
if (!$dryRun) arbres_migrer($db, $arbresDuSite); // abonnements et journal suivent un arbre qui a changé d'identifiant

// Abonnés avec leurs arbres (aucun = tous)
$recipients = $db->query('SELECT id, email FROM notification_emails ORDER BY id')->fetchAll();
$abonnements = $db->query('SELECT email_id, arbre_id FROM notification_email_arbres')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);

/**
 * Envoie à chaque abonné sa part de $elements : $arbresDe(élément) donne ses arbres, $corps(éléments) le texte.
 * Renvoie [nombre d'abonnés concernés, nombre de mails partis].
 */
$envoyer = function (array $elements, callable $arbresDe, callable $corps, string $sujet, string $format)
        use ($recipients, $abonnements, $dryRun): array {
    $entetes = "MIME-Version: 1.0\r\n"
        . "Content-Type: $format; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . 'From: Notre Famille <' . NOTIFY_FROM . ">\r\n"
        . 'X-Mailer: PHP/' . phpversion();
    $concernes = $partis = 0;
    foreach ($recipients as $r) {
        $suivis = $abonnements[$r['id']] ?? [];
        $part   = $suivis ? array_values(array_filter($elements, fn($e) => array_intersect($arbresDe($e), $suivis))) : $elements;
        if (!$part) continue;
        $concernes++;
        if ($dryRun || mail($r['email'], '=?UTF-8?B?' . base64_encode($sujet) . '?=', chunk_split(base64_encode($corps($part))), $entetes)) $partis++;
    }
    return [$concernes, $partis];
};

if (!$dryRun) $db->exec('INSERT IGNORE INTO notification_state (id) VALUES (1)');
$state = $db->query('SELECT * FROM notification_state WHERE id=1')->fetch() ?: ['send_after' => null, 'last_sent' => null, 'birthday_sent_date' => null];

// ── Anniversaires du jour (personnes vivantes) ────────────────────────────────
try {
    $ici = new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
    $h   = (int)$ici->format('H');
    if ($dryRun || $h >= 8 && $h < 22 && $state['birthday_sent_date'] !== $ici->format('Y-m-d')) {
        $jours = [$ici->format('m-d')];
        if ($jours[0] === '02-28' && $ici->format('L') === '0') $jours[] = '02-29'; // né un 29 février : fêté le 28 les autres années
        $st = $db->prepare("SELECT id, prenom, nom, naissance FROM personnes
                            WHERE vivant=1 AND naissance IS NOT NULL AND DATE_FORMAT(naissance, '%m-%d') IN (?,?)");
        $st->execute([$jours[0], $jours[1] ?? $jours[0]]);
        $birthdays = $st->fetchAll();
        if ($birthdays && $recipients) {
            $arbresDe = [];
            foreach ($arbresDuSite as $a) {
                foreach ([...$a['membres'], ...$a['conjoints']] as $pid) $arbresDe[$pid][] = $a['id'];
            }
            [$concernes, $partis] = $envoyer($birthdays, fn($p) => $arbresDe[(int)$p['id']] ?? [], function (array $part) use ($ici) {
                $lignes = '';
                foreach ($part as $p) {
                    $age = (int)$ici->format('Y') - (int)substr($p['naissance'], 0, 4);
                    $lignes .= "🎂 {$p['prenom']} " . nom_famille($p['nom']) . " — {$age} ans\n";
                }
                return "🌿 Notre Famille — Anniversaires du jour\n\n{$lignes}";
            }, '🎂 Anniversaires — Notre Famille', 'text/plain');
            echo ($dryRun ? '[simulation] ' : '') . count($birthdays) . " anniversaire(s), mail envoyé à {$partis}/{$concernes} destinataire(s).\n";
            if (!$dryRun && ($partis || !$concernes)) {
                $db->prepare('UPDATE notification_state SET birthday_sent_date=? WHERE id=1')->execute([$ici->format('Y-m-d')]);
            }
        }
    }
} catch (\Throwable $e) {
    echo "Erreur anniversaires : " . $e->getMessage() . "\n";
}

// ── Vérifier l'état des notifications ────────────────────────────────────────
// Heure de la base, prise avant tout : une modification enregistrée pendant l'envoi partira au suivant
$borne = $db->query('SELECT NOW()')->fetchColumn();

// La simulation ignore les délais
if (!$dryRun) {
    if (!$state['send_after']) { echo "Aucune notification en attente.\n"; return; }
    // L'heure d'envoi n'est pas encore arrivée (repoussée d'1 h à chaque modification)
    if ($state['send_after'] > date('Y-m-d H:i:s')) { echo "Envoi prévu après : {$state['send_after']}\n"; return; }
    // Limite : 1 email par jour maximum
    if ($state['last_sent'] && strtotime($state['last_sent']) > strtotime($borne) - 86400) {
        echo "Dernier envoi trop récent : {$state['last_sent']}\n"; return;
    }
}

// ── Récupérer les modifications en attente ────────────────────────────────────
$s = $db->prepare('SELECT * FROM modification_log WHERE created_at >= ? AND created_at < ? ORDER BY created_at DESC, id DESC');
$s->execute([$state['last_sent'] ?? '1970-01-01 00:00:00', $borne]);
$logs = $s->fetchAll();
// send_after n'est effacé que si aucune modification ne l'a repoussé entre-temps
$finir = fn(string $etat, array $valeurs) => $db->prepare(
    "UPDATE notification_state SET $etat send_after=CASE WHEN send_after=? THEN NULL ELSE send_after END WHERE id=1"
)->execute([...$valeurs, $state['send_after']]);
if (!$logs) {
    if (!$dryRun) $finir('', []);
    echo "Aucune modification à notifier.\n"; return;
}
if (!$recipients) { echo "Aucun destinataire configuré.\n"; return; }

// ── Constructeur du corps du mail (HTML) ─────────────────────────────────────
$typeHash  = [
    'personne'  => 'person',
    'evenement' => 'event',
    'anecdote'  => 'anecdote',
    'tresor'    => 'tresor',
    'recette'   => 'recette',
    'auto'      => 'auto',
    'lien'      => 'person', // fiche où le lien a été modifié
];
$actionColors = [
    'ajout'        => ['bg' => '#e8f5e9', 'fg' => '#2e7d32', 'label' => '＋ Ajout'],
    'modification' => ['bg' => '#fff8e8', 'fg' => '#8b5e3c', 'label' => '✎ Modification'],
    'suppression'  => ['bg' => '#fdecea', 'fg' => '#c0392b', 'label' => '✕ Suppression'],
];
$typeIcons = [
    'personne'  => '👤',
    'evenement' => '📅',
    'anecdote'  => '📖',
    'tresor'    => '🏺',
    'recette'   => '🍽️',
    'auto'      => '🚗',
    'lien'      => '🔗',
];

$buildBody = function(array $recipientLogs) use ($typeHash, $actionColors, $typeIcons): string {
    $rowsHtml = '';
    foreach ($recipientLogs as $log) {
        $date   = date('d/m/Y à H:i', strtotime($log['created_at']));
        $icon   = $typeIcons[$log['type']] ?? '•';
        $ac     = $actionColors[$log['action']] ?? ['bg' => '#f0ede8', 'fg' => '#6b5e4e', 'label' => $log['action']];
        $auteur = $log['auteur'] ? htmlspecialchars($log['auteur']) : '';

        $badge = '<span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:.68rem;font-weight:600;'
            . 'background:' . $ac['bg'] . ';color:' . $ac['fg'] . ';letter-spacing:.02em;">' . $ac['label'] . '</span>';

        $btn  = '';
        $hash = $typeHash[$log['type']] ?? null;
        if ($hash && !empty($log['object_id']) && $log['action'] !== 'suppression') {
            $url = rtrim(SITE_URL, '/') . '/#' . $hash . '/' . (int)$log['object_id'];
            $btn = '<a href="' . $url . '" style="display:inline-block;margin-top:8px;padding:5px 14px;'
                . 'background:#c5a880;color:#fff;text-decoration:none;border-radius:4px;'
                . 'font-size:.75rem;font-family:Georgia,serif;letter-spacing:.03em;">Voir →</a>';
        }

        $rowsHtml .= '<tr><td style="padding:0 0 10px;">'
            . '<div style="background:#faf8f5;border:1px solid #ece6dd;border-radius:6px;padding:12px 14px;">'
            . '<table width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td style="font-size:1.1rem;width:28px;vertical-align:top;padding-top:1px;">' . $icon . '</td>'
            . '<td style="vertical-align:top;">'
            . '<div style="margin-bottom:4px;">' . $badge
            . '<span style="font-size:.72rem;color:#a09080;margin-left:8px;">' . $date . '</span></div>'
            . '<div style="font-size:.9rem;color:#2a2118;font-weight:500;">' . htmlspecialchars($log['description']) . '</div>'
            . ($auteur ? '<div style="font-size:.75rem;color:#7a6a58;margin-top:2px;">par ' . $auteur . '</div>' : '')
            . ($btn ? '<div>' . $btn . '</div>' : '')
            . '</td></tr></table>'
            . '</div>'
            . '</td></tr>';
    }

    $nbModifs = count($recipientLogs);
    $siteUrl  = rtrim(SITE_URL, '/');
    return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f0ede8;font-family:Georgia,serif;color:#2a2118;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0ede8;padding:32px 16px;">
<tr><td align="center">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">

  <!-- En-tête -->
  <tr><td style="background:#2a2118;border-radius:8px 8px 0 0;padding:24px 28px;">
    <div style="font-size:1.4rem;color:#c5a880;letter-spacing:.04em;">🌿 Notre Famille</div>
    <div style="font-size:.8rem;color:#a09080;margin-top:4px;letter-spacing:.06em;text-transform:uppercase;">Mises à jour</div>
  </td></tr>

  <!-- Corps -->
  <tr><td style="background:#fff;padding:24px 28px;">
    <p style="font-size:.82rem;color:#6b5e4e;margin:0 0 18px;border-bottom:1px solid #ece6dd;padding-bottom:12px;">
      <strong>{$nbModifs}</strong> modification(s) enregistrée(s)
    </p>
    <table width="100%" cellpadding="0" cellspacing="0">
      {$rowsHtml}
    </table>
  </td></tr>

  <!-- Pied de page -->
  <tr><td style="background:#faf8f5;border-top:1px solid #ece6dd;border-radius:0 0 8px 8px;padding:14px 28px;">
    <table width="100%" cellpadding="0" cellspacing="0"><tr>
      <td style="font-size:.7rem;color:#a09080;">Abonné aux notifications de Notre Famille</td>
      <td align="right">
        <a href="{$siteUrl}" style="font-size:.7rem;color:#8b5e3c;text-decoration:none;">Ouvrir le site →</a>
      </td>
    </tr></table>
  </td></tr>

</table>
</td></tr></table>
</body></html>
HTML;
};

// ── Envoyer le mail à chaque destinataire (filtré par arbre) ──────────────────
[$concernes, $sent] = $envoyer($logs, fn($l) => [$l['arbre_id']], $buildBody, '🌿 Mise à jour — Notre Famille', 'text/html');
$bilan = "Mail envoyé à {$sent}/{$concernes} destinataire(s). " . count($logs) . ' modification(s)';

// ── Mettre à jour l'état ──────────────────────────────────────────────────────
if ($dryRun) { echo "[simulation] {$bilan} — état conservé.\n"; return; }
if ($concernes && !$sent) { echo "Échec : aucun mail n'est parti, nouvel essai au prochain passage.\n"; return; }
$finir('last_sent=?,', [$borne]);
echo "{$bilan} notifiée(s).\n";
