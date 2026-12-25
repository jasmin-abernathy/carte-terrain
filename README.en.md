# Carte Terrain

[Documentation française](README.md)

A private, self-hosted mapping tool for field teams: vector maps, point inventory, street selection, dated interventions and visits, user accounts and permissions, internal messaging, and a progressive web app. Built with PHP and SQLite. No preinstalled accounts or inventory.

## Languages

The website and Android app support French and English. The website selects a supported language from the browser settings; the FR / EN control remembers the preference for that instance. Android follows the system or supported per-app language settings. Names, addresses, notes, messages and custom labels remain exactly as entered. Base-map labels and geocoding results are supplied by the selected services.

## 1. Requirements

- PHP 8.2+ with PDO and PDO SQLite (and mbstring where needed).
- Apache, Nginx or shared hosting with HTTPS.
- A private writable directory outside the web document root.
- Git (or a repository ZIP) and a Bash terminal for initial setup.

## 2. Install

```bash
git clone https://github.com/jasmin-abernathy/carte-terrain.git
cd carte-terrain
```

Set your domain's document root to **`carte-terrain/public`**, never to the repository root. The private directory contains configuration, SQLite data and sessions; it must not be accessible over HTTP. Enable HTTPS and PHP 8.2+. On cPanel/o2switch, choose that document root when adding the domain and activate AutoSSL. Configure the equivalent DocumentRoot in Apache or root and PHP-FPM in Nginx. Use restrictive file permissions.

## 3. Create the first administrator

Run from the repository root:

```bash
read -rsp 'Administrator password (12–72 bytes): ' CARTO_PWD
echo
printf '%s\n' "$CARTO_PWD" | php private/init-admin.php
unset CARTO_PWD
```

This creates `private/config.php` with a password hash and random secret, without overwriting an existing installation. Never commit this file. Restrict its permissions to the server user or group that needs access. Open your HTTPS instance and sign in as **admin** with the chosen password. SQLite is initialized at first configured visit. Create individual accounts, permission presets or single-use invitations in Admin (invitations expire after 24 hours). Keep the initial admin account for server configuration; back up configuration securely before any password reset.

## 4. Configure your map

Edit `public/assets/map-config.json`. This is a public file, so never add private credentials.

| Key | Purpose |
| --- | --- |
| title | Website title |
| center | Initial longitude/latitude |
| bounds | Allowed rectangle: southwest and northeast coordinates |
| zoom, min_zoom, max_zoom | Initial and allowed zoom |
| economy_max_zoom | Eco mode zoom limit |
| styles.light, styles.dark | HTTPS MapLibre style JSON or local assets path |
| allowed_origins | HTTPS origins allowed by CSP for map styles, tiles, fonts and geocoding |
| tile_origins | Mapping origins allowed in the offline cache |
| communes | Municipalities listed in forms |
| epci | French nine-digit EPCI code, or empty to disable boundary lookup |
| geocode_search, geocode_reverse, communes_url | Services matching the current IGN/Geo API formats |
| inventory_attribution | Attribution for local inventory |

The initial configuration is an example around Paris. Change the center, bounds, zoom and municipality list. Coordinates use WGS84 longitude then latitude. OpenFreeMap provides the default light and dark styles. When using another provider, add its resource origins to allowed_origins, respect terms and attribution, and make sure style resource URLs resolve correctly. Street selection uses the OpenMapTiles transportation_name vector source; raster maps or different schemas may require an adapter. Geocoding currently defaults to French services; other countries need a compatible adapter. You can also customize the PWA manifest and icons. Maps load tiles on demand; offline cache is opt-in and limited, and never caches private account data.

## 5. Inventory

`public/assets/panneaux.geojson` starts with an empty FeatureCollection. Add GeoJSON Point features with unique ids, address, municipality, precision and HTTPS source. See [the example](docs/inventaire.md). The public inventory file is not the same as the private data in SQLite. Never add personal data to this public file. Street selection identifies connected visible segments; it is not guaranteed to cover an entire street.

## Secure messaging

The Messages menu opens an external end-to-end encrypted messaging client (Verger Associations for Android or the compatible desktop client). No new conversation messages, conversation attachments or private keys are received by the Carte Terrain server.

Create a private group (not a channel) in the client, require approval for new members, and paste the HTTPS invitation link into **Messages → Configure group access** as an administrator. Authorized users can open or copy the link. Verify contacts' security codes in the client and revoke departing members there as well as in Carte Terrain. Notifications, private conversations and backups are managed in the messaging client.

