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

## Vieux navigateurs

### Safari avant la version 14 : le site fonctionne avec les scripts de `js/legacy/`

Pré-requis : un vieil iPad ou iPhone (par exemple iPad Air 1 en iOS 12), et un navigateur récent pour comparer. Avant de déployer une modification de `js/`, lancer `npm run legacy` puis `npm run test:run`, et déployer aussi `js/legacy/`.

1. Sur le vieil appareil, se connecter puis recharger la page.
2. Changer d'arbre dans la liste en haut de la page.
3. Ouvrir chaque vue du menu : **Événements**, puis celles de **Plus** (**Personnes** en premier, **News** ensuite).
4. Ouvrir la fiche d'une personne, puis une de ses photos en plein écran.
5. Sur le navigateur récent, afficher le code source de la page.

Résultat attendu :
- À l'étape 1, l'arbre s'affiche (il restait vide quand les scripts n'étaient pas compatibles).
- À l'étape 2, l'arbre choisi remplace le précédent.
- À l'étape 3, chaque vue affiche son contenu, sans bandeau d'erreur. Le menu **Carte** n'apparaît pas, et ajouter `#carte` à l'adresse laisse sur l'arbre.
- À l'étape 4, la fiche est centrée sur un fond assombri qui couvre tout l'écran, et la photo s'affiche en plein écran.
- À l'étape 5, les scripts viennent de `js/`, pas de `js/legacy/`, et le menu **Carte** est présent.

Limites connues :
- Pas de **Carte** : elle restait vide sur l'iPad en iOS 12, Google Maps ne prenant plus en charge un Safari aussi ancien. Le menu y est donc masqué.
- Identifier une personne sur une photo ne fonctionne probablement pas avant iOS 13.
