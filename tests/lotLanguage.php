<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('zend.exception_ignore_args','1');
require_once dirname(__DIR__).'/app/bootstrap.php';

function languageCheck(bool $ok,string $label): void {
    if (!$ok) throw new \RuntimeException('Échec · '.$label);
}
function languageReject(int $status,callable $call): void {
    try {$call();} catch (Problem $e) {
        languageCheck($e->getCode()===$status,'statut du refus · '.$e->getMessage());
        return;
    }
    throw new \RuntimeException('Refus attendu · '.$status);
}
function localLanguages(string $root): void {
    $s=new Store($root,true);
    $s->installSchema();
    $password=identifier();
    $first=LocalAccounts::installAdmin($s,'admin@example.test','Admin local',$password);
    $accounts=new LocalAccounts($s);
    $principal=LocalAccounts::identity($accounts->user($first));
    $users=[];
    foreach (array_keys(Identity::ROLE_LABELS) as $i=>$role) {
        $id=Identity::LOCAL_MIN+1+$i;
        $s->run("INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)",
            [$id,'Nom de test','test'.$i.'@example.test',$role,'!']);
        $users[]=LocalAccounts::identity($accounts->user($id));
    }
    languageCheck(Language::site($root)==='fr','sans réglages, maintien du français');
    languageCheck(Language::settings($s,$principal)['canChange'],'ancien portail, seul le premier administrateur est identifié par la trace de création');
    languageCheck(!Language::settings($s,$users[0])['canChange'],'administrateur ultérieur');
    languageReject(409,fn()=>Language::confirmLocalPrincipal($s,$users[0]->id));
    $s->audit('',null,'création du premier administrateur',(string)$users[0]->id,1);
    languageCheck(Language::settings($s,$principal)['needsProof'],'titulaire ambigu');
    languageReject(403,fn()=>Language::save($s,$principal,['locale'=>'de'],true));
    $s->run('DELETE FROM audit');
    languageReject(403,fn()=>Language::save($s,$users[0],['locale'=>'pt'],true));
    languageReject(403,fn()=>Language::confirmLocalPrincipal($s,$users[1]->id));
    Language::confirmLocalPrincipal($s,$first);
    languageReject(409,fn()=>Language::confirmLocalPrincipal($s,$users[0]->id));
    Language::save($s,$principal,['locale'=>'es'],true);
    foreach ($users as $user) {
        languageReject(403,fn()=>Language::save($s,$user,['locale'=>'it'],true));
        Language::save($s,$user,['locale'=>'es']);
        languageCheck(Language::settings($s,$user)['personal']==='es','choix explicite identique à la langue commune');
    }
    Language::save($s,$principal,['locale'=>'pt'],true);
    languageCheck(Language::forUser($root,$first)==='pt','changement commun pris en compte');
    foreach ($users as $user) languageCheck(Language::forUser($root,$user->id)==='es','choix personnel conservé');
    foreach (array_keys(I18n::names()) as $code) {
        Language::save($s,$users[2],['locale'=>$code]);
        languageCheck(Language::forUser($root,$users[2]->id)===$code,'lecture de la préférence '.$code);
    }
    Language::save($s,$users[2],['locale'=>null]);
    languageCheck(Language::settings($s,$users[2])['personal']===null && Language::forUser($root,$users[2]->id)==='pt','retour à la langue commune');
    foreach (['','en-US','ES','../it',false,[],0] as $invalid) languageReject(422,fn()=>Language::save($s,$users[1],['locale'=>$invalid]));
    languageReject(422,fn()=>Language::save($s,$principal,['locale'=>null],true));
    languageReject(422,fn()=>Language::save($s,$users[2],['locale'=>'en','id'=>$first]));
    languageReject(422,fn()=>Language::save($s,$principal,['locale'=>'it','role'=>'administrator'],true));
    $id=$users[1]->id;
    $accounts->manage($principal,'localUserUpdate',['id'=>$id,'adminPassword'=>$password,'rev'=>1,
        'name'=>'Nom de test','role'=>Identity::COUNCIL_ROLE,'email'=>'test1@example.test','enabled'=>false]);
    languageCheck(Language::forUser($root,$id)==='pt','purge à la désactivation locale');
    languageReject(403,fn()=>Language::save($s,$users[1],['locale'=>'it']));
    $s->run("UPDATE accounts.users SET role=? WHERE id=?",[Identity::COUNCIL_ROLE,$first]);
    languageReject(403,fn()=>Language::save($s,$principal,['locale'=>'it'],true));
    $file=$root.'/.languages/site.json';
    if (DIRECTORY_SEPARATOR==='/') languageCheck((fileperms($file)&0077)===0,'stockage privé');
    file_put_contents($file,'{');
    languageCheck(Language::site($root)==='fr' && Language::settings($s,$principal)['unavailable'],'repli en cas de stockage illisible');
    languageReject(503,fn()=>Language::save($s,$principal,['locale'=>'en'],true));
    languageCheck(file_get_contents($file)==='{','absence d’écrasement');
}

