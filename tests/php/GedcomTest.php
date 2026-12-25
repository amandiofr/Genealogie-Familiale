<?php
require_once __DIR__ . '/DbTestCase.php';
require_once __DIR__ . '/../../lib/gedcom.php';

/** Export et import GEDCOM : appelle le vrai code de lib/gedcom.php. */
class GedcomTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->vider(); // même si seed.sql est présent
    }

    private function vider(): void
    {
        $this->db->exec('DELETE FROM liens; DELETE FROM personnes;');
    }

    private function lien(int $a, int $b, string $type, array $extra = []): void
    {
        $this->db->prepare('INSERT INTO liens (personne_a,personne_b,type,date_debut,date_fin,notes) VALUES (?,?,?,?,?,?)')
                 ->execute([$a, $b, $type, $extra['date_debut'] ?? null, $extra['date_fin'] ?? null, $extra['notes'] ?? null]);
    }

    private function allerRetour(): string
    {
        $ged = build_gedcom($this->db);
        $this->vider();
        import_gedcom($ged, $this->db);
        return $ged;
    }

    private function importer(string ...$lignes): void
    {
        import_gedcom(implode("\n", ['0 HEAD', ...$lignes, '0 TRLR']), $this->db);
    }

    private function personne(string $prenom): array
    {
        $st = $this->db->prepare('SELECT * FROM personnes WHERE prenom=?');
        $st->execute([$prenom]);
        return $st->fetch();
    }

    private function parentsDe(string $prenom): array
    {
        $st = $this->db->prepare("SELECT p.prenom FROM liens l JOIN personnes p ON p.id=l.personne_a
            JOIN personnes e ON e.id=l.personne_b WHERE l.type='parent_enfant' AND e.prenom=? ORDER BY p.prenom");
        $st->execute([$prenom]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testDates(): void
    {
        $this->assertSame('12 MAR 1950', iso_to_ged('1950-03-12'));
        $this->assertSame('MAR 1950', iso_to_ged('1950-03'));
        $this->assertSame('', iso_to_ged(null));
        $this->assertSame('', iso_to_ged('0000-00-00'));
        $this->assertSame('1950-03-12', ged_to_iso('12 MAR 1950'));
        $this->assertSame('1950-03-01', ged_to_iso('mar 1950'));
        $this->assertSame('1950-01-01', ged_to_iso('ABT 1950'));
        foreach ([null, '', '31 FEB 1950', 'BET 1950 AND 1960', '12 XXX 1950'] as $d) $this->assertNull(ged_to_iso($d));
    }

    public function testAllerRetourPersonne(): void
    {
        $bio = str_repeat('é', 300) . " mot  double\n\nmail a@b.fr " . str_repeat('un deux ', 80) . 'fin';
        $champs = ['nom_naiss' => 'Müller', 'genre' => 'female', 'naissance' => '1950-01-02', 'lieu_naiss' => 'Évora',
                   'deces' => '2001-12-31', 'lieu_deces' => 'Lyon', 'vivant' => 0, 'profession' => 'Couturière', 'biographie' => $bio];
        $this->insertPerson('Anne', 'Dupont', $champs);
        $ged = $this->allerRetour();

        $this->assertTrue(mb_check_encoding($ged, 'UTF-8'));
        foreach (explode("\r\n", $ged) as $l) $this->assertLessThanOrEqual(255, strlen($l));
        $p = $this->personne('Anne');
        $this->assertSame('Dupont', $p['nom']);
        foreach ($champs as $c => $v) $this->assertEquals($v, $p[$c], $c);
    }

    public function testDecesSansDateEtLieuSansDate(): void
    {
        $this->insertPerson('Mort', 'Z', ['vivant' => 0, 'lieu_naiss' => 'Porto']);
        $this->allerRetour();
        $p = $this->personne('Mort');
        $this->assertEquals(0, $p['vivant']);
        $this->assertNull($p['deces']);
        $this->assertSame('Porto', $p['lieu_naiss']);
    }

    public function testParentRemarieGardeLesEnfantsDeChaqueCouple(): void
    {
        $paul = $this->insertPerson('Paul', 'X', ['genre' => 'male']);
        $anne = $this->insertPerson('Anne', 'X', ['genre' => 'female']);
        $eve  = $this->insertPerson('Eve', 'Y', ['genre' => 'female']);
        [$k1, $k2, $k3] = array_map(fn($n) => $this->insertPerson($n, 'X'), ['Un', 'Deux', 'Seul']);
        $this->lien($paul, $anne, 'conjoint', ['date_debut' => '1970-05-01', 'date_fin' => '1980-06-02', 'notes' => "Mairie\nÉglise"]);
        $this->lien($eve, $paul, 'fiancailles');
        foreach ([[$paul, $k1], [$anne, $k1], [$paul, $k2], [$eve, $k2], [$paul, $k3]] as [$p, $e]) $this->lien($p, $e, 'parent_enfant');
        $this->allerRetour();

        $this->assertSame(['Anne', 'Paul'], $this->parentsDe('Un'));
        $this->assertSame(['Eve', 'Paul'], $this->parentsDe('Deux'));
        $this->assertSame(['Paul'], $this->parentsDe('Seul'));
        $l = $this->db->query("SELECT * FROM liens WHERE type='conjoint'")->fetchAll();
        $this->assertCount(1, $l);
        $this->assertSame(['1970-05-01', '1980-06-02', "Mairie\nÉglise"], [$l[0]['date_debut'], $l[0]['date_fin'], $l[0]['notes']]);
        $this->assertEquals(1, $this->db->query("SELECT COUNT(*) FROM liens WHERE type='fiancailles'")->fetchColumn());
    }

    public function testParentsSansCoupleEtEnfantDUnSeulParentEnCouple(): void
    {
        [$a, $b, $c, $d, $e1, $e2] = array_map(fn($n) => $this->insertPerson($n, 'X'), ['A', 'B', 'C', 'D', 'E1', 'E2']);
        $this->lien($a, $e1, 'parent_enfant');
        $this->lien($b, $e1, 'parent_enfant');
        $this->lien($c, $d, 'conjoint');
        $this->lien($c, $e2, 'parent_enfant'); // D déduit, comme sur le site
        $this->allerRetour();
        $this->assertSame(['A', 'B'], $this->parentsDe('E1'));
        $this->assertSame(['C', 'D'], $this->parentsDe('E2'));
    }

    public function testImportAutreLogiciel(): void
    {
        $this->importer(
            '0 @I1@ INDI', '1 NAME Jean /Martin/', '1 SEX M',
            '1 BIRT', '2 SOUR @S1@', '3 NOTE note de source', '2 PLAC Metz', '2 DATE ABT 1950',
            '1 DEAT', '2 NOTE sans date', '1 OCCU Boulanger', '1 NOTE @N1@',
            '0 @I2@ INDI', '1 NAME Zoé', '1 SEX F',
            '0 @N1@ NOTE Il aimait le pa', '1 CONC in.', '1 CONT Et le vin.',
            '0 @F1@ FAM', '1 HUSB @I1@', '1 WIFE @I2@', '1 CHIL @I99@', '1 MARR', '2 PLAC Nancy', '2 DATE JUN 1972'
        );
        $p = $this->personne('Jean');
        $this->assertSame(['Metz', '1950-01-01', null, 'Boulanger'], [$p['lieu_naiss'], $p['naissance'], $p['deces'], $p['profession']]);
        $this->assertEquals(0, $p['vivant']);
        $this->assertSame("Il aimait le pain.\nEt le vin.\nNaissance (GEDCOM) : ABT 1950", $p['biographie']);
        $this->assertSame('?', $this->personne('Zoé')['nom']);
        $l = $this->db->query('SELECT * FROM liens')->fetchAll();
        $this->assertCount(1, $l);
        $this->assertSame(['1972-06-01', "Nancy\nMariage (GEDCOM) : JUN 1972"], [$l[0]['date_debut'], $l[0]['notes']]);
    }

    public function testEncodages(): void
    {
        $ged = "0 HEAD\r\n0 @I1@ INDI\r\n1 NAME Zoé /Müller/\r\n0 TRLR\r\n";
        foreach ([$ged, "\xEF\xBB\xBF$ged", mb_convert_encoding($ged, 'Windows-1252', 'UTF-8'),
                  "\xFF\xFE" . mb_convert_encoding($ged, 'UTF-16LE', 'UTF-8')] as $c) {
            $this->vider();
            $this->assertSame(1, import_gedcom($c, $this->db));
            $this->assertSame('Müller', $this->personne('Zoé')['nom']);
        }
        $this->expectException(InvalidArgumentException::class);
        import_gedcom("0 HEAD\n1 CHAR ANSEL\n0 @I1@ INDI\n1 NAME Zo\xE2e /M/", $this->db);
    }

    public function testGenerations(): void
    {
        // Le conjoint et les beaux-parents se placent par rapport à la famille, dans n'importe quel ordre
        $this->assertEquals([1 => 0, 2 => 0, 3 => 1, 4 => 1, 5 => 0, 6 => 2, 7 => 0], ged_generations([6, 4, 7, 1, 2, 3, 5],
            [[1, 2, 'conjoint'], [1, 3, 'parent_enfant'], [3, 4, 'fiancailles'], [5, 4, 'parent_enfant'], [4, 6, 'parent_enfant']]));
        $this->importer('0 @I1@ INDI', '1 NAME Fils /M/', '0 @I2@ INDI', '1 NAME Pere /M/', '0 @I3@ INDI', '1 NAME Bru /X/',
            '0 @F1@ FAM', '1 HUSB @I2@', '1 CHIL @I1@', '0 @F2@ FAM', '1 HUSB @I1@', '1 WIFE @I3@');
        foreach (['Pere' => 0, 'Fils' => 1, 'Bru' => 1] as $prenom => $g) $this->assertEquals($g, $this->personne($prenom)['generation'], $prenom);
    }

    public function testFichierSansPersonne(): void
    {
        $this->assertSame(0, import_gedcom('pas un gedcom', $this->db));
    }
}
