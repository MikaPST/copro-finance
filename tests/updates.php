<?php
declare(strict_types=1);
// Réseau et WordPress simulés. Le test d’installation utilise le vrai paquet généré, dans un répertoire neuf.
if (PHP_SAPI!=='cli') exit(1);
use CoproFinance\Connect\{GitHubRelease,Updates as PluginUpdates};
use CoproFinance\{Identity,Problem,ReleaseInstaller,Store,Updates};
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/connect-plugin-fixture.php';
function expectUpdate(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK · $label\n";
}
function declineUpdate(callable $fn,string $label): void {
    try {$fn();} catch (RuntimeException) {expectUpdate(true,$label);return;}
    throw new RuntimeException("Acceptation inattendue · $label");
}
function fixtureAsset(string $v,string $bytes,bool $plugin=false): array {
    $name=$plugin?GitHubRelease::PLUGIN:"Copro-Finance-$v.zip";
    return ['tag_name'=>'v'.$v,'draft'=>false,'prerelease'=>false,'assets'=>[[
        'state'=>'uploaded','name'=>$name,'size'=>strlen($bytes),'digest'=>'sha256:'.hash('sha256',$bytes),
        'label'=>'Copro Finance Connect 9.0.1','browser_download_url'=>GitHubRelease::REPO."/releases/download/v$v/$name"]]];
}
final class WP_Error {public function __construct(public string $code,public string $message){}}
function is_wp_error($r): bool {return $r instanceof WP_Error;}
function wp_tempnam($name): string {return tempnam(sys_get_temp_dir(),'cf-');}
function wp_delete_file($file): void {unlink($file);}
function wp_remote_retrieve_response_code($r): int {return $r[0];}
function wp_remote_retrieve_header($r,$k): string {return $r[1];}
function wp_remote_retrieve_body($r): string {return $r[2];}
function wp_safe_remote_get($url,$opts): array {
    if ($opts['redirection']!==0 || !$opts['sslverify'] || $opts['cookies']!==[]) throw new RuntimeException();
    return ($GLOBALS['wpGet'])($url);
}
$asset=fixtureAsset('3.0.0','plugin-test',true);
$original=$asset;
$content='plugin-test';
$location='https://release-assets.githubusercontent.com/asset';
$wpGet=static function($url) use (&$asset,&$content,&$location){
    return match ($url) {
        'https://api.github.com/repos/MikaPST/copro-finance/releases/latest'=>[200,'',json_encode($asset)],
        GitHubRelease::REPO.'/releases/download/v3.0.0/copro-finance-connect.zip'=>[302,$location,''],
        'https://release-assets.githubusercontent.com/asset'=>[200,'',$content],
        default=>throw new LogicException('Adresse inattendue'),
    };
};
$file='copro-finance-connect/copro-finance-connect.php';
$meta=['UpdateURI'=>GitHubRelease::REPO,'Version'=>'9.0.0'];
$update=PluginUpdates::available(false,$meta,$file);
expectUpdate($update['version']==='9.0.1','Version de Connect indépendante de celle du portail');
expectUpdate(PluginUpdates::available('autre',$meta,'autre')==='autre','Autres extensions intactes');
foreach (['9.0.1','9.0.2'] as $active) {
    $current=PluginUpdates::available(false,['Version'=>$active]+$meta,$file);
    expectUpdate($current['version']===$active && $current['package']==='','Activation disponible sans rétrogradation · '.$active);
}
$verify=fn($package)=>PluginUpdates::verify(false,$package,null,['plugin'=>$file,'action'=>'update']);
$tmp=$verify($update['package']);
expectUpdate(is_string($tmp) && file_get_contents($tmp)===$content,'ZIP vérifié transmis au cœur WordPress');
unlink($tmp);
$content='faux-fichier';
expectUpdate(is_wp_error($verify($update['package'])),'Paquet altéré refusé');
$content='plugin-test';
$location='https://example.test/asset';
expectUpdate(is_wp_error($verify($update['package'])),'Redirection externe refusée');
expectUpdate(is_wp_error($verify('https://example.test/plugin.zip')),'URL remplacée refusée');
foreach (['draft','prerelease'] as $k) {
    $asset=$original;
    $asset[$k]=true;
    expectUpdate(!PluginUpdates::available(false,$meta,$file),"Version $k ignorée");
}
$asset=$original;
unset($asset['assets'][0]['digest']);
expectUpdate(!PluginUpdates::available(false,$meta,$file),'Empreinte obligatoire');
$base=dirname(__DIR__);
$root=$base.'/.tools/updates-'.bin2hex(random_bytes(6));
mkdir($root.'/private',0700,true);
$s=new Store($root.'/private',true);
$s->installSchema();
expectUpdate(!Updates::info($s)['automatic'],'Installation automatique désactivée initialement');
declineUpdate(fn()=>Updates::mode($s,new Identity(8,[Identity::COUNCIL_ROLE]),['automatic'=>true]),'Réservé aux administrateurs');
Updates::mode($s,new Identity(9,['administrator']),['automatic'=>true]);
expectUpdate(Updates::info($s)['automatic'],'Choix enregistré');
putenv('COPRO_FINANCE_DOCKER=1');
expectUpdate(!Updates::info($s)['automatic'],'Installation dans le conteneur interdite');
putenv('COPRO_FINANCE_DOCKER');
$from=Updates::current();
[$major,$minor,$patch]=explode('.',$from);
$to="$major.$minor.".((int)$patch+1);
expectUpdate(Updates::compatible($from,$to) && !Updates::compatible($from,$major.'.'.((int)$minor+1).'.0'),
    'Correctif de la même série uniquement');