function wordpressLanguages(string $root): void {
    $s=new Store($root,true);
    $s->installSchema();
    languageReject(422,fn()=>Language::install($root,'unknown',0));
    Language::install($root,'it',0);
    languageReject(503,fn()=>Language::install($root,'es',0));
    languageCheck(Language::site($root)==='it','langue initiale conservée');
    $issuer='https://wordpress.example.test';
    $roles=['administrator',...array_keys(Identity::ROLE_LABELS)];
    $members=[];
    foreach ($roles as $index=>$role) {
        $id=Identity::OIDC_MIN+1+$index;
        $sub=identifier();
        $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[$id,$issuer,$sub,$index+1,$role]);
        $members[]=new Identity($id,[$role],'Membre de test',oidc:true);
        if (!$index) $owner=['authority'=>'principal','copro_role'=>$role,'wp_id'=>1,'sub'=>$sub];
    }
    $principal=$members[0];
    languageCheck(!Language::settings($s,$principal)['canChange'],'aucune promotion implicite WordPress');
    languageReject(403,fn()=>Language::save($s,$principal,['locale'=>'it'],true));
    WordPressAuthority::install($s,$issuer,$owner);
    languageCheck(Language::settings($s,$principal)['canChange'],'titulaire WordPress vérifié');
    Language::save($s,$principal,['locale'=>'de'],true);
    foreach ($members as $i=>$user) {
        if ($i) languageReject(403,fn()=>Language::save($s,$user,['locale'=>'pt'],true));
        Language::save($s,$user,['locale'=>'en']);
        languageCheck(Language::forUser($root,$user->id)==='en','préférence WordPress');
    }
    languageCheck(Language::forUser($root,Identity::LOCAL_MIN+1)==='de','séparation des modes');
    $s->run('UPDATE oidc_accounts SET subject=? WHERE id=?',[identifier(),$principal->id]);
    languageReject(403,fn()=>Language::save($s,$principal,['locale'=>'fr'],true));
    $client=new class extends OidcClient {
        public function __construct() {}
        public function departures(array $accounts): array {return $accounts;}
    };
    languageCheck(WordPressDepartures::sync($s,$client,$issuer,count($members))===1,'départ du syndic WordPress');
    $removed=end($members);
    languageCheck(Language::forUser($root,$removed->id)==='de' && Language::forUser($root,$members[1]->id)==='en','purge limitée au compte parti');
    languageReject(403,fn()=>Language::save($s,$removed,['locale'=>'pt']));
}

$base=sys_get_temp_dir().'/cf-language-'.identifier();
if (!mkdir($base,0700)) exit(2);
try {
    $codes=array_keys(I18n::names());
    languageCheck($codes===['fr','en','it','es','de','pt'],'ordre des langues prises en charge');
    $catalogue=decode(file_get_contents(dirname(__DIR__).'/app/Locales/settings.json'));
    foreach ($catalogue as $key=>$texts) {
        languageCheck(is_string($key) && trim($key)!=='' && array_is_list($texts) && count($texts)===count($codes)-1,'forme du catalogue');
        foreach ($texts as $i=>$text) {
            languageCheck(is_string($text) && trim($text)!=='' && strip_tags($text)===$text,'traduction de '.$key);
            languageCheck(I18n::t($key,$codes[$i+1])===$text,'traduction ambiguë pour '.$key);
        }
    }
    foreach (['localLanguages','wordpressLanguages'] as $test) {
        $dir=$base.'/'.$test;
        mkdir($dir,0700);
        (__NAMESPACE__.'\\'.$test)($dir);
    }
    echo "Langues · installation, préférences, comptes locaux et WordPress, titulaires, départs et refus OK\n";
} finally {
    $items=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    unset($items);
    rmdir($base);
}
