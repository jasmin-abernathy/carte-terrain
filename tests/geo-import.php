<?php
declare(strict_types=1);
require __DIR__.'/../private/geo_import.php';
function field_point(float $lat,float $lng): bool {return abs($lat)<=90&&abs($lng)<=180&&$lat>=48&&$lat<=50&&$lng>=5&&$lng<=7;}
function audit(PDO $db,string $actor,string $event,string $target): void {}
function ok(bool $condition): void {if(!$condition)throw new RuntimeException('Import test failed');}
$pt=['type'=>'Point','coordinates'=>[6.1,49.1]];
$point=ctgi_feature($pt,['name'=>'Parc','description'=>'<b>texte</b>']);
$polygon=ctgi_feature(['type'=>'Polygon','coordinates'=>[[[6,49],[6.1,49],[6.1,49.1],[6,49]]]]);
$data=ctgi_normalize([$point,$point,$polygon,ctgi_feature(['type'=>'Point','coordinates'=>[99,49]])]);
ok(count($data['features'])===2&&$data['duplicates']===1&&$data['invalid']===1);
ok(count(ctgi_normalize(ctgi_json(ctgi_encode(['type'=>'FeatureCollection','features'=>[$point]])))['features'])===1);
$csv="nom;latitude;longitude;note\n\"Parc; nord\";49,1;6,1;\"ligne 1\nligne 2\"\n";
$csvData=ctgi_normalize(ctgi_csv($csv,'csv'));
ok(count($csvData['features'])===1&&$csvData['features'][0]['properties']['nom']==='Parc; nord');
ok(count(ctgi_normalize(ctgi_csv("lat\tlon\tname\n49.1\t6.1\tParc\n",'tsv'))['features'])===1);
$kml='<kml xmlns="http://www.opengis.net/kml/2.2"><Document><Placemark><name>Test</name><ExtendedData><Data name="category"><value>park</value></Data></ExtendedData><MultiGeometry><Point><coordinates>6.1,49.1,0</coordinates></Point><LineString><coordinates>6,49 6.1,49.1</coordinates></LineString></MultiGeometry></Placemark></Document></kml>';
$k=ctgi_normalize(ctgi_xml($kml,'kml'));ok(count($k['features'])===2&&$k['features'][0]['properties']['category']==='park');
$gpx='<gpx xmlns="http://www.topografix.com/GPX/1/1"><wpt lat="49.1" lon="6.1"><name>Parc</name></wpt><trk><trkseg><trkpt lat="49" lon="6"/><trkpt lat="49.1" lon="6.1"/></trkseg></trk></gpx>';
ok(count(ctgi_normalize(ctgi_xml($gpx,'gpx'))['features'])===2);
try{ctgi_xml('<!DOCTYPE kml SYSTEM "file:///etc/passwd"><kml/>','kml');throw new RuntimeException('DTD accepted');}catch(InvalidArgumentException $expected){}
if(class_exists('ZipArchive')){
 $path=tempnam(sys_get_temp_dir(),'geo-test');
 try{$z=new ZipArchive();ok($z->open($path,ZipArchive::OVERWRITE)===true);$z->addFromString('doc.kml',$kml);$z->close();ok(count(ctgi_read($path,'kmz'))===2);}finally{unlink($path);}
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE panels(id INTEGER PRIMARY KEY,name TEXT NOT NULL,address TEXT NOT NULL DEFAULT '',lat REAL NOT NULL,lng REAL NOT NULL,created_by TEXT NOT NULL,created INTEGER NOT NULL,import_description TEXT NOT NULL DEFAULT '')");
$db->exec('CREATE TABLE panel_postings(id INTEGER PRIMARY KEY,panel_id INTEGER NOT NULL,posted_on TEXT NOT NULL)');
$db->exec('CREATE TABLE ct_geo_imports(fingerprint TEXT PRIMARY KEY,geometry TEXT NOT NULL,properties TEXT NOT NULL,title TEXT NOT NULL,description TEXT NOT NULL,author TEXT NOT NULL,created INTEGER NOT NULL)');
$legacy=ctgi_feature(['type'=>'MultiPoint','coordinates'=>[[6.2,49.2],[6.3,49.3]]],['adresse'=>'Rue A','commune'=>'Metz']);
$old=$db->prepare('INSERT INTO ct_geo_imports VALUES(?,?,?,?,?,?,?)');
$old->execute([ctgi_fingerprint($legacy['geometry']),ctgi_encode($legacy['geometry']),ctgi_encode($legacy['properties']),'Ancien import','Description conservée','alice',123]);
ctgi_migrate($db);ctgi_migrate($db);
ok((int)$db->query('SELECT COUNT(*) FROM panels')->fetchColumn()===2);
$migrated=$db->query('SELECT * FROM panels ORDER BY id')->fetch(PDO::FETCH_ASSOC);
ok($migrated['name']==='Ancien import (1/2)'&&$migrated['address']==='Rue A, Metz'&&$migrated['import_description']==='Description conservée'&&$migrated['created_by']==='alice'&&(int)$migrated['created']===123);
$result=ctgi_save($db,$data,'name','description','admin');
ok($result['added']===2&&$result['points']===1&&$result['layers']===1);
ok(ctgi_save($db,$data,'name','description','admin')['added']===0);
$collection=ctgi_collection($db);
ok(count($collection['features'])===1&&$collection['features'][0]['geometry']['type']==='Polygon');
$row=$db->query("SELECT * FROM panels WHERE name='Parc'")->fetch(PDO::FETCH_ASSOC);
ok($row['import_description']==='<b>texte</b>'&&$row['created_by']==='admin'&&(float)$row['lat']===49.1&&(float)$row['lng']===6.1);
$log=$db->prepare('INSERT INTO panel_postings(panel_id,posted_on) VALUES(?,?)');$log->execute([$row['id'],'2026-12-29']);
ok($db->query("SELECT p.name FROM panels p JOIN panel_postings x ON x.panel_id=p.id")->fetchColumn()==='Parc');
$db->exec("DELETE FROM panels WHERE name='Parc'");
ctgi_migrate($db);
ok((int)$db->query('SELECT COUNT(*) FROM panels')->fetchColumn()===2&&count(ctgi_collection($db)['features'])===1);
echo "GeoJSON, CSV, TSV, KML, GPX, native points, legacy migration, SQLite, duplicates and XML security: OK\n";