$old=file_get_contents($base."/dist/Copro-Finance-$from.zip");
$z=new ZipArchive();
if ($z->open($base."/dist/Copro-Finance-$from.zip")!==true || !$z->extractTo($root)) throw new RuntimeException('Préparation');
$z->close();
file_put_contents($root.'/config/local.php',"<?php return [];\n");
$change=static function(?string $extra) use ($old,$root,$to) {
    $path=$root.'/candidate.zip';
    file_put_contents($path,$old);
    $z=new ZipArchive();
    $z->open($path);
    $z->addFromString('app/version.php',"<?php\ndeclare(strict_types=1);\nreturn '$to';\n");
    if ($extra) $z->addFromString($extra,'test');
    $z->close();
    return file_get_contents($path);
};
$client=new GitHubRelease(static function($url,$max) use ($old,$from,$to,&$new) {
    $api='https://api.github.com/repos/MikaPST/copro-finance/releases/';
    return [200,null,match ($url) {
        $api.'latest'=>json_encode(fixtureAsset($to,$new)),
        $api.'tags/v'.$from=>json_encode(fixtureAsset($from,$old)),
        GitHubRelease::REPO."/releases/download/v$from/Copro-Finance-$from.zip"=>$old,
        GitHubRelease::REPO."/releases/download/v$to/Copro-Finance-$to.zip"=>$new,
        default=>throw new LogicException('Adresse inattendue'),
    }];
});
$run=fn()=>(new ReleaseInstaller($root,$client))->apply($s,$from,$to,null,true);
foreach (['config/local.php','migrations/999.sql','../outside'] as $bad) {
    $new=$change($bad);
    declineUpdate($run,'Protection de la configuration, des migrations et des chemins · '.$bad);
}
$new=$change(null);
expectUpdate(Updates::check($s,$client)['available'],'Nouvelle version signalée');
$readme=$root.'/README.md';
$saved=file_get_contents($readme);
file_put_contents($readme,'édition sur place');
declineUpdate($run,'Personnalisations locales préservées');
file_put_contents($readme,$saved);
$reader=fopen($root.'/app/update.lock','rb');
flock($reader,LOCK_SH);
declineUpdate($run,'Mise à jour différée pendant une consultation');
fclose($reader);
$new=$change('public/assets/occupied/extra.js');
file_put_contents($root.'/public/assets/occupied','fichier local');
set_error_handler(static fn()=>true);
try {declineUpdate($run,'Interruption simulée en cours de remplacement');}
finally {restore_error_handler();}
expectUpdate((require $root.'/app/version.php')===$from && !file_exists($root.'/.copro-updating'),'Retour à la version précédente');
$new=$change(null);
$run();
expectUpdate((require $root.'/app/version.php')===$to && file_get_contents($root.'/config/local.php')==="<?php return [];\n"
    && count(glob($s->root.'/backups/*.zip'))>=1 && file_get_contents($root.'/.copro-previous.zip')===$old,
    'Correctif appliqué, configuration conservée, sauvegarde créée et paquet antérieur récupérable');
