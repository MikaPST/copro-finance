<?php
declare(strict_types=1);
use CoproFinance\{Installer,Problem};
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$root=sys_get_temp_dir().'/cf-reprise-'.bin2hex(random_bytes(6));
if(!mkdir($root,0700)) exit(2);
$cfg=$root.'/local.php';
putenv('COPRO_FINANCE_CONFIG='.$cfg);
putenv('COPRO_FINANCE_STORAGE='.$root.'/storage');
putenv('COPRO_FINANCE_INSTALL_TOKEN_FILE');
putenv('COPRO_FINANCE_DOCKER');
putenv('COPRO_FINANCE_PORTAL');
$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='finance.example.test';
$_SERVER['REQUEST_METHOD']='GET'; $_SERVER['REQUEST_URI']='/';
function verifie(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "OK | $label",PHP_EOL;}
function etatInstallation():int {
  try {Installer::serve();return 200;}catch(Problem $e){return $e->getCode();}
}
try{
 foreach(['.pending','.installed'] as $suffix){
  $file=$cfg.$suffix;
  file_put_contents($file,'simulation');
  $status=etatInstallation();
  verifie($status===409 && file_get_contents($file)==='simulation' && !file_exists($cfg),'Assistant fermé avec marqueur '.$suffix.' et configuration absente');
  unlink($file);
 }
 $_SERVER['HTTPS']='off';
 verifie(etatInstallation()===403,'Adresse publique sans HTTPS refusée');
 $_SERVER['HTTPS']='on';
 putenv('COPRO_FINANCE_PORTAL=https://finance.example.test');
 $_SERVER['HTTP_HOST']='autre.example.test';
 verifie(etatInstallation()===403,'Portail différent de l’adresse imposée par la configuration refusé');
}finally{
 foreach(['.pending','.installed'] as $suffix)if(is_file($cfg.$suffix)) unlink($cfg.$suffix);
 rmdir($root);
}
