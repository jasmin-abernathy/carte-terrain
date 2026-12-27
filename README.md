# Carte Terrain

[English documentation](README.en.md)

Application cartographique privée et auto-hébergée, configurable pour un territoire : carte vectorielle, inventaire de points, sélection de voies, suivi de passages et d'interventions, comptes et droits, messagerie interne et PWA. PHP et SQLite, sans base de données externe. Aucun inventaire ni compte préinstallé.

## Langue

Le site et l’APK sont disponibles en français et en anglais. Le site détecte la langue du navigateur, puis mémorise le choix FR / EN sur chaque instance. Android utilise la langue du système ou la langue de l’application dans les réglages Android compatibles. Les noms, notes, messages et données personnalisées ne sont pas traduits automatiquement. Les services cartographiques restent configurables par instance.

## 1. Prérequis

- PHP **8.2 ou ultérieur**, extensions PDO et pdo_sqlite, et mbstring si utilisée par votre installation PHP.
- Serveur web Apache, Nginx ou hébergement mutualisé avec HTTPS.
- Un répertoire privé hors racine documentaire, accessible au processus PHP.
- Git (ou archive ZIP du dépôt), terminal Bash pour l'initialisation du compte.

## 2. Déploiement

```bash
git clone https://github.com/jasmin-abernathy/carte-terrain.git
cd carte-terrain
```

Définir la **racine documentaire du domaine sur `carte-terrain/public`**, jamais sur la racine du dépôt. Le dossier `private` contient les secrets, la base SQLite et les sessions. Il ne doit pas être servi par HTTP. Activer HTTPS et PHP 8.2+ dans l'hébergeur.

Sur cPanel/o2switch : ajouter un domaine ou sous-domaine et choisir le chemin `.../carte-terrain/public`, puis activer AutoSSL. Avec Apache, pointer `DocumentRoot` sur ce chemin. Avec Nginx, pointer `root` sur ce chemin et configurer PHP-FPM selon votre serveur. Ne pas donner de droits d'écriture trop larges au dossier public.

## 3. Créer le premier compte admin

Depuis la racine du projet, en terminal Bash :

```bash
read -rsp 'Mot de passe administrateur (12 à 72 octets) : ' CARTO_PWD
echo
printf '%s\n' "$CARTO_PWD" | php private/init-admin.php
unset CARTO_PWD
```

Le script crée exclusivement `private/config.php` avec un hachage du mot de passe et un secret aléatoire. Il refuse d'écraser une installation existante. Ne jamais commiter ce fichier. Si PHP s'exécute sous le compte propriétaire, le mode 600 est adapté ; sinon configurer les droits du propriétaire/groupe pour que PHP puisse le lire et créer la base et les sessions sans rendre ces fichiers publics.

Ouvrir le domaine en HTTPS et se connecter avec **admin** et le mot de passe choisi. La base SQLite est créée lors de la première visite configurée. Dans Admin, ajouter les comptes nominatifs ou générer les invitations, créer les préréglages de rôles et ajuster les droits individuels. Le compte `admin` initial est réservé à la configuration serveur. Les invitations expirent après 24 h. En cas de perte du mot de passe, sauvegarder la configuration et remplacer son hachage par un nouveau hachage PHP généré localement, sans modifier le secret inutilement.

## 4. Choisir la carte et le territoire

Modifier **`public/assets/map-config.json`**. Ce fichier est public : ne jamais y mettre de secret ni de clé d'API privée.

| Clé | Utilisation |
| --- | --- |
| `title` | titre du site |
| `center` | centre initial [longitude, latitude] |
| `bounds` | rectangle de navigation [[ouest, sud], [est, nord]] ; également vérifié par le serveur |
| `zoom`, `min_zoom`, `max_zoom` | zoom initial et limites |
| `economy_max_zoom` | plafond du mode Éco |
| `styles.light`, `styles.dark` | URL HTTPS d'un style MapLibre JSON (ou fichier local sous assets/) |
| `allowed_origins` | origines HTTPS autorisées par la CSP : styles, tuiles, sprites, glyphes, géocodage |
| `tile_origins` | origines des ressources cartographiques autorisées pour le cache hors ligne |
| `communes` | liste des communes proposées dans les formulaires |
| `epci` | code EPCI français de 9 chiffres, ou chaîne vide pour désactiver les limites EPCI |
| `geocode_search`, `geocode_reverse`, `communes_url` | services compatibles avec les formats IGN et Geo API utilisés par l'appelant |
| `inventory_attribution` | crédit du fichier d'inventaire local |

