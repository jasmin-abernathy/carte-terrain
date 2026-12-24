# Format de l'inventaire public

Le fichier `public/assets/panneaux.geojson` est vide à l'installation. Exemple de structure fictive (adapter les coordonnées aux bornes configurées et la source à un document réel) :

```json
{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Point","coordinates":[2.35,48.85]},"properties":{"id":"exemple-001","address":"Point de démonstration","city":"Commune exemple","detail":"Description facultative","precision":"municipale","source":"https://example.org/"}}]}
```

Le champ `precision` accepte `municipale` (coordonnée directe) ou `adresse approximative`. L'identifiant doit être unique et stable. Les coordonnées sont longitude puis latitude, WGS84. Ne pas y placer d'informations confidentielles. Les sources apparaissent dans la fiche de chaque point.
