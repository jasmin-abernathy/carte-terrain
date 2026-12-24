<?php
declare(strict_types=1);
// Only public geographic settings. Keep auth credentials in private/config.php.
function terrain_config(): array {
    static $config=null;
    if($config!==null) return $config;
    $raw=file_get_contents(__DIR__.'/../public/assets/map-config.json');
    $c=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($c)||!is_string($c['title']??null)||trim($c['title'])==='') throw new RuntimeException('Titre cartographique invalide.');
    $point=static function($p): bool {
        return is_array($p)&&count($p)===2&&is_numeric($p[0]??null)&&is_numeric($p[1]??null)&&abs((float)$p[0])<=180&&abs((float)$p[1])<=85;
    };
    $b=$c['bounds']??null;
    if(!is_array($b)||count($b)!==2||!$point($b[0])||!$point($b[1])||$b[0][0]>=$b[1][0]||$b[0][1]>=$b[1][1]||!$point($c['center']??null)) throw new RuntimeException('Bornes ou centre invalides.');
    if($c['center'][0]<$b[0][0]||$c['center'][0]>$b[1][0]||$c['center'][1]<$b[0][1]||$c['center'][1]>$b[1][1]) throw new RuntimeException('Centre hors zone.');
    foreach(['min_zoom','zoom','max_zoom','economy_max_zoom'] as $k) if(!is_numeric($c[$k]??null)||$c[$k]<0||$c[$k]>24) throw new RuntimeException('Zoom invalide.');
    if($c['min_zoom']>$c['zoom']||$c['zoom']>$c['max_zoom']||$c['economy_max_zoom']<$c['min_zoom']||$c['economy_max_zoom']>$c['max_zoom']) throw new RuntimeException('Ordre des zooms invalide.');
    foreach(['allowed_origins','tile_origins'] as $k){
        if(!is_array($c[$k]??null))throw new RuntimeException('Liste des origines invalide.');
        foreach($c[$k] as $origin) if(!is_string($origin)||!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$origin))throw new RuntimeException('Origine HTTPS invalide.');
    }
    foreach(['light','dark'] as $k) if(!is_string($c['styles'][$k]??null)||!preg_match('~^(https://|assets/)~',$c['styles'][$k]))throw new RuntimeException('URL de style invalide.');
    foreach(['geocode_search','geocode_reverse','communes_url'] as $k)if(!is_string($c[$k]??null)||!preg_match('~^https://~',$c[$k]))throw new RuntimeException('URL de service invalide.');
    if(!is_array($c['communes']??null)||!is_string($c['epci']??null)||!preg_match('/^(?:[0-9]{9})?$/D',$c['epci']))throw new RuntimeException('Communes ou EPCI invalides.');
    return $config=$c;
}
function terrain_origins(): string {return implode(' ',array_unique(terrain_config()['allowed_origins']));}