Les valeurs initiales montrent un territoire d'exemple autour de Paris, sans données locales. Remplacer centre, bornes, zoom et communes avant utilisation. Les coordonnées sont dans l'ordre longitude puis latitude, en WGS84. Choisir un fond MapLibre compatible : par défaut OpenFreeMap fournit les styles positron et dark. Pour un fournisseur différent, ajouter les origines de ses ressources à `allowed_origins`, en respectant ses conditions d'utilisation et crédits. Les URLs relatives internes au style doivent être résolues en URLs absolues ou adaptées à l'hébergement. La sélection des voies utilise une source vectorielle OpenMapTiles `transportation_name` ; un fond raster ou un schéma différent n'offre pas cette sélection sans adaptateur.

Le fichier `public/manifest.webmanifest` permet aussi de personnaliser le nom de la PWA et ses icônes. Les fichiers cartographiques sont chargés à la demande : aucun téléchargement massif. Le cache hors ligne est opt-in et limité, il ne prend pas en charge les données privées. Les services de recherche par défaut couvrent la France ; hors de France il faut un adaptateur compatible et désactiver l'EPCI.

## 5. Ajouter un inventaire de points

Le fichier `public/assets/panneaux.geojson` est une FeatureCollection vide. Ajouter des features Point avec un identifiant unique, adresse, commune, précision et source HTTPS. Exemple fictif : voir [docs/inventaire.md](docs/inventaire.md). Les données publiques de l'inventaire sont distinctes des données privées enregistrées dans SQLite. Ne pas ajouter de données personnelles à ce fichier public.

La sélection de voies permet de récupérer les tronçons visibles raccordés. Ce n'est pas une garantie d'exhaustivité du tracé d'une rue. Les modules gardent les identifiants internes du projet d'origine pour la compatibilité des données ; les libellés de l'interface sont génériques.

## Messagerie sécurisée

Le menu Messages ouvre la messagerie. Dans l’application Android 1.3 ou ultérieure, le moteur est intégré : un administrateur crée l’espace depuis Admin, et les comptes autorisés le rejoignent depuis Messages. Le site web ne contient pas le moteur. Aucun nouveau message, clé privée ou pièce jointe de conversation n’est envoyé au serveur.

1. Dans l’application, un administrateur ouvre **Admin**, puis **Créer l’espace messagerie**.
2. Les autres comptes autorisés ouvrent **Messages**. L’adhésion et les codes de sécurité se vérifient dans l’application.
3. Pour exclure un compte, retire aussi son accès dans l’application. Le site ne peut pas révoquer une adhésion déjà acceptée.

Les anciens messages sont migrés en lecture seule vers une archive AES-256-GCM chiffrée au repos, à partir du secret de configuration de l’instance. **Ce n’est pas du chiffrement de bout en bout** : le serveur peut toujours déchiffrer cet historique. Conserver le secret de configuration séparément des sauvegardes SQLite ; les anciennes copies, journaux et exports ne sont pas chiffrés rétroactivement. Les archives personnelles contiennent les messages anciens sous forme chiffrée, lisible par l’instance possédant le secret. Les anciens brouillons restent sur l’appareil, sans envoi automatique. Les nouvelles conversations ne figurent pas dans les sauvegardes.

