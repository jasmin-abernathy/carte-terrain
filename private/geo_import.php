<?php
declare(strict_types=1);

const CTGI_BYTES = 2_000_000;
const CTGI_FEATURES = 1000;
const CTGI_VERTICES = 30000;

function ctgi_migrate(PDO $db): void {
    // The feature schema is initialized before imports. Promote legacy points once,
    // atomically; retain their source record for deduplication and full backups.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS ct_geo_imports (fingerprint TEXT PRIMARY KEY, geometry TEXT NOT NULL, properties TEXT NOT NULL, title TEXT NOT NULL, description TEXT NOT NULL, author TEXT NOT NULL, created INTEGER NOT NULL, promoted INTEGER NOT NULL DEFAULT 0)');
        $cols=array_column($db->query('PRAGMA table_info(ct_geo_imports)')->fetchAll(),'name');
        if(!in_array('promoted',$cols,true)){
            $db->exec('ALTER TABLE ct_geo_imports ADD COLUMN promoted INTEGER NOT NULL DEFAULT 0');
            $mark=$db->prepare('UPDATE ct_geo_imports SET promoted=1 WHERE fingerprint=?');
            foreach($db->query('SELECT * FROM ct_geo_imports')->fetchAll(PDO::FETCH_ASSOC) as $row){
                $g=json_decode($row['geometry'],true,64,JSON_THROW_ON_ERROR);
                if(!ctgi_is_points($g))continue;
                $p=json_decode($row['properties'],true,64,JSON_THROW_ON_ERROR);
                ctgi_promote_points($db,$g,$p,$row['title'],$row['description'],$row['author'],(int)$row['created']);
                $mark->execute([$row['fingerprint']]);
            }
        }
        $db->exec('COMMIT');
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function ctgi_is_points(array $g): bool {return in_array($g['type']??'',['Point','MultiPoint'],true);}
function ctgi_promote_points(PDO $db,array $g,array $p,string $title,string $desc,string $actor,int $created): int {
    if(!ctgi_is_points($g))return 0;
    $positions=$g['type']==='Point'?[$g['coordinates']]:$g['coordinates'];
    $props=array_change_key_case($p,CASE_LOWER);
    $address=trim((string)($props['address']??$props['adresse']??''));
    $commune=trim((string)($props['commune']??$props['ville']??$props['city']??''));
    if($commune!=='' && stripos($address,$commune)===false)$address=trim($address.', '.$commune,', ');
    $title=trim($title)!==''?trim($title):'Point importé';
    $insert=$db->prepare('INSERT INTO panels(name,address,lat,lng,created_by,created,import_description) VALUES(?,?,?,?,?,?,?)');
    $seen=[];$count=0;
    foreach($positions as $i=>$pos){
        $key=ctgi_encode($pos);if(isset($seen[$key]))continue;$seen[$key]=true;
        $suffix=count($positions)>1?' ('.($i+1).'/'.count($positions).')':'';
        $name=mb_strcut($title,0,120-strlen($suffix),'UTF-8').$suffix;
        $insert->execute([$name,mb_strcut($address,0,200,'UTF-8'),$pos[1],$pos[0],$actor,$created,$desc]);
        $count++;
    }
    return $count;
}
function ctgi_error(string $message): never { throw new InvalidArgumentException($message); }
function ctgi_number($value): float {
    if (is_string($value)) $value=str_replace(',', '.', trim($value));
    if (!is_numeric($value) || !is_finite((float)$value)) ctgi_error('Coordonnée invalide / Invalid coordinate');
    return (float)$value;
}
function ctgi_position($p, int &$vertices): array {
    if (!is_array($p) || !array_is_list($p) || count($p)<2 || ++$vertices>CTGI_VERTICES) ctgi_error('Coordonnées invalides ou trop nombreuses / Invalid or excessive coordinates');
    $x=ctgi_number($p[0]); $y=ctgi_number($p[1]);
    if (abs($x)>180 || abs($y)>90 || !field_point($y,$x)) ctgi_error('Coordonnées hors du territoire / Coordinates outside the map area');
    return [round($x,7)+0.0,round($y,7)+0.0];
}
function ctgi_geometry($g, int &$vertices): array {
    if (!is_array($g)) ctgi_error('Géométrie absente / Missing geometry');
    $type=$g['type']??''; $c=$g['coordinates']??null;
    $position=function($p) use (&$vertices){return ctgi_position($p,$vertices);};
    $list=static function($items, callable $fn, int $min=1): array {
        if(!is_array($items)||!array_is_list($items)||count($items)<$min) ctgi_error('Géométrie invalide / Invalid geometry');
        return array_map($fn,$items);
    };
    $line=fn($items)=>$list($items,$position,2);
    $ring=static function($items) use($list,$position): array {
        $r=$list($items,$position,4);
        if($r[0]!==$r[count($r)-1])ctgi_error('Polygone non fermé / Unclosed polygon');
        return $r;
    };
    $polygon=fn($items)=>$list($items,$ring);
    $coords=match($type){
        'Point'=>$position($c), 'MultiPoint'=>$list($c,$position),
        'LineString'=>$line($c),'MultiLineString'=>$list($c,$line),
        'Polygon'=>$polygon($c),'MultiPolygon'=>$list($c,$polygon),
        default=>ctgi_error('Type de géométrie non pris en charge / Unsupported geometry type')
    };
    return ['type'=>$type,'coordinates'=>$coords];
}
function ctgi_properties($p): array {
    $out=[];
    if(!is_array($p))return $out;
    foreach($p as $key=>$v){
        if(count($out)>=40)break;
        if(!is_string($key)||$key===''||strlen($key)>100||!is_scalar($v))continue;
        $out[$key]=substr((string)$v,0,2000);
    }
    return $out;
}
function ctgi_feature($g,$p=[]): array {return ['type'=>'Feature','geometry'=>$g,'properties'=>$p];}
function ctgi_json(string $raw): array {
    $j=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($j)||isset($j['crs']))ctgi_error('GeoJSON WGS84 requis / WGS84 GeoJSON required');
    if(($j['type']??'')==='FeatureCollection') {
        if(!is_array($j['features']??null)||!array_is_list($j['features']))ctgi_error('FeatureCollection invalide');
        return $j['features'];
    }
    if(($j['type']??'')==='Feature')return [$j];
    return [ctgi_feature($j)];
}
function ctgi_csv(string $raw, string $ext): array {
    $s=fopen('php://temp','w+');fwrite($s,$raw);rewind($s);
    $first=fgets($s);rewind($s);
    $d=$ext==='tsv'?"\t":(substr_count($first?:'', ';')>substr_count($first?:'', ',')?';':',');
    $header=fgetcsv($s,0,$d,'"','');
    if(!$header)ctgi_error('Colonnes absentes / Missing headers');
    $keys=array_map(fn($v)=>strtolower(trim((string)$v)), $header);
    $lat=$lng=false;
    foreach(['latitude','lat','y'] as $k){$lat=array_search($k,$keys,true);if($lat!==false)break;}
    foreach(['longitude','lon','lng','long','x'] as $k){$lng=array_search($k,$keys,true);if($lng!==false)break;}
    if($lat===false||$lng===false)ctgi_error('Colonnes latitude et longitude requises / Latitude and longitude columns required');
    $rows=[];
    while(($row=fgetcsv($s,0,$d,'"',''))!==false){
        if($row===[null])continue;
        if(count($rows)>=CTGI_FEATURES)ctgi_error('Trop d’objets / Too many features');
        $p=[];foreach($header as $i=>$h)if($i!==$lat&&$i!==$lng&&is_string($h))$p[trim($h)]=$row[$i]??'';
        $rows[]=ctgi_feature(['type'=>'Point','coordinates'=>[$row[$lng]??null,$row[$lat]??null]],$p);
    }
    fclose($s);return $rows;
}
function ctgi_xml(string $raw, string $ext): array {
    if(!class_exists('DOMDocument'))ctgi_error('Extension PHP DOM requise / PHP DOM extension required');
    if(preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$raw))ctgi_error('DTD et entités interdites / DTD and entities forbidden');
    $doc=new DOMDocument();
    if(!@$doc->loadXML($raw,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)||$doc->doctype)ctgi_error('XML invalide / Invalid XML');
    $xp=new DOMXPath($doc);
    $nodes=static fn($node,string $name)=>$xp->query('./*[local-name()="'.$name.'"]',$node);
    $val=static fn($node,string $name)=>trim($nodes($node,$name)->item(0)?->textContent??'');
    $coords=static function(string $s): array {
        return array_map(fn($p)=>explode(',',$p),preg_split('/\s+/',trim($s),-1,PREG_SPLIT_NO_EMPTY));
    };
    $out=[];
    $add=static function($g,$p) use (&$out){
        if(count($out)>=CTGI_FEATURES)ctgi_error('Trop d’objets / Too many features');
        $out[]=ctgi_feature($g,$p);
    };
    if($ext==='gpx'){
        foreach($xp->query('//*[local-name()="wpt" or local-name()="rtept" or local-name()="trkpt"]') as $node){
            if($node->localName!=='wpt')continue;
            $add(['type'=>'Point','coordinates'=>[$node->getAttribute('lon'),$node->getAttribute('lat')]],['name'=>$val($node,'name'),'description'=>$val($node,'desc')]);
        }
        foreach($xp->query('//*[local-name()="trkseg" or local-name()="rte"]') as $node){
            $points=[];foreach($nodes($node,$node->localName==='rte'?'rtept':'trkpt') as $p)$points[]=[$p->getAttribute('lon'),$p->getAttribute('lat')];
            $parent=$node->localName==='rte'?$node:$node->parentNode;
            $add(['type'=>'LineString','coordinates'=>$points],['name'=>$val($parent,'name'),'description'=>$val($parent,'desc')]);
        }
    }else{
        foreach($xp->query('//*[local-name()="Placemark"]') as $mark){
            $p=['name'=>$val($mark,'name'),'description'=>$val($mark,'description')];
            foreach($xp->query('.//*[local-name()="Data" or local-name()="SimpleData"]',$mark) as $entry){
                $key=$entry->getAttribute('name');if($key!=='')$p[$key]=$entry->localName==='Data'?$val($entry,'value'):$entry->textContent;
            }
            foreach($xp->query('.//*[local-name()="Point" or local-name()="LineString" or local-name()="Polygon"]',$mark) as $g){
                $type=$g->localName;
                if($type==='Polygon'){
                    $c=[];foreach($xp->query('./*[local-name()="outerBoundaryIs" or local-name()="innerBoundaryIs"]/*[local-name()="LinearRing"]/*[local-name()="coordinates"]',$g) as $ring)$c[]=$coords($ring->textContent);
                }else{ $c=$coords($val($g,'coordinates'));if($type==='Point')$c=count($c)===1?$c[0]:null; }
                $add(['type'=>$type,'coordinates'=>$c],$p);
            }
        }
    }
    return $out;
}
function ctgi_read(string $path,string $ext): array {
    if($ext==='kmz'){
        if(!class_exists('ZipArchive'))ctgi_error('Extension PHP ZIP requise / PHP ZIP extension required');
        $zip=new ZipArchive();if($zip->open($path)!==true)ctgi_error('KMZ invalide');
        try {
            $entries=[];
            for($i=0;$i<$zip->numFiles;$i++){
                $st=$zip->statIndex($i);if($st&&strtolower(pathinfo($st['name'],PATHINFO_EXTENSION))==='kml')$entries[$i]=$st;
            }
            if(count($entries)!==1)ctgi_error('KMZ : un fichier KML requis / Exactly one KML file required');
            $i=array_key_first($entries);
            if($entries[$i]['size']>CTGI_BYTES)ctgi_error('Fichier trop volumineux / File too large');
            $raw=$zip->getFromIndex($i,CTGI_BYTES+1);
        }finally{$zip->close();}
        $ext='kml';
    }else $raw=file_get_contents($path,false,null,0,CTGI_BYTES+1);
    if(!is_string($raw)||strlen($raw)>CTGI_BYTES)ctgi_error('Fichier trop volumineux / File too large');
    $raw=preg_replace('/^\xEF\xBB\xBF/','',$raw);
    return match($ext){
        'geojson','json'=>ctgi_json($raw),
        'csv','tsv'=>ctgi_csv($raw,$ext),
        'kml','gpx'=>ctgi_xml($raw,$ext),
        default=>ctgi_error('Format non pris en charge / Unsupported file type')
    };
}
function ctgi_normalize(array $raw): array {
    if(count($raw)>CTGI_FEATURES)ctgi_error('Trop d’objets (max. 1000) / Too many features');
    $features=[];$invalid=0;$duplicates=0;$seen=[];$v=0;
    foreach($raw as $f){
        try {
            if(!is_array($f)||($f['type']??'')!=='Feature')ctgi_error('Feature invalide');
            $g=ctgi_geometry($f['geometry']??null,$v);
            $p=ctgi_properties($f['properties']??[]);
            $key=ctgi_fingerprint($g);
            if(isset($seen[$key])){$duplicates++;continue;}
            $seen[$key]=true;$features[]=ctgi_feature($g,$p);
        }catch(InvalidArgumentException $e){if($v>CTGI_VERTICES)throw $e;$invalid++;}
    }
    return ['features'=>$features,'invalid'=>$invalid,'duplicates'=>$duplicates];
}
function ctgi_encode($v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);}
function ctgi_fingerprint(array $g): string {return hash('sha256',ctgi_encode($g));}
function ctgi_existing(PDO $db,array $data): array {
    $has=$db->prepare('SELECT 1 FROM ct_geo_imports WHERE fingerprint=?');$keep=[];
    foreach($data['features'] as $f){
        $has->execute([ctgi_fingerprint($f['geometry'])]);
        if($has->fetchColumn())$data['duplicates']++;else $keep[]=$f;
    }
    $data['features']=$keep;return $data;
}
function ctgi_save(PDO $db,array $data,string $nameKey,string $descKey,string $actor): array {
    $db->exec('BEGIN IMMEDIATE');
    try{
        $data=ctgi_existing($db,$data);
        if((int)$db->query('SELECT COUNT(*) FROM ct_geo_imports')->fetchColumn()+count($data['features'])>5000)ctgi_error('Limite de 5000 objets importés / Imported feature limit reached');
        $bytes=(int)$db->query('SELECT COALESCE(SUM(length(geometry)+length(properties)),0) FROM ct_geo_imports')->fetchColumn()+strlen(ctgi_encode($data['features']));
        if($bytes>10_000_000)ctgi_error('Limite de stockage des imports atteinte / Import storage limit reached');
        $q=$db->prepare('INSERT INTO ct_geo_imports(fingerprint,geometry,properties,title,description,author,created,promoted) VALUES(?,?,?,?,?,?,?,?)');
        $points=0;$layers=0;
        foreach($data['features'] as $f){
            $p=$f['properties'];$g=$f['geometry'];$created=time();
            $title=mb_strcut($p[$nameKey]??'',0,200,'UTF-8');$desc=mb_strcut($p[$descKey]??'',0,2000,'UTF-8');
            $isPoint=ctgi_is_points($g);
            $q->execute([ctgi_fingerprint($g),ctgi_encode($g),ctgi_encode($p),$title,$desc,$actor,$created,(int)$isPoint]);
            if($isPoint)$points+=ctgi_promote_points($db,$g,$p,$title,$desc,$actor,$created);else $layers++;
        }
        audit($db,$actor,'Import cartographique',''.count($data['features']));
        $db->exec('COMMIT');return ['added'=>count($data['features']),'points'=>$points,'layers'=>$layers,'duplicates'=>$data['duplicates']];
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function ctgi_collection(PDO $db): array {
    $features=[];
    foreach($db->query('SELECT geometry, title, description FROM ct_geo_imports WHERE promoted=0 ORDER BY created') as $row){
        $features[]=ctgi_feature(json_decode($row['geometry'],true),['title'=>$row['title'],'description'=>$row['description']]);
    }
    return ['type'=>'FeatureCollection','features'=>$features];
}
function ctgi_response(array $payload,int $status=200): never {
    http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo ctgi_encode($payload);exit;
}
function ctgi_action(PDO $db,?array $me,string $action): never {
    if(!$me||empty($me['admin'])||empty($me['map']))ctgi_response(['error'=>'Accès refusé / Access denied'],403);
    try {
        if($action==='geo_preview'){
            unset($_SESSION['geo_preview']);
            $file=$_FILES['geo_file']??[];
            if(($file['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>CTGI_BYTES)ctgi_error('Fichier absent ou trop volumineux (2 Mo) / Missing or oversized file (2 MB)');
            $data=ctgi_existing($db,ctgi_normalize(ctgi_read($file['tmp_name'],strtolower(pathinfo($file['name'],PATHINFO_EXTENSION)))));
            $token=bin2hex(random_bytes(24));
            $_SESSION['geo_preview']=['token'=>$token,'login'=>$me['login'],'time'=>time(),'data'=>$data];
            ctgi_response($data+['token'=>$token]);
        }
        $preview=$_SESSION['geo_preview']??[];
        if(($preview['login']??null)!==$me['login']||time()-($preview['time']??0)>600||!hash_equals($preview['token']??'!',post('token')))ctgi_error('Prévisualisation expirée / Preview expired');
        $result=ctgi_save($db,$preview['data'],post('name_key'),post('desc_key'),$me['login']);
        unset($_SESSION['geo_preview']);ctgi_response($result);
    }catch(InvalidArgumentException|JsonException $e){ctgi_response(['error'=>$e->getMessage()],400);}
    catch(Throwable $e){error_log('Map import failed: '.$e->getMessage());ctgi_response(['error'=>'Import impossible / Import failed'],500);}
}
