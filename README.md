# 🌿 Généalogie Familiale

Une application web familiale auto-hébergée pour garder vivante la mémoire de votre famille — bien au-delà d'un simple arbre généalogique.

## L'idée

Dans chaque famille, il y a des histoires qui risquent de se perdre — le prénom d'un arrière-grand-père, le village d'où on est partis, la recette que seule mamie savait faire, la photo jaunie d'un mariage d'avant-guerre.

<p>
<img src="images/demo/tree.png" width="420" alt="Arbre généalogique">
<img src="images/demo/profile.png" width="300" alt="Fiche d'une personne">
</p>
<p>
<img src="images/demo/map.png" width="420" alt="Carte de la famille">
<img src="images/demo/timeline.png" width="185" alt="Frise chronologique">
</p>
<p>
<img src="images/demo/anecdotes.png" width="420" alt="Anecdotes">
<img src="images/demo/export.png" width="245" alt="Export des données, ici en grec">
</p>

*Une famille de démonstration : l'arbre, la fiche d'une personne, la carte, la frise chronologique, les anecdotes et l'export (ici en grec).*

Cette application est un espace privé où toute la famille peut se retrouver pour explorer l'arbre généalogique, lire des anecdotes, feuilleter des albums photos, découvrir les lieux sur une carte, et ajouter ses propres souvenirs. Les plus jeunes peuvent y découvrir ceux qu'ils n'ont pas connus ; les plus anciens peuvent y déposer ce qu'ils savent avant que ça se perde.

Chacun lit dans sa langue : les menus existent en 9 langues, et les textes (anecdotes, événements, recettes, biographies…) sont traduits automatiquement dans la langue du lecteur. Une case **Traduire** permet de revenir au texte d'origine.

Chacun contribue à son rythme. Quand quelqu'un ajoute quelque chose de nouveau, les autres membres reçoivent un e-mail. Vos données restent sur votre propre serveur, accessibles uniquement aux personnes que vous invitez.

---

Ce qu'il faut : un hébergement web avec PHP et MySQL. Un hébergement gratuit suffit, et le guide ci-dessous explique tout pas à pas.

