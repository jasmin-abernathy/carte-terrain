<dialog id="map-help" aria-labelledby="map-help-title">
  <header class="map-help-header">
    <h2 id="map-help-title"><?=e(ct_t('Aide de la carte'))?></h2>
    <form method="dialog"><button autofocus><?=e(ct_t('Fermer'))?></button></form>
  </header>
  <div class="map-help-content">
    <section>
      <h3><?=e(ctw('Se repérer','Find your way'))?></h3>
      <p><?=e(ctw('Recherche une adresse ou touche l’épingle pour afficher ta position. Le viseur recentre la carte sur sa zone de départ. Sur mobile, utilise deux doigts pour déplacer ou zoomer la carte.','Search for an address or tap the pin to show your location. The crosshair returns the map to its starting area. On mobile, use two fingers to move or zoom the map.'))?></p>
      <p><?=e(ctw('Suivre ma position active le GPS en direct. Quand tu déplaces la carte, le repère continue de bouger. Reprends le centrage ou arrête le suivi avec les boutons au-dessus de la carte.','Follow my location turns on live GPS tracking. If you move the map, the marker keeps updating. Use the buttons above the map to resume centering or stop tracking.'))?></p>
    </section>
    <section>
      <h3><?=e(ctw('Points et rues','Points and streets'))?></h3>
      <p><?=e(ctw('Ouvre Points pour voir les lieux et filtrer leur état, ou Rues pour consulter les passages. Touche un point ou une rue pour voir sa fiche et enregistrer une intervention si ton compte le permet.','Open Points to view places and filter their status, or Streets to view visits. Tap a point or street to open its details and record a visit if your account permits it.'))?></p>
    </section>
    <section>
      <h3><?=e(ctw('Préparer une tournée','Plan a round'))?></h3>
      <ol>
        <li><?=e(ctw('Ouvre le bouton A–B dans Carte ou Points. Touche chaque point à visiter pour l’ajouter. Touche-le une seconde fois pour le retirer.','Open the A–B button in Map or Points. Tap each stop to add it. Tap it again to remove it.'))?></li>
        <li><?=e(ctw('Le trajet commence au premier point sélectionné ou à ta position si tu l’actives. Le service de l’IGN calcule un trajet en voiture à partir de ces coordonnées, selon les routes et leurs sens de circulation.','The route starts at the first selected stop or at your location if enabled. IGN uses these coordinates to calculate a driving route on the road network, respecting one-way streets.'))?></li>
        <li><?=e(ctw('Voir le trajet cadre le parcours. Optimiser l’ordre réorganise les points si la distance routière diminue. Après la tournée, tu peux enregistrer toute la sélection à la date du jour.','Show the route fits the route on screen. Optimize stop order reorders stops if the driving distance decreases. After the round, you can record all selected stops for today.'))?></li>
      </ol>
    </section>
    <section>
      <h3><?=e(ctw('Affichage et connexion','Display and connectivity'))?></h3>
      <p><?=e(ctw('Les outils d’affichage donnent accès au thème, au mode Éco et au cache hors ligne. Le calcul du trajet et le marquage groupé nécessitent une connexion.','Display tools include the theme, economy mode and offline cache. Route calculation and bulk visit recording require a connection.'))?></p>
    </section>
  </div>
</dialog>
