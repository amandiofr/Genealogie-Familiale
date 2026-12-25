<?php
require_once __DIR__ . '/../../lib/arbres.php';
use PHPUnit\Framework\TestCase;

/** Calcul des arbres (lib/arbres.php) : quelles racines, quels membres, quels conjoints. */
class ArbresTest extends TestCase
{
    /** @param array $liens [a, b, type] ; l'identifiant du lien est son rang, à partir de 1 */
    private function arbres(array $liens, array $personnes): array
    {
        $lignes = [];
        foreach ($liens as $i => [$a, $b, $type]) $lignes[] = ['id' => $i + 1, 'personne_a' => $a, 'personne_b' => $b, 'type' => $type];
        $res = [];
        foreach (arbres_calculer($lignes, $personnes) as $a) {
            sort($a['membres']); sort($a['conjoints']);
            $res[$a['id']] = [$a['membres'], $a['conjoints']];
        }
        return $res;
    }

    public function testCoupleRacineEtDescendance(): void
    {
        $this->assertSame(['c_1' => [[1, 2, 3, 5], [4]]], $this->arbres(
            [[1, 2, 'conjoint'], [1, 3, 'parent_enfant'], [3, 4, 'conjoint'], [3, 5, 'parent_enfant'], [4, 5, 'parent_enfant']], [1, 2, 3, 4, 5]));
    }

    public function testFianceDUnMembre(): void
    {
        $this->assertSame(['c_1' => [[1, 2, 3], [4]]], $this->arbres(
            [[1, 2, 'conjoint'], [1, 3, 'parent_enfant'], [4, 3, 'fiancailles']], [1, 2, 3, 4]));
    }

    public function testFiancesPuisMaries(): void
    {
        $this->assertSame(['c_2' => [[1, 2], []]], $this->arbres([[1, 2, 'fiancailles'], [2, 1, 'conjoint']], [1, 2]));
    }

    public function testMariageEntreDeuxFamilles(): void
    {
        // 1+2 → 3 ; 4+5 → 6 ; 3 marié à 6 : chacun est conjoint dans l'arbre de l'autre
        $this->assertSame(['c_1' => [[1, 2, 3], [6]], 'c_3' => [[4, 5, 6], [3]]], $this->arbres(
            [[1, 2, 'conjoint'], [1, 3, 'parent_enfant'], [4, 5, 'conjoint'], [4, 6, 'parent_enfant'], [3, 6, 'conjoint']], [1, 2, 3, 4, 5, 6]));
    }

    public function testPersonneSeuleEtHorsArbre(): void
    {
        // 2 est « hors arbre » : absent de la liste des personnes, son lien avec 1 ne crée pas de couple
        $this->assertSame(['p_1' => [[1], []], 'p_3' => [[3], []]], $this->arbres([[1, 2, 'conjoint']], [1, 3]));
        $this->assertSame([], $this->arbres([], []));
    }

    public function testBoucleDeParente(): void
    {
        // Données abîmées : le calcul doit se terminer
        $this->assertSame(['p_1' => [[1, 2, 3], []]], $this->arbres(
            [[1, 2, 'parent_enfant'], [2, 3, 'parent_enfant'], [3, 2, 'parent_enfant']], [1, 2, 3]));
    }
}
