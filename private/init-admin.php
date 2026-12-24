<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$path=__DIR__.'/config.php';
if(file_exists($path)){fwrite(STDERR,"Configuration déjà présente : aucun écrasement.\n");exit(1);}
$password=rtrim((string)fgets(STDIN),"\r\n");
if(strlen($password)<12||strlen($password)>72){fwrite(STDERR,"Mot de passe : 12 à 72 octets.\n");exit(2);}
$data=['password_hash'=>password_hash($password,PASSWORD_DEFAULT),'secret'=>bin2hex(random_bytes(32))];
unset($password);
umask(0077);
$fp=@fopen($path,'x');
if(!$fp){fwrite(STDERR,"Création impossible ou fichier déjà présent.\n");exit(3);}
fwrite($fp,"<?php\nreturn ".var_export($data,true).";\n");fclose($fp);chmod($path,0600);
echo "Compte admin initialisé. Utilise l’identifiant admin.\n";