Older messages are migrated to a read-only AES-256-GCM archive encrypted at rest using the instance configuration secret. This is **not end-to-end encryption**; the server can decrypt the legacy archive. Keep the configuration secret separate from SQLite backups. Previous backups, logs and exports are not retroactively encrypted. Personal exports contain the encrypted legacy archive, readable with the instance secret. Old unsent drafts stay on the device. New conversations are not part of Carte Terrain backups.

The compatible client uses the open-source [SimpleX Chat](https://github.com/simplex-chat/simplex-chat) engine, as does Verger Associations. It opens externally on the web or Android; it is not embedded in the web page.

## 7. Backups and updates

```bash
mkdir -p "$HOME/backups"
chmod 700 "$HOME/backups"
php private/backup.php backup "$HOME/backups/carte-terrain-$(date +%F).sqlite"
```

Stop PHP connections and enable maintenance before restoring:

```bash
php private/backup.php restore "$HOME/backups/carte-terrain-DATE.sqlite" --maintenance
```

Clear sessions while the site is stopped after restore. Store a separate protected backup of configuration. Before upgrading, back up data and settings, pull the new commits and resolve any conflicts with your map configuration; never overwrite the database.

## 8. Verify the installation

```bash
find private public tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/smoke.php
php tests/i18n.php
find public -name '*.js' -print0 | xargs -0 -n1 node --check
node tests/panels-check.js
```

Test the HTTPS site: administrator sign-in, normal account creation, map, street selection, messaging, search, themes and FR/EN switching.

## 9. Android

[Download the signed APK from GitHub Releases](https://github.com/jasmin-abernathy/carte-terrain/releases) (Android 8+). On the website, open **Android app** and copy the CT1 synchronization code. In the installed app, paste the code or enter the instance HTTPS address, confirm it and sign in with your usual account. CT1 only contains the URL, never credentials or a session token. The app directly displays the private instance through a WebView. Existing instances must update their web files to receive the bilingual website.

Use Android's system back button to navigate through history and return to setup to change the instance. Changing instances clears WebView data and cookies. External links open in the browser. TLS certificates must be valid; location requires Android permission.

The distribution APK uses a stable RSA 3072 release certificate. Earlier debug previews require a one-time reinstall; subsequent versions signed with the same certificate support in-place upgrades. This app is not published on Google Play.

To build locally: JDK 17, Android SDK 35, Gradle 8.9, then `gradle -p android assembleDebug`. Debug APKs use a different key. For release builds, use `gradle -p android assembleRelease`, sign the unsigned APK offline with apksigner and the protected release key, verify the certificate, then deposit only the signed APK as `android/releases/carte-terrain-VERSION.apk`. GitHub Actions verifies and publishes the release; never commit the signing key or its password.

Certificate SHA-256: `52adf16429a38028d47aae1dcf43de6ad1c43b74133c4f75846fb8be283a593b`.

## Customize the favicon and instance icons

The default browser favicon is the World Map icon (Twemoji), the same image used by the Metz instance. You do not need to modify PHP if you replace it with an image of the same dimensions.

1. Prepare a square PNG (72 × 72 px recommended) and replace `public/assets/favicon-map.png`, keeping the filename.
2. If you change the filename, format or size, update the `rel="icon"` tags in `public/index.php`, `private/inventaire.php` and `public/offline.html` (the `href`, `type` and `sizes` attributes). Also update the path in the `SHELL` list in `public/sw.js`.
3. Optionally replace `public/assets/icon-192.png` (192 × 192 px) and `public/assets/icon-512.png` (512 × 512 px) to customize installed PWA icons, or edit the `icons` entries in `public/manifest.webmanifest`. The browser favicon and native Android APK icon are independent.
4. If the image is cached, increment the `SHELLCACHE` version in `public/sw.js`, reload the site and clear the browser cache if needed. An installed PWA may need to be reinstalled to refresh its icon.
5. Keep the image's attribution and license in `public/assets/favicon-credit.txt` and update the credit below when changing the image. Only use images you have permission to distribute.

## Credits

[MapLibre](https://maplibre.org/), [OpenFreeMap](https://openfreemap.org/), [OpenStreetMap](https://www.openstreetmap.org/copyright), [IGN](https://www.data.gouv.fr/dataservices/api-geoplateforme-geocodage), [Geo API](https://geo.api.gouv.fr/). Favicon: World Map (U+1F5FA), Twemoji, © Twitter, Inc. and contributors, CC BY 4.0. The repository has no explicit reuse license; public visibility alone is not an open-source license.
