<?php
// ─────────────────────────────────────────────────────────────
//  LIVRE DE FAMILLE — libellés et dates dans les 9 langues du site
//  d = jour, m = mois, y = année ; m_seul = mois sans jour.
// ─────────────────────────────────────────────────────────────

const LIVRE_I18N = [
  'fr' => [
    'mois' => ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1er',
    'ne' => 'Né', 'nee' => 'Née', 'decede' => 'Décédé', 'decedee' => 'Décédée',
    'nom_naiss' => 'Nom de naissance', 'profession' => 'Profession', 'parents' => 'Parents',
    'conjoint' => 'Conjoint', 'conjoints' => 'Conjoints', 'enfants' => 'Enfants', 'demenagements' => 'Déménagements',
    'generation' => 'Génération {n}', 'famille' => 'Famille de {noms}', 'et' => 'et', 'personnes' => '{n} personnes',
    'nee_sous' => 'née', 'a_lieu' => '{date} à {lieu}', 'lieu_seul' => 'à {lieu}',
    'depuis_le' => 'depuis le {date}', 'depuis' => 'depuis {date}', 'jusquau' => 'jusqu’au {date}', 'jusquen' => 'jusqu’en {date}',
    'fiancailles' => 'fiançailles', 'date_inconnue' => 'date inconnue', 'lieu_inconnu' => 'lieu inconnu',
    'aussi' => 'Font aussi partie de cet arbre', 'autre_arbre' => 'fiche dans un autre arbre', 'voir' => 'voir « {titre} »',
    'autres' => 'Autres membres', 'titre' => 'Livre de famille',
    'aide' => 'Pour obtenir le PDF : dans la fenêtre d’impression, choisis « Enregistrer au format PDF » comme imprimante. Pense à cocher « Graphiques d’arrière-plan » et à décocher « En-têtes et pieds de page ».',
  ],
  'pt' => [
    'mois' => ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'],
    'date' => '{d} de {m} de {y}', 'date_m' => '{m} de {y}', 'premier' => '1',
    'ne' => 'Nascido', 'nee' => 'Nascida', 'decede' => 'Falecido', 'decedee' => 'Falecida',
    'nom_naiss' => 'Nome de nascimento', 'profession' => 'Profissão', 'parents' => 'Pais',
    'conjoint' => 'Cônjuge', 'conjoints' => 'Cônjuges', 'enfants' => 'Filhos', 'demenagements' => 'Mudanças de casa',
    'generation' => 'Geração {n}', 'famille' => 'Família de {noms}', 'et' => 'e', 'personnes' => '{n} pessoas',
    'nee_sous' => 'nascida', 'a_lieu' => '{date} em {lieu}', 'lieu_seul' => 'em {lieu}',
    'depuis_le' => 'desde {date}', 'depuis' => 'desde {date}', 'jusquau' => 'até {date}', 'jusquen' => 'até {date}',
    'fiancailles' => 'noivado', 'date_inconnue' => 'data desconhecida', 'lieu_inconnu' => 'local desconhecido',
    'aussi' => 'Também fazem parte desta árvore', 'autre_arbre' => 'ficha noutra árvore', 'voir' => 'ver «{titre}»',
    'autres' => 'Outros membros', 'titre' => 'Livro de família',
    'aide' => 'Para obter o PDF: na janela de impressão, escolha «Guardar como PDF» como impressora. Marque «Gráficos de fundo» e desmarque «Cabeçalhos e rodapés».',
  ],
  'en' => [
    'mois' => ['January','February','March','April','May','June','July','August','September','October','November','December'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1',
    'ne' => 'Born', 'nee' => 'Born', 'decede' => 'Died', 'decedee' => 'Died',
    'nom_naiss' => 'Birth name', 'profession' => 'Occupation', 'parents' => 'Parents',
    'conjoint' => 'Spouse', 'conjoints' => 'Spouses', 'enfants' => 'Children', 'demenagements' => 'Moves',
    'generation' => 'Generation {n}', 'famille' => 'Family of {noms}', 'et' => 'and', 'personnes' => '{n} people',
    'nee_sous' => 'née', 'a_lieu' => '{date} in {lieu}', 'lieu_seul' => 'in {lieu}',
    'depuis_le' => 'since {date}', 'depuis' => 'since {date}', 'jusquau' => 'until {date}', 'jusquen' => 'until {date}',
    'fiancailles' => 'engagement', 'date_inconnue' => 'unknown date', 'lieu_inconnu' => 'unknown place',
    'aussi' => 'Also part of this tree', 'autre_arbre' => 'profile in another tree', 'voir' => 'see “{titre}”',
    'autres' => 'Other members', 'titre' => 'Family book',
    'aide' => 'To get the PDF: in the print window, choose “Save as PDF” as the printer. Tick “Background graphics” and untick “Headers and footers”.',
  ],
  'de' => [
    'mois' => ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'],
    'date' => '{d}. {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1',
    'ne' => 'Geboren', 'nee' => 'Geboren', 'decede' => 'Gestorben', 'decedee' => 'Gestorben',
    'nom_naiss' => 'Geburtsname', 'profession' => 'Beruf', 'parents' => 'Eltern',
    'conjoint' => 'Ehepartner', 'conjoints' => 'Ehepartner', 'enfants' => 'Kinder', 'demenagements' => 'Umzüge',
    'generation' => 'Generation {n}', 'famille' => 'Familie von {noms}', 'et' => 'und', 'personnes' => '{n} Personen',
    'nee_sous' => 'geb.', 'a_lieu' => '{date} in {lieu}', 'lieu_seul' => 'in {lieu}',
    'depuis_le' => 'seit dem {date}', 'depuis' => 'seit {date}', 'jusquau' => 'bis zum {date}', 'jusquen' => 'bis {date}',
    'fiancailles' => 'Verlobung', 'date_inconnue' => 'Datum unbekannt', 'lieu_inconnu' => 'Ort unbekannt',
    'aussi' => 'Gehören auch zu diesem Baum', 'autre_arbre' => 'Eintrag in einem anderen Baum', 'voir' => 'siehe „{titre}“',
    'autres' => 'Weitere Mitglieder', 'titre' => 'Familienbuch',
    'aide' => 'So erhalten Sie das PDF: Wählen Sie im Druckfenster „Als PDF speichern“ als Drucker. Aktivieren Sie „Hintergrundgrafiken“ und deaktivieren Sie „Kopf- und Fußzeilen“.',
  ],
  'es' => [
    'mois' => ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'],
    'date' => '{d} de {m} de {y}', 'date_m' => '{m} de {y}', 'premier' => '1',
    'ne' => 'Nacido', 'nee' => 'Nacida', 'decede' => 'Fallecido', 'decedee' => 'Fallecida',
    'nom_naiss' => 'Apellido de nacimiento', 'profession' => 'Profesión', 'parents' => 'Padres',
    'conjoint' => 'Cónyuge', 'conjoints' => 'Cónyuges', 'enfants' => 'Hijos', 'demenagements' => 'Mudanzas',
    'generation' => 'Generación {n}', 'famille' => 'Familia de {noms}', 'et' => 'y', 'personnes' => '{n} personas',
    'nee_sous' => 'de soltera', 'a_lieu' => '{date} en {lieu}', 'lieu_seul' => 'en {lieu}',
    'depuis_le' => 'desde el {date}', 'depuis' => 'desde {date}', 'jusquau' => 'hasta el {date}', 'jusquen' => 'hasta {date}',
    'fiancailles' => 'compromiso', 'date_inconnue' => 'fecha desconocida', 'lieu_inconnu' => 'lugar desconocido',
    'aussi' => 'También forman parte de este árbol', 'autre_arbre' => 'ficha en otro árbol', 'voir' => 'ver «{titre}»',
    'autres' => 'Otros miembros', 'titre' => 'Libro de familia',
    'aide' => 'Para obtener el PDF: en la ventana de impresión, elige «Guardar como PDF» como impresora. Marca «Gráficos de fondo» y desmarca «Encabezados y pies de página».',
  ],
  'it' => [
    'mois' => ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1º',
    'ne' => 'Nato', 'nee' => 'Nata', 'decede' => 'Deceduto', 'decedee' => 'Deceduta',
    'nom_naiss' => 'Cognome da nubile', 'profession' => 'Professione', 'parents' => 'Genitori',
    'conjoint' => 'Coniuge', 'conjoints' => 'Coniugi', 'enfants' => 'Figli', 'demenagements' => 'Traslochi',
    'generation' => 'Generazione {n}', 'famille' => 'Famiglia di {noms}', 'et' => 'e', 'personnes' => '{n} persone',
    'nee_sous' => 'nata', 'a_lieu' => '{date} a {lieu}', 'lieu_seul' => 'a {lieu}',
    'depuis_le' => 'dal {date}', 'depuis' => 'dal {date}', 'jusquau' => 'fino al {date}', 'jusquen' => 'fino al {date}',
    'fiancailles' => 'fidanzamento', 'date_inconnue' => 'data sconosciuta', 'lieu_inconnu' => 'luogo sconosciuto',
    'aussi' => 'Fanno parte anche di questo albero', 'autre_arbre' => 'scheda in un altro albero', 'voir' => 'vedi «{titre}»',
    'autres' => 'Altri membri', 'titre' => 'Libro di famiglia',
    'aide' => 'Per ottenere il PDF: nella finestra di stampa, scegli «Salva come PDF» come stampante. Spunta «Grafica di sfondo» e togli «Intestazioni e piè di pagina».',
  ],
  'el' => [
    'mois' => ['Ιανουαρίου','Φεβρουαρίου','Μαρτίου','Απριλίου','Μαΐου','Ιουνίου','Ιουλίου','Αυγούστου','Σεπτεμβρίου','Οκτωβρίου','Νοεμβρίου','Δεκεμβρίου'],
    'mois_seul' => ['Ιανουάριος','Φεβρουάριος','Μάρτιος','Απρίλιος','Μάιος','Ιούνιος','Ιούλιος','Αύγουστος','Σεπτέμβριος','Οκτώβριος','Νοέμβριος','Δεκέμβριος'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1',
    'ne' => 'Γεννήθηκε', 'nee' => 'Γεννήθηκε', 'decede' => 'Πέθανε', 'decedee' => 'Πέθανε',
    'nom_naiss' => 'Πατρικό επώνυμο', 'profession' => 'Επάγγελμα', 'parents' => 'Γονείς',
    'conjoint' => 'Σύζυγος', 'conjoints' => 'Σύζυγοι', 'enfants' => 'Παιδιά', 'demenagements' => 'Μετακομίσεις',
    'generation' => 'Γενιά {n}', 'famille' => 'Οικογένεια: {noms}', 'et' => 'και', 'personnes' => '{n} άτομα',
    'nee_sous' => 'το γένος', 'a_lieu' => '{date}, {lieu}', 'lieu_seul' => '{lieu}',
    'depuis_le' => 'από {date}', 'depuis' => 'από {date}', 'jusquau' => 'έως {date}', 'jusquen' => 'έως {date}',
    'fiancailles' => 'αρραβώνας', 'date_inconnue' => 'άγνωστη ημερομηνία', 'lieu_inconnu' => 'άγνωστος τόπος',
    'aussi' => 'Ανήκουν επίσης σε αυτό το δέντρο', 'autre_arbre' => 'καρτέλα σε άλλο δέντρο', 'voir' => 'βλ. «{titre}»',
    'autres' => 'Άλλα μέλη', 'titre' => 'Βιβλίο οικογένειας',
    'aide' => 'Για το PDF: στο παράθυρο εκτύπωσης, επιλέξτε «Αποθήκευση ως PDF» ως εκτυπωτή. Ενεργοποιήστε τα «Γραφικά φόντου» και απενεργοποιήστε τις «Κεφαλίδες και υποσέλιδα».',
  ],
  'ht' => [
    'mois' => ['janvye','fevriye','mas','avril','me','jen','jiyè','out','septanm','oktòb','novanm','desanm'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1ye',
    'ne' => 'Fèt', 'nee' => 'Fèt', 'decede' => 'Mouri', 'decedee' => 'Mouri',
    'nom_naiss' => 'Non jèn fi', 'profession' => 'Pwofesyon', 'parents' => 'Paran',
    'conjoint' => 'Konjwen', 'conjoints' => 'Konjwen yo', 'enfants' => 'Pitit', 'demenagements' => 'Demenajman',
    'generation' => 'Jenerasyon {n}', 'famille' => 'Fanmi {noms}', 'et' => 'ak', 'personnes' => '{n} moun',
    'nee_sous' => 'non jèn fi', 'a_lieu' => '{date} nan {lieu}', 'lieu_seul' => 'nan {lieu}',
    'depuis_le' => 'depi {date}', 'depuis' => 'depi {date}', 'jusquau' => 'jiska {date}', 'jusquen' => 'jiska {date}',
    'fiancailles' => 'fiyansay', 'date_inconnue' => 'dat nou pa konnen', 'lieu_inconnu' => 'kote nou pa konnen',
    'aussi' => 'Yo fè pati pye bwa sa a tou', 'autre_arbre' => 'fich nan yon lòt pye bwa', 'voir' => 'gade « {titre} »',
    'autres' => 'Lòt manm', 'titre' => 'Liv fanmi',
    'aide' => 'Pou jwenn PDF la: nan fenèt enpresyon an, chwazi « Anrejistre an PDF » kòm enprimant. Make « Grafik dèyè plan » epi retire « Antèt ak pye paj ».',
  ],
  'fa' => [
    'mois' => ['ژانویه','فوریه','مارس','آوریل','مه','ژوئن','ژوئیه','اوت','سپتامبر','اکتبر','نوامبر','دسامبر'],
    'date' => '{d} {m} {y}', 'date_m' => '{m} {y}', 'premier' => '1', 'rtl' => true,
    'ne' => 'تولد', 'nee' => 'تولد', 'decede' => 'درگذشت', 'decedee' => 'درگذشت',
    'nom_naiss' => 'نام خانوادگی پدری', 'profession' => 'شغل', 'parents' => 'والدین',
    'conjoint' => 'همسر', 'conjoints' => 'همسران', 'enfants' => 'فرزندان', 'demenagements' => 'نقل مکان‌ها',
    'generation' => 'نسل {n}', 'famille' => 'خانوادهٔ {noms}', 'et' => 'و', 'personnes' => '{n} نفر',
    'nee_sous' => 'با نام پدری', 'a_lieu' => '{date} در {lieu}', 'lieu_seul' => 'در {lieu}',
    'depuis_le' => 'از {date}', 'depuis' => 'از {date}', 'jusquau' => 'تا {date}', 'jusquen' => 'تا {date}',
    'fiancailles' => 'نامزدی', 'date_inconnue' => 'تاریخ نامعلوم', 'lieu_inconnu' => 'مکان نامعلوم',
    'aussi' => 'این افراد هم عضو این درخت هستند', 'autre_arbre' => 'برگه در درختی دیگر', 'voir' => 'نگاه کنید به «{titre}»',
    'autres' => 'سایر اعضا', 'titre' => 'کتاب خانواده',
    'aide' => 'برای دریافت PDF: در پنجرهٔ چاپ، «ذخیره به صورت PDF» را به عنوان چاپگر انتخاب کنید. «گرافیک پس‌زمینه» را فعال و «سربرگ و پانویس» را غیرفعال کنید.',
  ],
];

/** Langue courante du livre (fr par défaut). */
function livre_lang(?string $set = null): string {
    static $lang = 'fr';
    if ($set !== null) $lang = isset(LIVRE_I18N[$set]) ? $set : 'fr';
    return $lang;
}

/** Libellé traduit, avec remplacement des {variables}. */
function livre_t(string $cle, array $vars = []): string {
    $s = LIVRE_I18N[livre_lang()][$cle] ?? LIVRE_I18N['fr'][$cle] ?? $cle;
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
    return $s;
}

/**
 * Traduit une liste de textes vers la langue du livre avec Google Translate,
 * comme la traduction automatique du site (api/translate.php).
 * En cas d'échec ou sans clé, renvoie les textes d'origine.
 */
function livre_traduire(array $textes, string $cible): array {
    $textes = array_values(array_unique(array_filter(array_map('trim', $textes), 'strlen')));
    $res = array_combine($textes, $textes) ?: [];
    if (!$textes || !defined('GOOGLE_API_KEY') || !GOOGLE_API_KEY) return $res;

    foreach (array_chunk($textes, 100) as $lot) {
        $payload = json_encode(['q' => $lot, 'target' => $cible, 'format' => 'text']);
        $ctx = stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\nContent-Length: " . strlen($payload),
            'content' => $payload,
            'timeout' => 10,
        ]]);
        $rep = @file_get_contents('https://translation.googleapis.com/language/translate/v2?key='
                                  . urlencode(GOOGLE_API_KEY), false, $ctx);
        $trad = $rep ? (json_decode($rep, true)['data']['translations'] ?? null) : null;
        if (!is_array($trad) || count($trad) !== count($lot)) continue;
        foreach ($lot as $i => $orig) {
            $t = trim(html_entity_decode($trad[$i]['translatedText'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($t !== '') $res[$orig] = $t;
        }
    }
    return $res;
}
