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
ctgi_migrate($db);ctgi_migrate($db);
ok(ctgi_save($db,$data,'name','description','admin')['added']===2);
ok(ctgi_save($db,$data,'name','description','admin')['added']===0);
$collection=ctgi_collection($db);
ok(count($collection['features'])===2&&$collection['features'][0]['properties']['description']==='<b>texte</b>');
echo "GeoJSON, CSV, TSV, KML, GPX, SQLite, duplicates and XML security: OK\n";
