<?php if(!empty($me['map'])): ?>
<details class="tool-group" id="geo-import-tools">
  <summary><?=e(ctw('Calques importés','Imported layers'))?></summary>
  <label><input type="checkbox" data-geo-toggle checked> <?=e(ctw('Afficher les lignes et zones importées','Show imported lines and areas'))?></label>
  <?php if(!empty($me['admin'])): ?>
  <form method="post" enctype="multipart/form-data">
    <?=csrf_field()?>
    <label><?=e(ctw('Fichier cartographique (2 Mo maximum)','Map file (2 MB maximum)'))?>
      <input type="file" name="geo_file" accept=".geojson,.json,.kml,.kmz,.gpx,.csv,.tsv" required>
    </label>
    <p><?=e(ctw('GeoJSON, KML/KMZ, GPX, CSV/TSV. Coordonnées WGS84 ; les CSV nécessitent les colonnes latitude et longitude.','GeoJSON, KML/KMZ, GPX, CSV/TSV. WGS84 coordinates; CSV requires latitude and longitude columns.'))?></p>
    <button type="submit" data-geo-preview><?=e(ctw('Prévisualiser','Preview'))?></button>
    <div data-geo-fields hidden>
      <p><?=e(ctw('Les objets orange sont en prévisualisation. Après confirmation, les points rejoignent les points de terrain ; les lignes et zones restent dans le calque.','Orange features are a preview. After confirmation, points join the field points; lines and areas remain in the layer.'))?></p>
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
