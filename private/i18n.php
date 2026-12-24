<?php
declare(strict_types=1);

function ct_negotiate_language(string $header): string {
    $choices=[]; $order=0;
    foreach(explode(',', $header) as $entry) {
        $parts=explode(';', trim($entry));
        $lang=strtolower(explode('-', trim($parts[0]))[0]);
        $quality=1.0;
        foreach(array_slice($parts,1) as $part) if(preg_match('/^\s*q=([0-9.]+)\s*$/i',$part,$m)) $quality=(float)$m[1];
        if(in_array($lang,['fr','en'],true)&&$quality>0&&$quality<=1) $choices[]=[$lang,$quality,$order++];
    }
    usort($choices,fn($a,$b)=>($b[1]<=>$a[1])?:($a[2]<=>$b[2]));
    return $choices[0][0]??'fr';
}
function ct_lang(): string {
    $requested=$_GET['lang']??null;
    if(in_array($requested,['fr','en'],true))return $requested;
    $saved=$_COOKIE['CT_LANGUAGE']??null;
    if(in_array($saved,['fr','en'],true))return $saved;
    return ct_negotiate_language((string)($_SERVER['HTTP_ACCEPT_LANGUAGE']??''));
}
function ct_set_preference(): void {
    $requested=$_GET['lang']??null;
    if(in_array($requested,['fr','en'],true)){
        $path=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/index.php')),'/').'/';
        setcookie('CT_LANGUAGE',$requested,['expires'=>time()+31536000,'path'=>$path,'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    }
    header('Content-Language: '.ct_lang());
}
function ct_dictionary(): array {
    static $dictionary=null;
    return $dictionary??=json_decode(file_get_contents(__DIR__.'/translations.en.json'),true,512,JSON_THROW_ON_ERROR);
}
function ct_t(string $value): string {
    if(ct_lang()!=='en')return $value;
    $dictionary=ct_dictionary();
    if(isset($dictionary[$value])) return $dictionary[$value];
    $prefix='Compte créé. Connecte-toi avec ton identifiant : ';
    if(str_starts_with($value,$prefix))return $dictionary[$prefix].substr($value,strlen($prefix));
    return $value;
}
function ct_language_links(): string {
    $query=[];
    foreach(['admin','chat','inventaire','join'] as $key)if(isset($_GET[$key]))$query[$key]='1';
    $out='<nav class="language-switch" aria-label="Language / Langue">';
    foreach(['fr'=>'FR','en'=>'EN'] as $lang=>$label){
        $href='?'.http_build_query($query+['lang'=>$lang]);
        $out.='<a class="button" href="'.htmlspecialchars($href,ENT_QUOTES,'UTF-8').'" lang="'.$lang.'" hreflang="'.$lang.'" data-ct-language="'.$lang.'"'.(ct_lang()===$lang?' aria-current="true"':'').'>'.$label.'</a>';
    }
    return $out.'</nav>';
}
