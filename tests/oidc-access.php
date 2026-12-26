<?php
declare(strict_types=1);
// Banc de contrôle hors réseau. Les fonctions WordPress reposent sur le double SQLite des tests.
namespace CoproFinance {
 if(PHP_SAPI!=='cli') exit(1);
 function gethostbynamel(string $host): array {
    if($host!=='login.example.test.') throw new \LogicException('Fournisseur inattendu');
    return ['93.184.216.34'];
 }
 function curl_init(string $url): object {
    if ($url!=='https://login.example.test/wordpress/?copro_finance=membership') throw new \LogicException('Appel non attendu');
    return new \stdClass();
 }
 function curl_setopt_array(object $h,array $options): bool {$h->opt=$options;return true;}
 function curl_exec(object $h): bool {
    if (!empty($GLOBALS['horsLigne'])) {
        $h->status=0; // Aucune réponse HTTP, comme curl_getinfo hors ligne.
        return false;
    }
    $auth='';
    foreach ($h->opt[CURLOPT_HTTPHEADER] as $header) if(str_starts_with($header,'Authorization: ')) $auth=substr($header,15);
    $answer=\CoproFinance\Connect\Provider::handle(['HTTP_X_COPRO_FINANCE_PROFILES'=>in_array('X-Copro-Finance-Profiles: 2',$h->opt[CURLOPT_HTTPHEADER],true)?'2':'',
      'REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/wordpress/?copro_finance=membership',
      'HTTP_HOST'=>'login.example.test','CONTENT_TYPE'=>'application/x-www-form-urlencoded','HTTP_AUTHORIZATION'=>$auth],$h->opt[CURLOPT_POSTFIELDS]);
    $h->status=$answer->status;
    ($h->opt[CURLOPT_WRITEFUNCTION])($h,encode($answer->body));
    return true;
 }
 function curl_getinfo(object $h,int $option): mixed {
    return match ($option){CURLINFO_RESPONSE_CODE=>$h->status,CURLINFO_CONTENT_TYPE=>'application/json'};
 }
}
namespace {
 use CoproFinance\Connect\{Access,Link,Admin};
 use CoproFinance\{Store,Identity,Portal,OidcAuth,McpAccess,Problem};
 require dirname(__DIR__).'/app/bootstrap.php';
 require __DIR__.'/connect-plugin-fixture.php';
 $n=0;$m=0;
 function control(bool $valid,string $label): void {
    ++$GLOBALS['n']; if(!$valid)++$GLOBALS['m'];
    echo ($valid?'OK':'ÉCART'),' | ',$label,PHP_EOL;
 }
 function denied(callable $fn,int $expected=401): bool {
   try {$fn();return false;}catch(Problem $e){return $e->getCode()===$expected;}
 }
 $origin='https://finance.example.test';
 $secret=Link::create($origin,1);
 $config=Link::settings();
 $client=$config['client_id'];
 $cfg=['auth_mode'=>'wordpress_oidc','portal'=>$origin,'oidc'=>['issuer'=>home_url(),'client_id'=>$client,'client_secret'=>$secret]];
 $admin=Access::profile(1,$client);
 $role=Identity::COUNCIL_ROLE;
 Access::allow(2,$client,$role);
 $errors=new class {public array $fail=[];function add($id,$s){$this->fail[]=$id;}function has_errors(): bool{return !empty($this->fail);}};
 $_POST=['cfc_profile_nonce'=>wp_create_nonce('copro-finance-connect:profile-2:'.$config['jwk']['kid']),'cfc_profile'=>''];
 add_filter('delete_user_metadata',static function ($result,$id) {
   return $id===2 && !empty($GLOBALS['ecritureIndisponible']) ? false : $result;
 });
 $ecritureIndisponible=true;
 $alerte=false;
 try {Admin::checkProfile($errors,true,$connectUsers[2]);Admin::saveProfile(2);}catch(RuntimeException $e){$alerte=str_contains($e->getMessage(),'non confirmé');}
 $maintenu=Access::profile(2,$client)!==null;
 control(!$maintenu && $alerte && Access::blocked(2),'Retrait non confirmé signalé et compte bloqué, même si le droit reste en base');
 $ecritureIndisponible=false;
 Access::revoke(2);
 control(!Access::profile(2,$client),'Retrait du profil avec stockage disponible');
 Access::allow(2,$client,$role);
 Access::allow(3,$client,'copro_finance_coproprietaire');
 Access::allow(4,$client,'copro_finance_syndic');
 $ref=new ReflectionClass(Store::class);
 $s=$ref->newInstanceWithoutConstructor();
 $ref->getProperty('root')->setValue($s,sys_get_temp_dir().'/cf-oidc-access-'.bin2hex(random_bytes(12)));
 $s->db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $s->db->exec('PRAGMA foreign_keys=ON');
 $s->installSchema();
 foreach ([1,2,3,4] as $k){
   $p=Access::profile($k,$client);
   $s->run('INSERT INTO oidc_accounts VALUES(?,?,?,?,?)',[Identity::OIDC_MIN+$k,$cfg['oidc']['issuer'],$p['sub'],$k,$p['copro_role']]);
   foreach(['reminder','mcp','mcp_council'] as $purpose){
     $allowed=($k===1 && $purpose!=='mcp_council') || ($purpose!=='mcp' && $k===2);
     try{$v=OidcAuth::membership($s,$cfg,Identity::OIDC_MIN+$k,$purpose);
       $ok=$allowed&&$v['copro_role']===$p['copro_role']&&isset($v['email'])===($purpose==='reminder')
          &&isset($v['version'])===($purpose!=='reminder');
     } catch(Problem $e){$ok=!$allowed && $e->getCode()===403;}
     control($ok,Identity::ROLE_LABELS[$p['copro_role']].' / '.$purpose.' / '.($allowed?'autorisation':'refus'));
   }
 }
 $u=new Identity(Identity::OIDC_MIN+1,['administrator'],'Test',oidc:true,oidcVersion:$admin['version']);
 $portal=new Portal($s,$u);
 $year='2040-2041';
 $s->tx(fn()=>$portal->create(['id'=>$year,'title'=>'Recette isolée','start'=>'2040-07-01','end'=>'2041-06-30']));
 $grant=$s->tx(fn()=>McpAccess::issue($portal,$cfg,['confirm'=>true,'grant'=>null,'days'=>1,'exercises'=>[$year]]));
 $check=fn()=>McpAccess::authorize($s,$cfg,'Bearer '.$grant['token']);
 control(array_column($check(),'id')===[$year],'Autorisation MCP courante et exercice choisi');
 $recipient=Identity::OIDC_MIN+2;
 $council=new Portal($s,new Identity($recipient,[$role],'Conseil',oidc:true));
 $delegate=fn(?string $ref)=>$s->tx(fn()=>McpAccess::issue($portal,$cfg,
     ['confirm'=>true,'grant'=>$ref,'member'=>$recipient,'days'=>1,'exercises'=>[$year]]));
 $claim=fn()=> $s->tx(fn()=>McpAccess::issue($council,$cfg,
     ['confirm'=>true,'grant'=>McpAccess::settings($council,$cfg)['grant']]));
 $prepared=$delegate(null);
 $memberKey=$claim();
 $checkMember=fn()=>McpAccess::authorize($s,$cfg,'Bearer '.$memberKey['token']);
 control(!isset($prepared['token']) && array_column($checkMember(),'id')===[$year],
     'Délégation au membre du conseil sans révéler sa clé à l’administrateur');
 Access::revoke(2);
 control(denied($checkMember,403) && denied($claim,403),'Retrait du profil du conseiller ferme la lecture et la régénération');
 Access::allow(2,$client,$role);
 control(denied($checkMember) && denied($claim),'Réattribution du profil sans réactivation silencieuse de la délégation');
 $delegate($memberKey['settings']['grant']);
 $newMember=$claim();
 $readMember=fn()=>McpAccess::authorize($s,$cfg,'Bearer '.$newMember['token']);
 control(array_column($readMember(),'id')===[$year],'Nouvelle délégation après réattribution du profil');
 $horsLigne=true;
 control(denied($check,502),'MCP fermé si le fournisseur est indisponible');
 $horsLigne=false;
 Access::revoke(1);
 control(denied($check,403),'MCP fermé pendant le retrait de l’habilitation');
 control(denied($readMember,403),'Perte du profil de l’administrateur qui a donné accès au conseiller');
 Access::allow(1,$client,'administrator');
 control(denied($readMember),'La réattribution du profil administrateur ne réactive pas la délégation précédente');
 control(!Access::profile(1,$client,$admin['version']),'Ancienne version web rejetée après nouvelle habilitation');
 control(denied($check),'Ancienne autorisation MCP définitivement inactive après réattribution');
 $s->tx(fn()=>McpAccess::revoke($portal,$cfg,['confirm'=>true,'grant'=>$grant['settings']['grant']]));
 control(denied($check),'Révocation explicite du droit MCP maintenue');