Si ce projet vous est utile, vous pouvez [offrir un café ☕](https://ko-fi.com/amandiofr) — c'est entièrement facultatif.

---

## 1. Télécharger les fichiers

1. Sur la page GitHub du projet ([cliquez ici](https://github.com/amandiofr/Genealogie-Familiale)), cliquez sur le bouton vert **Code**
2. Choisissez **Download ZIP**
3. Décompressez l'archive sur votre PC

---

## 2. Créer un hébergement gratuit (InfinityFree)

> Si vous avez déjà un hébergement mutualisé (OVH, cPanel…), passez directement à l'étape 3.

### Étape 1 — Créer un compte InfinityFree

1. Rendez-vous sur [infinityfree.com](https://infinityfree.com)
2. Cliquez sur **Sign Up** et créez un compte gratuit
3. Vérifiez votre adresse e-mail pour activer le compte

### Étape 2 — Créer un compte d'hébergement

1. Connectez-vous, puis cliquez sur **Create Account**
2. Choisissez un sous-domaine gratuit (ex : `mafamille.infinityfreeapp.com`) ou entrez votre propre domaine si vous en avez un
3. Cliquez sur **Create** — patientez quelques secondes

### Étape 3 — Créer la base de données MySQL

1. Depuis le tableau de bord, cliquez sur **Control Panel** à côté de votre hébergement
2. Cherchez **MySQL Databases** (ou "Bases de données MySQL") et cliquez dessus
3. Remplissez le formulaire :
   - **Database name** : un nom court, ex `familia`
   - **Username** : un identifiant, ex `familia_user`
   - **Password** : un mot de passe fort
4. Cliquez sur **Create Database**
5. Une fois créée, notez les informations affichées : **host**, **database name**, **username**, **password** — vous en aurez besoin à l'étape 4

---

## 3. Prérequis

Tout hébergeur mutualisé avec :
- **PHP 8.0+**
- **MySQL 5.7+** (ou MariaDB 10.3+)
- **mod_rewrite** Apache activé
- Accès **FTP** (FileZilla ou équivalent)

> Hébergeurs testés : **OVH**, **InfinityFree**, et tout hébergement mutualisé cPanel standard.

---

## 4. Configuration

Un fichier `config.example.php` est fourni comme modèle. Copiez-le en `config.php` et renseignez vos identifiants :

```bash
cp config.example.php config.php
```

> ⚠️ `config.php` est listé dans `.gitignore` et ne sera jamais commité. `config.example.php`, lui, est commité — il sert de référence sans contenir de vrais identifiants.

Renseignez vos identifiants MySQL dans `config.php` :

```php
define('DB_HOST', 'localhost');          // voir ci-dessous selon l'hébergeur
define('DB_NAME', 'votre_base');
define('DB_USER', 'votre_utilisateur');
define('DB_PASS', 'votre_mot_de_passe');
```

### Valeur de DB_HOST selon l'hébergeur

| Hébergeur | DB_HOST typique |
|-----------|----------------|
| **OVH mutualisé** | `mysqlXX-XX.perso.ovh.net` (dans Espace client → Bases de données) |
| **InfinityFree** | `sql.infinityfree.com` (dans le panneau de contrôle → MySQL Databases) |
| **Hébergement cPanel standard** | `localhost` (le plus souvent) |

> ⚠️ `config.php` ne doit **jamais** être commité dans git. Ajoutez-le à `.gitignore`.

### Clé Google API (optionnel)

La clé Google est utilisée pour deux fonctionnalités optionnelles : la **traduction automatique** du contenu et la **carte géographique** des lieux de naissance et décès. Le site fonctionne sans, mais ces fonctionnalités seront désactivées.

**Étape 1 — Créer un compte Google Cloud**

Rendez-vous sur [console.cloud.google.com](https://console.cloud.google.com) et connectez-vous avec un compte Google. Si c'est la première fois, acceptez les conditions d'utilisation.

> Google offre 300 $ de crédits gratuits à la création du compte, ce qui couvre largement un usage familial pendant longtemps. Une carte bancaire est demandée pour vérification, mais elle ne sera pas débitée tant que vous ne dépassez pas le quota gratuit.

**Étape 2 — Créer un projet**

1. Cliquez sur le menu déroulant en haut à gauche (à côté du logo Google Cloud)
2. Cliquez sur **Nouveau projet**
3. Donnez-lui un nom (ex : `Genealogie Familiale`) et cliquez sur **Créer**

**Étape 3 — Activer les APIs nécessaires**

Dans le menu de gauche, allez dans **APIs et services → Bibliothèque**, puis activez ces trois APIs :

- **Cloud Translation API** (pour la traduction automatique)
- **Maps JavaScript API** (pour afficher la carte)
- **Geocoding API** (pour localiser les villes sur la carte)

Pour chacune : cherchez son nom dans la bibliothèque, cliquez dessus, puis cliquez sur **Activer**.

**Étape 4 — Créer une clé API**

1. Allez dans **APIs et services → Identifiants**
2. Cliquez sur **+ Créer des identifiants → Clé API**
3. Copiez la clé générée (elle ressemble à `AIzaSyB...`)

**Étape 5 — Restreindre la clé (recommandé)**

Pour limiter ce que quelqu'un pourrait faire avec votre clé à vos frais, cliquez sur **Modifier la clé** :

1. Dans **Restrictions relatives aux API**, choisissez **Restreindre la clé** et cochez seulement les trois APIs activées à l'étape 3
2. Laissez **Restrictions relatives aux applications** sur **Aucune** : avec une restriction par référent HTTP (site web), la traduction et la recherche des villes ne marcheraient plus, car c'est votre serveur qui les demande, pas le navigateur

Vous pouvez aussi fixer un nombre maximal de requêtes par jour : **APIs et services → (nom de l'API) → Quotas**.

**Étape 6 — Ajouter la clé dans `config.php`**

```php
define('GOOGLE_API_KEY', 'AIzaSyB...');
```

---

## 5. Upload via FTP

Connectez-vous avec FileZilla (ou votre client FTP préféré) et uploadez tous les fichiers dans le dossier public de votre hébergeur (`www/`, `public_html/`, ou `htdocs/` selon l'hébergeur) :

```
public_html/
├── api/
│   ├── access_log.php
│   ├── admin.php
│   ├── anecdotes.php
│   ├── arbres.php
│   ├── auth.php
│   ├── autos.php
│   ├── dev.php
│   ├── evenements.php
│   ├── export.php       ← gère aussi l'import GEDCOM/JSON
│   ├── liens.php
│   ├── lieux.php
│   ├── maps_key.php
│   ├── news.php
│   ├── notifications.php
│   ├── notify_cron.php
│   ├── personnes.php
│   ├── photo_tags.php
│   ├── reactions.php
│   ├── recettes.php
│   ├── tagged_photo.php
│   ├── translate.php
│   ├── tresors.php
│   └── utilisateurs.php
├── css/
│   └── style.css
├── images/
│   └── eglise.svg       ← icône des mariages (images/demo/ ne sert qu'à cette page)
├── js/
│   ├── legacy/          ← copie des fichiers js/ pour les vieux iPad et iPhone (iOS 13 et avant)
│   ├── admin.js
│   ├── arbre.js
│   ├── autos.js
│   ├── carte.js
│   ├── events.js
│   ├── i18n.js
│   ├── init.js
│   ├── list.js
│   ├── news.js
│   ├── reactions.js
│   ├── recettes.js
│   ├── timeline.js
│   ├── translate.js
│   ├── tresors.js
│   └── utils.js
├── lib/                 ← requis par les fichiers de api/, ne rien oublier
│   ├── arbres.php       ← calcul des arbres de la famille
│   ├── gedcom.php       ← export et import GEDCOM
│   ├── helpers.php      ← connexion, base de données, fonctions communes
│   ├── livre.php        ← livre de famille à imprimer
│   ├── livre_i18n.php   ← textes du livre dans les 9 langues
│   ├── photos.php       ← envoi et suppression des photos
│   └── sauvegarde.php   ← export et import JSON, export CSV
├── uploads/
│   ├── thumbs/          ← créer ce dossier vide
│   └── .htaccess
├── .htaccess
├── config.php
├── familia.png
├── index.php
├── install.php
└── login.html
```

> ⚠️ Vérifiez que **`uploads/`** et **`uploads/thumbs/`** ont les permissions **755** (clic droit → Permissions dans FileZilla).

### Note InfinityFree

Sur InfinityFree, le dossier public s'appelle `htdocs/`. Vérifiez que `.htaccess` est bien uploadé (les fichiers commençant par `.` sont parfois masqués dans FileZilla — activez "Afficher les fichiers cachés").

---

## 6. Installation de la base de données

Ouvrez dans votre navigateur :

```
https://votre-domaine.fr/install.php
```

Vous devriez voir :
- ✓ Toutes les tables créées
- ✓ Compte admin créé

**⚠️ Supprimez ensuite `install.php` via FTP** — il ne doit pas rester accessible !

> En cas de mise à jour, relancez `install.php` — il est idempotent et applique les migrations sans perte de données.

---

## 7. Première connexion

Accédez à `https://votre-domaine.fr/`

| Email | Mot de passe |
|-------|-------------|
| `admin@famille.local` | `admin1234` |

**Changez immédiatement le mot de passe** : menu Admin → Mot de passe.

---

## 8. Fonctionnalités

| Section | Description |
|---------|-------------|
| **Arbre** | Visualisation par génération, clic → fiche complète |
| **Événements** | Mariages, voyages, réunions, etc. avec photos et participants |
| **Carte** | Localisation géographique des lieux de naissance et décès |
| **Membres** | Liste searchable, filtres, fiches avec photos et liens familiaux |
| **Anecdotes** | Histoires familiales libres, avec photos et personnes mentionnées |
| **Trésors** | Documents, objets et souvenirs de famille |
| **Recettes** | Recettes familiales transmises de génération en génération |
| **Autos** | Véhicules de la famille |
| **Timeline** | Chronologie de tous les événements |

### Rôles utilisateurs

| Rôle | Consultation | Ajout/Modification | Administration |
|------|----|----|----|
| **Lecteur** | ✅ | ❌ | ❌ |
| **Éditeur** | ✅ | ✅ | ❌ |
| **Admin** | ✅ | ✅ | ✅ |

### Langues disponibles

Français · Português · English · Deutsch · فارسی · Kreyòl ayisyen · Español · Italiano · Ελληνικά

Les menus sont traduits dans ces 9 langues. Le contenu écrit par la famille (anecdotes, événements, recettes, biographies, professions, trésors) est traduit automatiquement par Google Translate dans la langue choisie, si la clé Google est configurée (voir plus haut : [cliquez ici](#clé-google-api-optionnel)).

- La case **Traduire**, en haut de la page, active ou coupe la traduction automatique.
- Le texte écrit **entre guillemets** n'est jamais traduit : pratique pour un surnom, une citation ou un nom de lieu.
- Les traductions sont gardées en mémoire dans le navigateur, pour ne pas les redemander à chaque visite.

---

## 9. Import / Export

### Export
- **GEDCOM 5.5.1** : compatible Ancestry, MyHeritage, Geneanet, Heredis…
- **JSON** : tout le contenu écrit par la famille (personnes, liens, événements, anecdotes, trésors, recettes, voitures, réactions, personnes nommées sur les photos). Les fichiers des photos n'y sont pas : gardez aussi le dossier `uploads/`. Les comptes et les réglages n'y sont pas non plus.
- **CSV** : les mêmes tables, un fichier chacune, pour Excel/Google Sheets

### Import
- **GEDCOM** : depuis n'importe quel logiciel de généalogie
- **JSON** : depuis un export précédent. Remettez aussi le dossier `uploads/`, sinon les photos manquent

Un import **ajoute** toujours des fiches, il ne remplace rien : importer deux fois le même fichier crée des doublons.

---

## 10. Sauvegardes recommandées

1. **Base MySQL** : depuis votre panneau d'hébergeur (phpMyAdmin → Export)  
   *ou* utilisez l'export JSON depuis l'application (Admin → Export JSON), sans les comptes ni les réglages

2. **Photos** : téléchargez périodiquement le dossier `uploads/` via FTP. C'est indispensable, aucun export ne contient les photos

---

## 11. Sécurité

- `config.php` est bloqué en accès direct (`.htaccess`)
- Le dossier `uploads/` est protégé contre l'exécution de scripts PHP
- Un appareil reste connecté 1 an après sa dernière visite (modifiable : `REMEMBER_DUREE` dans `lib/helpers.php`)
- Changer un mot de passe ou révoquer un lien magique déconnecte les autres appareils du compte
- Le journal des consultations garde les adresses IP sans limite de durée : à vider de temps en temps dans phpMyAdmin (table `access_log`) si vous ne voulez pas les conserver
- Les mots de passe ont au moins 8 caractères et sont hashés avec `bcrypt`
- Ne commitez jamais `config.php` dans git

---

## 12. Dépannage fréquent

| Problème | Solution |
|----------|---------|
| Page blanche | Vérifiez que PHP 8.0+ est activé dans votre panneau d'hébergeur |
| "Connexion impossible" | Vérifiez `DB_HOST` — rarement `localhost` chez OVH, souvent `localhost` ailleurs |
| Photos ne s'affichent pas | Vérifiez les permissions du dossier `uploads/` (755) |
| `.htaccess` ignoré | `mod_rewrite` doit être activé — contactez votre hébergeur si besoin |
| Erreur 500 | Consultez les logs d'erreurs dans cPanel ou phpMyAdmin |
| Pages introuvables (404) | Vérifiez que `.htaccess` est bien sur le serveur, à côté de `index.php` |

### Note InfinityFree

InfinityFree bloque certaines requêtes PHP qui s'exécutent trop longtemps. Si l'import GEDCOM échoue, découpez le fichier en lots plus petits.

---

## Licence

GNU GPL v3 : vous pouvez utiliser, modifier et partager librement ce logiciel, à condition que ce que vous
partagez reste libre et ouvert, sous la même licence. Texte complet : [cliquez ici](LICENSE).
