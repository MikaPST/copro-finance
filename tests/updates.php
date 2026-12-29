<?php
declare(strict_types=1);
// Réseau et WordPress simulés. Le test d’installation utilise le vrai paquet généré, dans un répertoire neuf.
if (PHP_SAPI!=='cli') exit(1);
use CoproFinance\Connect\{GitHubRelease,Updates as PluginUpdates};
use CoproFinance\{Backups,Identity,Portal,Problem,ReleaseInstaller,Store,UpdateMail,Updates,Vault};
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/connect-plugin-fixture.php';
function expectUpdate(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK · $label\n";
}
function declineUpdate(callable $fn,string $label): RuntimeException {
    try {$fn();} catch (RuntimeException $error) {expectUpdate(true,$label);return $error;}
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
$admin=new Identity(9,['administrator']);
$preferences=['available'=>false,'installed'=>true];
declineUpdate(fn()=>Updates::mailSettings($s,new Identity(8,[Identity::COUNCIL_ROLE]),$preferences),
    'Le conseil ne règle pas les notifications de maintenance');
declineUpdate(fn()=>Updates::mailSettings($s,$admin,$preferences+['email'=>'nobody@example.test']),
    'Aucun destinataire libre dans les réglages');
declineUpdate(fn()=>Updates::mailSettings($s,$admin,['installed'=>'yes','available'=>false]),'Booléens stricts');
$mail=Updates::mailSettings($s,$admin,$preferences)['mail'];
expectUpdate(!$mail['available'] && $mail['installed'] && UpdateMail::readiness($s,[])==='off',
    'Deux préférences indépendantes sans exiger la configuration SMTP');
$event=['from'=>'1.4.1','to'=>'1.4.2','at'=>'2026-07-14T08:03:00Z'];
foreach (['available','installed'] as $type) {
    $notice=UpdateMail::message('https://portail.example.test',$type,$event);
    expectUpdate(str_contains($notice['subject'],$event['to']) && str_contains($notice['text'],'14/07/2026 à 10h03')
        && str_contains($notice['html'],'https://portail.example.test/?maintenance=updates#admin')
        && substr_count($notice['html'],'href=')===1 && !str_contains($notice['html'],'src=')
        && !str_contains($notice['text'],'<') && !str_contains($notice['html'],'updatesInstall'),
        'E-mail HTML et texte avec lien de consultation, heure française et sans image externe · '.$type);
}
declineUpdate(fn()=>UpdateMail::message('https://example.test/" onclick="','available',$event),'URL du portail contrôlée');
declineUpdate(fn()=>UpdateMail::message('https://example.test','installed',['to'=>'<a>']+$event),'Version invalide refusée');
declineUpdate(fn()=>Updates::mode($s,new Identity(8,[Identity::COUNCIL_ROLE]),['automatic'=>true]),'Réservé aux administrateurs');
Updates::mode($s,new Identity(9,['administrator']),['automatic'=>true]);
expectUpdate(Updates::info($s)['automatic'],'Choix enregistré');
putenv('COPRO_FINANCE_DOCKER=1');
expectUpdate(!Updates::info($s)['automatic'],'Installation dans le conteneur interdite');
expectUpdate(!Updates::info($s)['workerReady'] && Updates::info($s)['workerCommand']===null,
    'Aucune commande de mise à jour en un clic dans Docker');
declineUpdate(fn()=>Updates::work($s,null),'Le conteneur refuse la tâche de mise à jour');
declineUpdate(fn()=>Updates::mode($s,$admin,['automatic'=>true]),'Aucune installation Docker depuis le portail');
declineUpdate(fn()=>Updates::mailSettings($s,$admin,$preferences),'Pas de notification d’installation ZIP dans Docker');
expectUpdate(Updates::mailSettings($s,$admin,['available'=>true])['mail']['available'],'Notification de disponibilité Docker');
$dockerNotice=UpdateMail::message('https://portail.example.test','available',$event);
expectUpdate(str_contains($dockerNotice['text'],'ghcr.io/mikapst/copro-finance:1.4.2')
    && !str_contains($dockerNotice['text'],'depuis le portail'),'Notification de téléchargement Docker');
Updates::mailSettings($s,$admin,['available'=>false]);
putenv('COPRO_FINANCE_DOCKER');
$from=Updates::current();
[$major,$minor,$patch]=explode('.',$from);
$to="$major.$minor.".((int)$patch+1);
declineUpdate(fn()=>Updates::request($s,new Identity(9,['administrator']),['version'=>$to,'offer'=>str_repeat('a',64)]),
    'Aucune demande sans version et empreinte validées par GitHub');
expectUpdate(Updates::compatible($from,$to) && !Updates::compatible($from,$major.'.'.((int)$minor+1).'.0'),
    'Correctif de la même série uniquement');
$series=$major.'.'.((int)$minor+1).'.0';
$digest=str_repeat('a',64);
$grant=['from'=>$from,'to'=>$series,'digest'=>$digest];
$approved=$grant+['seriesApproval'=>[$from,$series,$digest]];
expectUpdate(Updates::manualCompatible($from,$to) && Updates::manualCompatible($from,$series)
    && Updates::approved(['to'=>$to]+$grant) && !Updates::approved($grant) && Updates::approved($approved),
    'La confirmation supplémentaire est réservée au passage de série');
foreach ([$from,'0.9.9',((int)$major+1).'.0.0',$series.'-rc.1','v'.$to,''] as $invalid) {
    expectUpdate(!Updates::manualCompatible($from,$invalid) && !Updates::compatible($from,$invalid),
        'Offre écartée en mode interactif et planifié · '.$invalid);
}
foreach (['from'=>'1.4.0','to'=>$series.'1','digest'=>str_repeat('b',64)] as $key=>$changed) {
    expectUpdate(!Updates::approved([$key=>$changed]+$approved),'Accord invalide si modification de '.$key);
}
$mailSeries=UpdateMail::message('https://portail.example.test','available',$grant+$event);
expectUpdate(str_contains($mailSeries['text'],'confirmation') && str_contains($mailSeries['html'],'confirmation'),
    'La notification de changement de série précise la confirmation requise');
$old=file_get_contents($base."/dist/Copro-Finance-$from.zip");
$z=new ZipArchive();
if ($z->open($base."/dist/Copro-Finance-$from.zip")!==true || !$z->extractTo($root)) throw new RuntimeException('Préparation');
$z->close();
file_put_contents($root.'/config/local.php',"<?php return [];\n");
$change=static function(?string $extra,bool $addAndRemove=false,?string $bytes='test') use ($old,$root,$to) {
    $path=$root.'/candidate.zip';
    file_put_contents($path,$old);
    $z=new ZipArchive();
    $z->open($path);
    $z->addFromString('app/version.php',"<?php\ndeclare(strict_types=1);\nreturn '$to';\n");
    if ($extra && $bytes===null) $z->deleteName($extra);
    elseif ($extra) $z->addFromString($extra,$bytes);
    if ($addAndRemove) {
        $z->deleteName('README.md');
        $z->addFromString('app/ajout.txt','nouveau');
    }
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
$checkRefusal=static function(string $reason,string $label) use ($root,$s,$run,$from) {
    // Garder les arguments dans la trace pour vérifier la fermeture du ZIP même sur PHP portable.
    $previous=ini_set('zend.exception_ignore_args','0');
    try {$failure=declineUpdate($run,$label);}
    finally {if ($previous!==false) ini_set('zend.exception_ignore_args',$previous);}
    expectUpdate($failure instanceof Problem && ($failure->details['update']??null)===$reason
        && (require $root.'/app/version.php')===$from && !file_exists($root.'/.copro-updating')
        && glob($root.'/.copro-stage-*')===[]
        && glob($s->root.'/backups/*')===[],'Refus avant sauvegarde et remplacement · '.$label);
};
$spec=json_decode(file_get_contents($root.'/app/update.json'),true,6,JSON_THROW_ON_ERROR);
foreach (['absent'=>null,'illisible'=>'{','inconnu'=>['format'=>2],'manuel'=>['inPlace'=>false],
    'version de départ'=>['minimumFrom'=>$series],'PHP'=>['minimumPhp'=>'99.0.0'],
    'extension'=>['extensions'=>['cf_extension_fictive']],'moteur'=>['engines'=>['mariadb']]] as $label=>$data) {
    $new=$change('app/update.json',false,is_array($data)?json_encode($data+$spec):$data);
    $checkRefusal('incompatible','Prérequis · '.$label);
}
$new=$change('app/ajout.php',false,'<?php function (');
$checkRefusal('incompatible','Syntaxe PHP incompatible');
$new=$change('migrations/mariadb/001.sql');
$checkRefusal('migration','Migration modifiée dans un autre moteur');
$new=$change(null);
$lastMigration=$s->one('SELECT version,changed FROM schema_migrations ORDER BY version DESC LIMIT 1');
$s->run('DELETE FROM schema_migrations WHERE version=?',[$lastMigration['version']]);
$checkRefusal('migration','Migration non appliquée sur la base de départ');
$s->run('INSERT INTO schema_migrations(version,changed) VALUES(?,?)',[$lastMigration['version'],$lastMigration['changed']]);
declineUpdate(fn()=>(new ReleaseInstaller($root,$client))->apply($s,$from,$series,null,true,$digest),
    'La tâche quotidienne ne peut pas appliquer un changement de série');
$calls=0;
$down=new GitHubRelease(static function() use (&$calls) {$calls++;throw new RuntimeException('Hors ligne');});
if (Updates::info($s)['classic']) {
    expectUpdate(Updates::discover($s,$down)['unavailable'] && Updates::discover($s,$down)['unavailable'] && $calls===1,
        'Indisponibilité du dépôt sans rafale de vérifications automatiques');
}
expectUpdate(Updates::check($s,$client)['available'],'Nouvelle version signalée');
mkdir($root.'/test-docker',0700);
$container=new Store($root.'/test-docker',true);
putenv('COPRO_FINANCE_DOCKER=1');
$status=Updates::discover($container,$client);
expectUpdate($status['docker'] && $status['available'] && !$status['classic'],'Annonce automatique sur Docker');
$before=$calls;
expectUpdate(Updates::discover($container,$down)['available'] && $calls===$before,'Cache Docker de 24 heures');
declineUpdate(fn()=>Updates::check($container,$down),'La vérification manuelle Docker ignore le cache');
expectUpdate($calls===$before+1,'Appel manuel immédiat');
declineUpdate(fn()=>Updates::request($container,$admin,['version'=>$status['latest'],'offer'=>$status['offer']]),
    'Refus en Docker malgré une offre valide');
unset($container);
putenv('COPRO_FINANCE_DOCKER');
$hits=$calls;
expectUpdate(Updates::discover($s,$down)['available'] && $calls===$hits,'Vérification partagée en cache pendant 24 heures');
$readme=$root.'/README.md';
$saved=file_get_contents($readme);
file_put_contents($readme,'édition sur place');
declineUpdate($run,'Personnalisations locales préservées');
file_put_contents($readme,$saved);
$reader=fopen($root.'/app/update.lock','rb');
flock($reader,LOCK_SH);
declineUpdate($run,'Mise à jour différée pendant une consultation');
fclose($reader);

// Une pièce altérée fait échouer la sauvegarde réelle, même si le ZIP du correctif est valide.
$year='2045-2046';
$portal=new Portal($s,new Identity(9,['administrator']));
$s->tx(fn()=>$portal->create(['id'=>$year,'title'=>'Exercice fictif','start'=>'2045-07-01','end'=>'2046-06-30']));
$pdf="%PDF-1.4\n% Justificatif fictif\n%%EOF\n";
file_put_contents($root.'/piece.pdf',$pdf);
$id=$s->tx(fn()=>Vault::put($s,$year,'document-fictif',$root.'/piece.pdf'));
$piece=$s->root.'/vault/'.$id;
file_put_contents($piece,'contenu altéré');
$new=$change('public/assets/occupied/extra.js',true);
$failure=declineUpdate($run,'Installation bloquée si la sauvegarde échoue');
expectUpdate($failure instanceof Problem && $failure->getMessage()==='Pièce altérée'
    && glob($s->root.'/backups/*')===[] && !$s->one("SELECT 1 FROM audit WHERE action='sauvegarde'"),
    'Échec confirmé dans la sauvegarde, sans archive partielle ni succès journalisé');
expectUpdate((require $root.'/app/version.php')===$from && file_get_contents($readme)===$saved
    && !file_exists($root.'/app/ajout.txt') && !file_exists($root.'/public/assets/occupied')
    && !file_exists($root.'/.copro-previous.zip') && !file_exists($root.'/.copro-updating')
    && glob($root.'/.copro-stage-*')===[],'Aucun remplacement ni mode maintenance après l’échec de la sauvegarde');
file_put_contents($piece,$pdf);

// La collision intervient après la suppression, l’ajout et le remplacement de fichiers.
file_put_contents($root.'/public/assets/occupied','fichier local');
$interrupted=false;
set_error_handler(static function(int $level,string $message) use (&$interrupted,$root,$readme,$to,$s): bool {
    if ($level!==E_WARNING || !str_starts_with($message,'mkdir(')) return false;
    $interrupted=is_file($root.'/.copro-updating') && (require $root.'/app/version.php')===$to
        && !file_exists($readme) && is_file($root.'/app/ajout.txt') && count(glob($s->root.'/backups/*.zip'))===1;
    return true;
});
try {declineUpdate($run,'Interruption simulée en cours de remplacement');}
finally {restore_error_handler();}
expectUpdate($interrupted,'Sauvegarde déjà créée et correctif partiellement installé au moment de la collision');
expectUpdate((require $root.'/app/version.php')===$from && !file_exists($root.'/.copro-updating'),'Retour à la version précédente');
$before=glob($s->root.'/backups/*.zip');
expectUpdate(file_get_contents($readme)===$saved && !file_exists($root.'/app/ajout.txt')
    && file_get_contents($root.'/public/assets/occupied')==='fichier local' && glob($root.'/.copro-stage-*')===[]
    && count($before)===1 && file_get_contents($root.'/.copro-previous.zip')===$old,
    'Fichiers restaurés, ajout annulé, fichier local et sauvegardes conservés');

// Distinguer la nouvelle sauvegarde de celle de la tentative interrompue.
$s->run('UPDATE exercises SET title=? WHERE id=?',['Avant le correctif',$year]);
$new=$change(null);
$run();
expectUpdate((require $root.'/app/version.php')===$to && file_get_contents($root.'/config/local.php')==="<?php return [];\n"
    && count(glob($s->root.'/backups/*.zip'))>=1 && file_get_contents($root.'/.copro-previous.zip')===$old,
    'Correctif appliqué, configuration conservée, sauvegarde créée et paquet antérieur récupérable');
$created=array_values(array_diff(glob($s->root.'/backups/*.zip'),$before));
expectUpdate(count($created)===1 && is_file($before[0]),'Une sauvegarde distincte pour l’installation réussie');
$s->run('UPDATE exercises SET title=? WHERE id=?',['Après le correctif',$year]);
$restored=Backups::restore($s,basename($created[0]));
$copy=new Store($s->root.'/'.$restored['directory']);
expectUpdate($copy->year($year)['title']==='Avant le correctif' && $s->year($year)['title']==='Après le correctif',
    'Restauration isolée de la base antérieure au correctif, sans écraser la base active');
$file=$copy->one('SELECT * FROM files WHERE exercise=? AND id=?',[$year,$id]);
expectUpdate($file && file_get_contents(Vault::verified($copy,$file))===$pdf,
    'Justificatif fictif restauré et contrôlé avec l’empreinte de la base');