 // Les quatre contrôles de reprise de l'assistant sont dans installation-recovery.php.
 $fresh=Access::profile(1,$client);
 $id=Identity::OIDC_MIN+1;
 $newPortal=new Portal($s,new Identity($id,['administrator'],'Test',oidc:true,oidcVersion:$fresh['version']));
 $legacyPortal=new Portal($s,new Identity($id,['administrator'],'Test',oidc:true));
 $input=['confirm'=>true,'days'=>7,'exercises'=>[$year]];
 $issue=fn(Portal $p,?string $ref)=>$s->tx(fn()=>McpAccess::issue($p,$cfg,$input+['grant'=>$ref]));
 $settings=fn()=>McpAccess::settings($newPortal,$cfg);
 $read=fn($key,$options)=>McpAccess::authorize($s,$options,'Bearer '.$key);
 control($fresh['version']!==$admin['version'] && $fresh['sub']===$admin['sub'],'Nouvelle habilitation pour une identité stable');
 control(denied(fn()=>$issue($legacyPortal,null),403) && !$settings()['grant'] && McpAccess::settings($legacyPortal,$cfg)['updateRequired'],
     'Mise à jour demandée et création refusée sans version de session, sans écriture résiduelle');

 // Reconstituer uniquement le format de stockage d’un jeton fictif antérieur à la mise à jour.
 $oldKey='ofr_'.bin2hex(random_bytes(32));
 $oldId=CoproFinance\identifier();
 $s->run('INSERT INTO mcp_read_access(admin,grant_id,token_hash,expires) VALUES (?,?,?,?)',
     [$id,$oldId,hash('sha256',$origin."/?action=mcp\n".$oldKey),time()+3600]);
 $s->run('INSERT INTO mcp_read_scope(admin,exercise) VALUES(?,?)',[$id,$year]);
 control(denied(fn()=>$read($oldKey,$cfg)),'Ancienne clé OIDC non liée refusée');
 control(!$settings()['active'] && !$settings()['allowed'] && $settings()['grant']===$oldId,'Choix des exercices remis à zéro, révocation encore disponible');
 $new=$issue($newPortal,$oldId);
 $key=$new['token'];
 $current=$settings();
 control($current['active'] && array_column($read($key,$cfg),'id')===[$year] && denied(fn()=>$read($oldKey,$cfg)),
     'Accès rétabli avec une nouvelle clé uniquement');
 $display=CoproFinance\encode([$current,$newPortal->user,$s->all('SELECT * FROM audit')]);
 control(!str_contains($display,$key) && !str_contains($display,$fresh['version']) && !str_contains($display,$secret),
     'Clé, version et secret absents des paramètres affichés, de l’identité et du journal');
 control(!$s->one('SELECT 1 FROM mcp_read_access WHERE token_hash=?',[hash('sha256',$origin."/?action=mcp\n".$key)]),
     'Une ancienne version du portail ne reconnaît pas la nouvelle clé');
 $same=$cfg;
 $same['oidc']['issuer']='https://LOGIN.example.test/wordpress/';
 control(array_column($read($key,$same),'id')===[$year] && OidcAuth::membership($s,$same,$id,'reminder')['email'],
     'Même émetteur avec hôte normalisé et barre finale pour la lecture et les rappels');
 $other=$cfg;
 $other['oidc']['client_id']=bin2hex(random_bytes(16));
 control(!McpAccess::settings($newPortal,$other)['active'] && denied(fn()=>$read($key,$other)),
     'Clé inactive sur un autre client WordPress');
 $s->run('UPDATE oidc_accounts SET subject=? WHERE id=?',[CoproFinance\identifier(),$id]);
 control(denied(fn()=>$read($key,$cfg),403),'Changement de sujet WordPress à numéro égal refusé');
 $s->run('UPDATE oidc_accounts SET subject=? WHERE id=?',[$fresh['sub'],$id]);
 Access::revoke(1);
 Access::allow(1,$client,'administrator');
 $updated=Access::profile(1,$client);
 $after=new Portal($s,new Identity($id,['administrator'],'Test',oidc:true,oidcVersion:$updated['version']));
 $state=McpAccess::settings($after,$cfg);
 control(!$state['active'] && !$state['allowed'] && isset($state['notice']) && denied(fn()=>$read($key,$cfg)),
     'Ancienne clé refusée même si elle n’a pas été utilisée pendant le retrait');
 $regenerated=$issue($after,$state['grant']);
 control(array_column($read($regenerated['token'],$cfg),'id')===[$year] && denied(fn()=>$read($key,$cfg)),
     'Après remplacement, seul le dernier accès est valide');

 foreach (['wordpress','wordpress_strict',null] as $disabled) {
     control(denied(fn()=>$read($regenerated['token'],['auth_mode'=>$disabled]+$cfg),503),
         'Lecture MCP refusée avec un mode retiré ou absent');
 }
 control(denied(fn()=>$read($regenerated['token'],['auth_mode'=>'local']+$cfg)),
     'Accès distant non transférable aux comptes locaux');
 echo $n,' contrôles d’accès dont ',$m,' en échec.',PHP_EOL;
 exit($m===0?0:1);
}
