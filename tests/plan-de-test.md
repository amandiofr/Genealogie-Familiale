# Plan de test manuel

Vérifications à faire à la main sur le site (en complément des tests automatiques `composer test` et `npm test`).

## Fiche d'une personne

### Photos : chaque section ouvre ses propres photos

Pré-requis : une personne qui a au moins 2 photos dans **Photos** et au moins 2 photos dans **Apparaît aussi dans**.

1. Ouvrir la fiche de la personne.
2. Cliquer sur une photo de **Apparaît aussi dans**, puis fermer la visionneuse.
3. Cliquer sur une photo de **Photos** (par exemple la 2ᵉ).
4. Utiliser les flèches précédent / suivant de la visionneuse.

Résultat attendu :
- À l'étape 3, la visionneuse affiche la photo cliquée, pas la photo au même rang dans **Apparaît aussi dans**.
- À l'étape 4, les flèches parcourent uniquement les photos de **Photos**.
- Même chose dans l'autre sens : après une photo de **Photos**, une photo de **Apparaît aussi dans** ouvre la bonne image et ses flèches restent dans cette section.
