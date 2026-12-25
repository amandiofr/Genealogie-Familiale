<?php
require_once __DIR__ . '/DbTestCase.php';
require_once __DIR__ . '/../../lib/helpers.php';
require_once __DIR__ . '/../../lib/photos.php';
require_once __DIR__ . '/../../lib/sauvegarde.php';

/** Export et import JSON : un aller-retour doit tout retrouver. */
class SauvegardeTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec('DELETE FROM liens; DELETE FROM photos; DELETE FROM personnes;'); // même si seed.sql est présent
    }

    private function ajouter(string $table, array $ligne): int
    {
        $this->db->prepare("INSERT INTO $table (" . implode(',', array_keys($ligne)) . ') VALUES (' . implode(',', array_fill(0, count($ligne), '?')) . ')')
                 ->execute(array_values($ligne));
        return (int)$this->db->lastInsertId();
    }

    private function photo(string $table, string $fk, int $id, string $nom): int
    {
        return $this->ajouter($table, [$fk => $id, 'chemin' => "uploads/$nom.jpg", 'chemin_thumb' => "uploads/thumbs/$nom.jpg", 'legende' => $nom]);
    }

    private function valeur(string $sql): mixed
    {
        return $this->db->query($sql)->fetchColumn();
    }

    public function testAllerRetour(): void
    {
        $this->insertPerson('Décalage', 'X'); // pour que les numéros changent à l'import
        $a = $this->insertPerson('Ana', "d'Été", ['biographie' => "l1\nl2 \"x\"", 'generation' => 2]);
        $b = $this->insertPerson('Beto', 'Y', ['hors_arbre' => 1, 'vivant' => 0]);
        $this->ajouter('liens', ['personne_a' => $a, 'personne_b' => $b, 'type' => 'conjoint', 'notes' => 'église']);
        $this->photo('photos', 'personne_id', $a, 'a1');
        $a2 = $this->photo('photos', 'personne_id', $a, 'a2');
        $this->db->exec("UPDATE personnes SET photo_id=$a2 WHERE id=$a");
        $ev = $this->ajouter('evenements', ['titre' => 'Bal', 'type' => 'autre']);
        $this->ajouter('evenement_personnes', ['evenement_id' => $ev, 'personne_id' => $b, 'role' => 'danseur']);
        $pe = $this->photo('evenement_photos', 'evenement_id', $ev, 'e1');
        $this->ajouter('photo_tags', ['photo_source' => 'evenement', 'photo_id' => $pe, 'personne_id' => $a, 'x' => .1, 'y' => .2, 'w' => .3, 'h' => .4]);
        $an = $this->ajouter('anecdotes', ['titre' => 'T', 'contenu' => 'C']);
        $this->ajouter('reactions', ['source' => 'anecdote', 'source_id' => $an, 'display_name' => 'Ana', 'emoji' => '❤️']);
        $this->ajouter('autos', ['marque' => 'Fiat', 'personne_id' => $a]);

        $json = sauvegarde_json($this->db);
        foreach (array_reverse(array_keys(SAUVEGARDE_TABLES)) as $t) $this->db->exec("DELETE FROM $t");
        $this->insertPerson('Déjà', 'Là');
        $this->assertSame(3, import_json(json_decode($json, true), $this->db));

        $ana = $this->db->query("SELECT * FROM personnes WHERE prenom='Ana'")->fetch();
        $this->assertSame(["d'Été", "l1\nl2 \"x\"", 2], [$ana['nom'], $ana['biographie'], (int)$ana['generation']]);
        $this->assertSame('a2', $this->valeur("SELECT legende FROM photos WHERE id={$ana['photo_id']}"));
        $beto = $this->db->query("SELECT * FROM personnes WHERE prenom='Beto'")->fetch();
        $this->assertSame([1, 0], [(int)$beto['hors_arbre'], (int)$beto['vivant']]);
        $this->assertSame('église', $this->valeur("SELECT notes FROM liens WHERE personne_a={$ana['id']} AND personne_b={$beto['id']}"));
        $this->assertSame('danseur', $this->valeur("SELECT role FROM evenement_personnes WHERE personne_id={$beto['id']}"));
        $this->assertSame('e1', $this->valeur("SELECT p.legende FROM photo_tags t JOIN evenement_photos p ON p.id=t.photo_id WHERE t.personne_id={$ana['id']}"));
        $this->assertSame('T', $this->valeur("SELECT a.titre FROM reactions r JOIN anecdotes a ON a.id=r.source_id WHERE r.source='anecdote'"));
        $this->assertSame((int)$ana['id'], (int)$this->valeur("SELECT personne_id FROM autos WHERE marque='Fiat'"));
    }

    public function testCheminPiegeOuFicheAbsente(): void
    {
        $n = import_json([
            'personnes' => [['id' => 1, 'prenom' => 'A', 'nom' => 'B']],
            'liens'     => [['id' => 1, 'personne_a' => 1, 'personne_b' => 99, 'type' => 'conjoint']],
            'photos'    => [['id' => 1, 'personne_id' => 1, 'chemin' => '../config.php'], ['id' => 2, 'personne_id' => 1, 'chemin' => 'uploads/ok.jpg']],
        ], $this->db);
        $this->assertSame(1, $n);
        $this->assertSame(0, (int)$this->valeur('SELECT COUNT(*) FROM liens'));
        $this->assertSame(['uploads/ok.jpg'], $this->db->query('SELECT chemin FROM photos')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testImportRefuseNEcritRien(): void
    {
        try {
            import_json(['personnes' => [['id' => 1, 'prenom' => 'A', 'nom' => 'B'], ['id' => 2, 'prenom' => null, 'nom' => 'B']]], $this->db);
            $this->fail('import accepté');
        } catch (PDOException) {}
        $this->assertSame(0, (int)$this->valeur('SELECT COUNT(*) FROM personnes'));
    }

    /** Une colonne ajoutée à install.php doit l'être aussi au schéma des tests, et à la sauvegarde ou à la liste ci-dessous. */
    public function testMemesColonnesQueLInstallation(): void
    {
        $src = str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../../install.php'));
        preg_match_all('/=> "\nCREATE TABLE IF NOT EXISTS (\w+) \((.*?)\n\) ENGINE/s', $src, $m, PREG_SET_ORDER);
        $base = [];
        foreach ($m as [, $table, $corps]) {
            preg_match_all('/^\s+([a-z]\w*)\s/m', $corps, $cols);
            $base[$table] = $cols[1];
        }
        preg_match_all('/ALTER TABLE (\w+) ADD COLUMN (\w+)/', $src, $m, PREG_SET_ORDER);
        foreach ($m as [, $table, $col]) if (!in_array($col, $base[$table], true)) $base[$table][] = $col;

        $tables = $this->db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertEqualsCanonicalizing(array_keys($base), $tables);
        foreach ($base as $table => $cols) {
            $this->assertEqualsCanonicalizing($cols, array_column($this->db->query("PRAGMA table_info($table)")->fetchAll(), 'name'), $table);
            if (isset(SAUVEGARDE_TABLES[$table])) $this->assertSame([], array_values(array_diff($cols, SAUVEGARDE_TABLES[$table], ['created_at', 'updated_at'])), "non sauvegardé : $table");
        }
        $sansSauvegarde = ['utilisateurs', 'remember_tokens', 'notification_emails', 'notification_email_arbres', 'notification_state', 'modification_log', 'access_log', 'arbre_utilisateurs', 'lieux_geocodes'];
        $this->assertEqualsCanonicalizing($sansSauvegarde, array_values(array_diff(array_keys($base), array_keys(SAUVEGARDE_TABLES))));
    }
}