L’application Android 1.3 ou ultérieure intègre le moteur de messagerie chiffrée. Le site web ne l’incorpore pas et ne lance pas un client séparé : il donne seulement l’accès aux comptes autorisés. Le moteur intégré est une adaptation du logiciel libre [SimpleX Chat](https://github.com/simplex-chat/simplex-chat), conservée sous sa licence d’origine ; cette mention est une attribution, pas le nom du produit. Aucune implémentation cryptographique de ce protocole n’est réécrite ici.

## 7. Sauvegardes et mises à jour

Dans l’interface, **Outils → Réglages → Sauvegardes locales**, chaque compte peut confirmer son mot de passe et télécharger sa sauvegarde personnelle SQLite. Elle contient exclusivement ses contributions dans les fonctions autorisées, et ne peut pas remplacer la base collective (aucune réimportation individuelle automatique). Le compte administrateur initial dispose aussi d’une sauvegarde complète. Ces fichiers non chiffrés doivent être conservés dans un emplacement protégé. L’APK actuelle accepte les fichiers jusqu’à 16 Mio ; au-delà, utiliser le navigateur. Les commandes ci-dessous restent disponibles pour la maintenance et la restauration complète. Conserver séparément et de manière sécurisée `private/config.php`. Les brouillons hors connexion et le cache cartographique ne font pas partie de cette sauvegarde.

```bash
mkdir -p "$HOME/sauvegardes"
chmod 700 "$HOME/sauvegardes"
php private/backup.php backup "$HOME/sauvegardes/carte-terrain-$(date +%F).sqlite"
```

La restauration nécessite l'arrêt des connexions PHP et le mode maintenance :

```bash
php private/backup.php restore "$HOME/sauvegardes/carte-terrain-DATE.sqlite" --maintenance
```

Vider les sessions lorsque le site est arrêté, après restauration. Conserver séparément et de manière sécurisée le fichier de configuration. Pour une mise à jour, sauvegarder la base et les réglages, puis récupérer les commits et examiner les éventuels conflits sur le fichier de carte personnalisé. Ne pas écraser la base.

## 8. Vérifier l'installation

```bash
find private public tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/smoke.php
find public -name '*.js' -print0 | xargs -0 -n1 node --check
node tests/panels-check.js
```

Vérifier ensuite depuis le navigateur HTTPS : connexion admin, création d'un compte normal, ouverture de la carte, sélection d'une voie, messagerie, recherche et changement de thème.

Sources et crédits : [MapLibre](https://maplibre.org/), [OpenFreeMap](https://openfreemap.org/), [OpenStreetMap](https://www.openstreetmap.org/copyright), [IGN](https://www.data.gouv.fr/dataservices/api-geoplateforme-geocodage), [Geo API](https://geo.api.gouv.fr/). Le dépôt ne contient pas de licence explicite de réutilisation : la visibilité publique ne constitue pas à elle seule une licence open source.


## Application Android (version publiée 1.3.0)

- [Télécharger l’APK](https://github.com/jasmin-abernathy/carte-terrain/releases) (Android 8.0+).
- Ouvrir votre instance HTTPS dans le navigateur, cliquer sur **Application Android**, puis copier le code CT1. Dans l’application, coller le code ou saisir directement l’adresse HTTPS. Vérifier le serveur affiché, confirmer et se connecter avec son compte habituel.
- Le code ne contient que l’URL, jamais d’identifiant, de mot de passe, de token ni de session. Il ne permet pas de se connecter sans compte. L’application ouvre le site privé dans une WebView, sans backend supplémentaire. Elle réutilise donc directement les fonctionnalités et droits de l’instance.
- Le retour système Android permet de revenir dans l’historique puis, à la racine, de retrouver l’écran de connexion et de changer de serveur (les cookies et données WebView sont alors effacés). Les liens externes volontaires s’ouvrent dans le navigateur ; aucun certificat TLS invalide n’est accepté. La géolocalisation est soumise à l’autorisation Android.
- L’APK de distribution est signé avec une clé dédiée et stable (RSA 3072), sans publication Google Play. Les anciennes préversions de débogage nécessitent une réinstallation unique ; les prochaines versions signées avec le même certificat pourront être installées par-dessus. Empreinte SHA-256 du certificat : `52adf16429a38028d47aae1dcf43de6ad1c43b74133c4f75846fb8be283a593b`. La signature est effectuée hors ligne : aucune clé privée ni aucun mot de passe n’est enregistré dans GitHub. Le workflow vérifie le certificat et refuse les APK de débogage avant publication.
- Compiler soi-même : JDK 17, Android SDK 35, Gradle 8.9, puis `gradle -p android assembleDebug`. L’APK de test se trouve dans `android/app/build/outputs/apk/debug/app-debug.apk`. Pour la distribution, compiler avec `gradle -p android assembleRelease`, signer l’APK non signé avec la clé privée hors ligne à l’aide d’`apksigner`, vérifier l’empreinte, puis déposer uniquement l’APK signé dans `android/releases/carte-terrain-VERSION.apk`. Le workflow publie cette version sur GitHub Releases. Conserver la clé et son mot de passe en lieu sûr.

## Personnaliser le favicon et les icônes de l'instance

Le favicon par défaut est l'icône de carte World Map (Twemoji), identique à celle de l'instance Metz. Il n'est pas nécessaire de modifier le PHP pour remplacer l'image par une autre de mêmes dimensions.

1. Prépare une image PNG carrée (72 × 72 px recommandé) et remplace `public/assets/favicon-map.png` en conservant ce nom.
2. Si tu changes le nom, le format ou les dimensions, adapte les balises `rel="icon"` dans `public/index.php`, `private/inventaire.php` et `public/offline.html` (attributs `href`, `type` et `sizes`). Adapte aussi le chemin du fichier dans la liste `SHELL` de `public/sw.js`.
3. Facultatif : pour personnaliser aussi l'icône de la PWA installée sur le téléphone, remplace `public/assets/icon-192.png` (192 × 192 px) et `public/assets/icon-512.png` (512 × 512 px), ou adapte les entrées `icons` de `public/manifest.webmanifest`. Le favicon du navigateur et l'icône de l'APK Android sont indépendants.
4. Si l'image est mise en cache, incrémente le numéro de `SHELLCACHE` dans `public/sw.js`, recharge le site et, si nécessaire, vide le cache du navigateur. Une PWA déjà installée peut devoir être réinstallée pour actualiser son icône.
5. Conserve les crédits et la licence de l'image utilisée dans `public/assets/favicon-credit.txt` et adapte le crédit ci-dessous lorsque tu changes d'image. Utilise une image que tu as le droit de diffuser.

## Crédit du favicon

Favicon : World Map (U+1F5FA), Twemoji, © Twitter, Inc. et contributeurs. PNG original non modifié. Licence CC BY 4.0 : https://creativecommons.org/licenses/by/4.0/. Source : https://github.com/twitter/twemoji/blob/master/assets/72x72/1f5fa.png.


## Espace outils / Tools workspace

Depuis la navigation, Outils ouvre les onglets Carnet terrain (observations, photos, favoris, zones et étiquettes), Matériel (stocks et mouvements), Bilans (CSV et impression), Documents, Discussions et Hors connexion (brouillon local manuel). L’administrateur active les modules et règle les accès par compte ; les droits existants restent prioritaires. Les données sont stockées dans la base SQLite privée existante. Les photos exigent GD ; les documents restent exclusivement accessibles après authentification. Sauvegarder la base avant toute mise à jour.

Use Tools in the navigation to access field notes, bookmarks, areas, tags, supplies, reports, documents, discussions and a manual local draft. Administrators control modules and per-account access; existing permissions remain authoritative. Back up the private SQLite database before upgrades. Photos require PHP GD. Documents are available only after authentication. Offline drafts are stored locally, not automatically synchronized.


### Sécurité et synchronisation / Security and sync

La 2FA TOTP est facultative, proposée à la première connexion après mise à jour. Conservez les codes de secours. La clé TOTP est chiffrée avec le secret de configuration : sauvegardez ce dernier séparément de la base. L'onglet Hors connexion permet d'activer une file locale pour les notes sans photo, avec envoi automatique au retour du réseau tant que l'application est ouverte. Les notifications des conversations sont gérées par le client de messagerie.

Optional TOTP is offered after sign-in; keep recovery codes. TOTP encryption requires the instance configuration secret, which must be backed up separately. Offline sync queues notes without photos on the current device and retries them while the app is open. Conversation notifications are managed by the messaging client.

### Android 1.2 / Offline

La file IndexedDB conserve les formulaires terrain et les notes avec photos (4 Mo maximum par envoi local). Les écritures sont dédupliquées côté serveur. Les favoris, mouvements de matériel et documents peuvent aussi être mis en file (documents jusqu’à 8 Mo, selon la limite serveur). Les suppressions et réglages administratifs restent en ligne. Android permet de choisir des fichiers et d’enregistrer les téléchargements via le système. Les notifications de messagerie sont gérées par le moteur intégré à l’application Android.

IndexedDB stores map forms and photo notes (up to 4 MB per local entry), with server-side duplicate prevention. Favorites, stock movements and documents can also be queued (documents up to 8 MB, subject to server limits). Deletions and administration remain online. Android uses the system file picker and document export. Conversation notifications are handled by the built-in Android messaging engine.



### Navigation et sondages / Navigation and polls

Les trois vues de carte partagent le même fond : vue générale, points et rues. L’onglet Sondages permet de proposer des dates/heures et de recueillir les disponibilités. Les droits se règlent dans Outils → Paramètres. Les données sont conservées dans la base SQLite privée existante.

The three map views share the same basemap: overview, points and streets. Polls let authorized users propose dates and times and collect availability. Access is managed in Tools → Settings. Data is stored in the existing private SQLite database.


### Saisies terrain hors connexion

Activer la saisie hors connexion dans **Outils → Hors connexion** avant de perdre le réseau. Choisir la synchronisation automatique sur toute connexion, uniquement lorsque le Wi-Fi est identifié, ou manuelle. Les formulaires utilisables après réouverture sont disponibles sur la page hors connexion ; utiliser le GPS ou saisir l’adresse et la commune. L’adresse sera recherchée au retour du réseau. Les saisies restent sur l’appareil jusqu’à confirmation de l’enregistrement par l’instance. Rouvrir avec le même compte pour synchroniser ; le navigateur ne peut pas toujours reconnaître le type de réseau, auquel cas le mode Wi-Fi seul ne transmet rien automatiquement. Ne pas effacer les données de l’application avant la synchronisation.


### Adhésion simplifiée (candidate Android 1.3.1)

Une fois le salon créé, tout compte connecté disposant de l’accès Messages ouvre cet onglet : le premier lancement demande seulement un pseudo et, facultativement, une photo. Les conditions des relais restent à confirmer explicitement ; le client utilise ensuite le lien autorisé de l’instance pour rejoindre automatiquement le salon. Les règles d’admission du groupe et les droits des comptes restent applicables. Le moteur peut attendre la disponibilité du téléphone responsable. Le profil local est conservé : aucune seconde inscription, numéro de téléphone ou adresse e-mail n’est nécessaire. La candidate doit être compilée, signée et testée sur deux appareils avant distribution.


### Import cartographique générique

Depuis la carte, ouvrir **Calques importés** (administrateurs disposant du droit carte), sélectionner un fichier, prévisualiser les objets orange, choisir les champs du nom et de la description, puis confirmer. Les objets turquoise sont partagés avec les comptes autorisés à consulter la carte et peuvent être masqués. Les imports restent dans un calque indépendant : aucun point, historique ou parcours existant n'est modifié. Les doublons sont les géométries identiques après arrondi à 7 décimales dans ce calque ; les objets hors territoire ou invalides sont ignorés et comptés.

Formats : GeoJSON WGS84 (Point, MultiPoint, LineString, MultiLineString, Polygon, MultiPolygon), KML (placemarks points/lignes/polygones, ExtendedData), KMZ (un KML interne, extension PHP ZIP requise), GPX (waypoints, routes et traces), CSV/TSV UTF-8 (lat/latitude/y et lon/lng/longitude/x, séparateur virgule, point-virgule ou tabulation pour TSV ; autres colonnes disponibles comme métadonnées). KML/GPX exigent l’extension PHP DOM. Aucune récupération de liens externes, pas de géocodage d’adresses. Limites : 2 Mo, 1 000 objets, 30 000 sommets par import, 5 000 objets et 10 Mo stockés au total. L’import se fait en ligne, et les calques sont inclus dans la sauvegarde complète SQLite.
