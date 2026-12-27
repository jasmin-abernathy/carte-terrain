<?php if(!empty($me['map'])): ?>
<details class="tool-group" id="geo-import-tools">
  <summary><?=e(ctw('Calques importés','Imported layers'))?></summary>
  <label><input type="checkbox" data-geo-toggle checked> <?=e(ctw('Afficher les objets importés','Show imported features'))?></label>
  <?php if(!empty($me['admin'])): ?>
  <form method="post" enctype="multipart/form-data">
    <?=csrf_field()?>
    <label><?=e(ctw('Fichier cartographique (2 Mo maximum)','Map file (2 MB maximum)'))?>
      <input type="file" name="geo_file" accept=".geojson,.json,.kml,.kmz,.gpx,.csv,.tsv" required>
    </label>
    <p><?=e(ctw('GeoJSON, KML/KMZ, GPX, CSV/TSV. Coordonnées WGS84 ; les CSV nécessitent les colonnes latitude et longitude.','GeoJSON, KML/KMZ, GPX, CSV/TSV. WGS84 coordinates; CSV requires latitude and longitude columns.'))?></p>
    <button type="submit" data-geo-preview><?=e(ctw('Prévisualiser','Preview'))?></button>
    <div data-geo-fields hidden>
      <p><?=e(ctw('Les objets orange sont en prévisualisation. Ils ne seront partagés qu’après confirmation.','Orange features are a preview. They will only be shared after confirmation.'))?></p>
      <label><?=e(ctw('Champ du nom','Name field'))?><select name="name_key"></select></label>
      <label><?=e(ctw('Champ de la description','Description field'))?><select name="desc_key"></select></label>
      <button type="button" data-geo-confirm disabled><?=e(ctw('Confirmer l’import','Confirm import'))?></button>
      <button type="button" data-geo-cancel><?=e(ctw('Annuler','Cancel'))?></button>
    </div>
  </form>
  <?php endif; ?>
  <p data-geo-status role="status" aria-live="polite"></p>
</details>
<?php endif; ?>
