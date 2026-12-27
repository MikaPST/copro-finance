<?php
declare(strict_types=1);

use CoproFinance\Connect\{Access, Admin, Authority, Departures, Link, ProfileIds};

/** Deux administrateurs WordPress et un site fictifs. Aucun envoi réel. */
(static function () {
    global $connectUser, $connectUsers, $connectOptions, $connectMeta, $connectHooks, $connectMail, $connectElevated,
        $client, $basic, $errors, $jwk, $wpdb, $connectDeactivate, $connectReadError;
    $saved = [$connectOptions, $connectMeta, $connectUser, $_POST];
    $connectUser = 1;
    $principal = login()['access_token'];
    $roles = static fn(string $token) => directoryRequest($token, ['op'=>'roles'])->body['authority'];
    $row = static fn(string $token, int $id) => array_column(directoryRequest($token,['op'=>'members'])->body['members'], null, 'id')[$id];
    $profile = static fn(string $token, int $id, string $choice) => [
        'op'=>'adminProfile', 'id'=>$id, 'profile'=>$choice, 'stamp'=>$row($token,$id)['stamp'],
    ];
    $policy = static fn(string $token, string $default, bool $notify = false) => [
        'op'=>'adminPolicy', 'revision'=>$roles($token)['revision'], 'defaultProfile'=>$default, 'notify'=>$notify,
    ];
    $transfer = static fn(string $token, int $id) => ['op'=>'transfer','id'=>$id,'stamp'=>$row($token,$id)['stamp']];
    $inspect = static fn(int $id) => callProvider('principal',['op'=>'inspect','id'=>$id],$basic);
    $recover = static fn(int $id,string $stamp) => callProvider('principal',['op'=>'recover','id'=>$id,'stamp'=>$stamp],$basic);
    $apply = static fn(string $token,string $review) => directoryRequest($token,['op'=>'apply','review'=>$review,'confirm'=>true]);
    $self = $roles($principal);
    check($self['self']===1 && $self['state']==='principal' && $self['defaultProfile']===''
        && !$self['notify'] && strlen($self['revision'])===64,'Premier créateur titulaire, politique fermée');
    check($row($principal,1)['principal'] && !$row($principal,1)['canAssign'], 'Titulaire protégé dans le portail');
    $second = $row($principal,6);
    check($second['wpAdmin'] && !$second['principal'] && $second['canAssign'] && !$second['canEdit']
        && $second['adminChoice']==='inherit' && $second['profile']==='', 'Aucun accès automatique pour un autre administrateur');
    check(directoryRequest($principal,$profile($principal,1,''))->status===403, 'Aucun retrait de soi-même');
    check(directoryRequest($principal,$transfer($principal,6))->status===403, 'Transfert direct interdit vers un compte non habilité');
    check(directoryRequest($principal,$profile($principal,3,'administrator'))->status===403, 'Pas de promotion d’un copropriétaire');
    check(directoryRequest($principal,$policy($principal,ProfileIds::MANAGER))->status===422, 'Pas de règle générale Syndic');
    check(directoryRequest($principal,$profile($principal,6,'bad'))->status===422, 'Profil inconnu refusé');
    check(directoryRequest($principal,['op'=>'claim','revision'=>$self['revision']])->status===403, 'Impossible de revendiquer une liaison gérée');
    check(callProvider('principal',['op'=>'inspect','id'=>'6'])->status===401, 'Récupération uniquement par le serveur authentifié');
    check(callProvider('principal',['op'=>'inspect','id'=>'06'],$basic)->status===400
        && callProvider('principal',['op'=>'inspect','id'=>'6','extra'=>'x'],$basic)->status===400, 'Paramètres stricts de récupération');
    check($inspect(2)->status===403, 'Cible non administratrice refusée');
    $probe = $inspect(6)->body;
    check(!$probe['available'] && !$probe['current'] && $recover(6,$probe['stamp'])->status===403, 'Récupération impossible en présence du titulaire');
    check($inspect(1)->body['current'] && !$inspect(1)->body['available'], 'Seul le titulaire actif est identifiable pour une resynchronisation');
    $connectUser = 6;
    check(str_contains(authorize()->location,'error=access_denied'), 'Connexion secondaire non autorisée');
    $denyWp = static function() use (&$errors,$jwk,&$connectUsers,$client) {
        $errors->messages=[];
        $_POST=['cfc_profile_nonce'=>wp_create_nonce('copro-finance-connect:profile-6:'.$jwk['kid']),'cfc_profile'=>'administrator'];
        Admin::checkProfile($errors,true,$connectUsers[6]);
        Admin::saveProfile(6);
        check($errors->messages===['cfc_denied'],'Aucune auto-autorisation même avec un nonce WordPress valide');
        $errors->messages=[];
        refused(fn()=>Access::allow(6,$client,'administrator'),'Le droit administratif ne passe pas par une fiche WordPress');
        ob_start();
        Admin::profile($connectUsers[6]);
        check(ob_get_clean()==='', 'Formulaire absent des profils sensibles');
        $screen=screen();
        check(str_contains($screen,'administrateur principal') && !str_contains($screen,'<form')
            && !str_contains($screen,$client) && !str_contains($screen,PORTAL), 'Aucune adresse, action ni clé sur l’écran réservé');
        foreach (['rotate','disable'] as $action) {
            $_POST=['cfc_action'=>$action,'cfc_nonce'=>wp_create_nonce('copro-finance-connect:'.$action.':'.$jwk['kid']),'cfc_confirm'=>'yes'];
            refused(fn()=>Admin::load(),'Écriture sur la liaison principale interdite');
        }
        refused(fn()=>Link::rotate(),'Rotation de la liaison interdite');
        refused(fn()=>Link::disable(),'Suppression de la liaison interdite');
    };
    $denyWp();
    $connectUser = 1;

    // Une mise à jour ne désigne jamais le premier visiteur. La désignation conserve la session du seul titulaire.
    $legacy = Link::settings();
    unset($legacy['administration']);
    update_option('copro_finance_connect_v1',$legacy,false);
    $connectUser = 6;
    $denyWp();
    Access::prepareGrant(6,$client,'administrator',null);
    $legacyToken = login()['access_token'];
    check(userinfo($legacyToken)->body['copro_authority']==='legacy'
        && $roles($legacyToken)['state']==='legacy' && Link::settings()===$legacy, 'Ancienne liaison inchangée à la connexion');
    check(!$inspect(6)->body['available'] && !$inspect(6)->body['current'], 'Pas de récupération si une ancienne autorisation reste valide');
    check(directoryRequest($legacyToken,$policy($legacyToken,ProfileIds::COUNCIL))->status===403, 'Désignation préalable obligatoire');
    $claim = ['op'=>'claim','revision'=>$roles($legacyToken)['revision']];
    $waiting = directoryRequest($legacyToken,$claim)->body['review'];
    $connectUser = 1;
    $claimed = directoryApply($principal,$claim);
    check($claimed->status===200 && $claimed->body['applied']==='claim' && $claimed->body['id']===1
        && $claimed->body['sub']===Access::subject(1) && $claimed->body['profile']==='administrator'
        && $claimed->body['defaultProfile']==='' && !$claimed->body['notify'], 'Migration confirmée par le titulaire');
    check($roles($principal)['state']==='principal' && userinfo($principal)->body['copro_authority']==='principal'
        && userinfo($legacyToken)->status===401 && $apply($legacyToken,$waiting)->status===403, 'Anciennes délégations et demandes concurrentes révoquées');
    $connectUser = 6;
    check(str_contains(authorize()->location,'error=access_denied'), 'Reconnexion impossible après la migration');
    $connectUser = 1;
    $stale = directoryRequest($principal,$profile($principal,6,'administrator'))->body['review'];
    $connectUsers[6]->display_name='Autre nom fictif';
    check($apply($principal,$stale)->status===409, 'Nouvel aperçu obligatoire si le compte a changé');
    $connectUsers[6]->display_name='Compte fictif 6';
    check($apply($principal,$stale)->status===409, 'Ticket périmé sans nouvelle tentative');
    $pending = directoryRequest($principal,$profile($principal,6,ProfileIds::COUNCIL))->body['review'];
    check(!$row($principal,6)['profile'], 'Lecture et aperçu sans effet');
    $accepted = $apply($principal,$pending);
    check($accepted->status===200 && $accepted->body['profile']===ProfileIds::COUNCIL && $accepted->body['sub']===Access::subject(6)
        && $apply($principal,$pending)->status===409, 'Affectation au Conseil avec confirmation à usage unique');
    $connectUser = 6;
    $asCouncil = login()['access_token'];
    $sub = Access::subject(6);
    check(userinfo($asCouncil)->body['copro_role']===ProfileIds::COUNCIL
        && !isset(userinfo($asCouncil)->body['copro_authority']) && directoryRequest($asCouncil,['op'=>'roles'])->status===403,
        'Profil Conseil limité, malgré les droits WordPress');
    $connectUser = 1;
    $contacts = ['purpose'=>'contacts','accounts'=>'6:'.$sub];
    $binding = membership($contacts)->body['bindings'][0];
    check($binding['role']===ProfileIds::COUNCIL, 'Le carnet reçoit le profil indépendant');
    foreach ([ProfileIds::MANAGER,ProfileIds::OWNER] as $choice) {
        $result=directoryApply($principal,$profile($principal,6,$choice));
        check($result->status===200 && $result->body['profile']===$choice && $result->body['sub']===$sub,
            'Profil dissocié sans changement de sujet');
        check(userinfo($asCouncil)->status===401 && membership($contacts)->body['bindings'][0]['version']!==$binding['version'],
            'Ancienne session et génération de partage caduques');
        $connectUser = 6;
        check(userinfo(login()['access_token'])->body['copro_role']===$choice,'Profil réellement appliqué à la connexion');
        $connectUser = 1;
    }
    // Règle des administrateurs, y compris les capacités hors rôle natif et la notification facultative.
    $connectMail = [];
    Authority::roleChanged(6);
    check(!$connectMail,'Notification désactivée initialement');
    $oldPolicy = $policy($principal,ProfileIds::OWNER);
    check(directoryApply($principal,$policy($principal,'administrator',true))->status===200
        && directoryRequest($principal,$oldPolicy)->status===409, 'Révision de politique obligatoire');
    check($row($principal,6)['profile']===ProfileIds::OWNER, 'Une affectation individuelle reste prioritaire');
    check(in_array([Authority::class,'roleChanged'],$connectHooks['set_user_role'],true)
        && in_array([Authority::class,'capabilitiesChanged'],$connectHooks['updated_user_meta'],true), 'Surveillance des rôles et capacités');
    $connectElevated = 5;
    Authority::capabilitiesChanged(1,5,'wp_2_capabilities');
    check(!$connectMail, 'Pas de notification d’un autre site');
    $testLogo=base64_decode('iVBORw0KGgoAAAANSUhEUgAAABIAAAASCAIAAADZrBkAAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAG0lEQVQokWNUWd/EQDpgIkPPqLZRbaPa6KoNAG1zAXnVd8X0AAAAAElFTkSuQmCC');
    $GLOBALS['testMailBrand']=['name'=>'Jardins & Lumière','theme'=>'lavande','logo'=>base64_encode($testLogo)];
    Authority::capabilitiesChanged(1,5,'wp_capabilities');
    Authority::roleChanged(5);
    check(count($connectMail)===1 && $connectMail[0]['to']==='compte1@example.test'
        && !str_contains($connectMail[0]['message'],'@example.test') && !str_contains($connectMail[0]['message'],$client), 'Notification unique au titulaire sans données du profil ni secret');
    $alert=$connectMail[0];
    check(str_starts_with($alert['subject'],'Jardins & Lumière · ') && str_contains($alert['message'],'Jardins &amp; Lumière')
        && str_contains($alert['message'],'#3F315F') && str_contains($alert['message'],'#CCB2F3')
        && str_contains($alert['message'],'cid:copro-access') && str_contains($alert['message'],'cid:copro-logo')
        && $alert['assets']['copro-logo']===hash('sha256',$testLogo)
        && $alert['assets']['copro-access']===hash_file('sha256',dirname(__DIR__).'/wordpress-integration/copro-finance-connect/images/mail-access-lavande.png')
        && str_contains($alert['alt'],'n° 5') && !str_contains($alert['alt'],'<')
        && $alert['headers']===['Content-Type: text/html; charset=UTF-8']
        && empty($GLOBALS['connectHooks']['phpmailer_init']), 'Identité, illustration, texte et retrait du filtre de Connect');
    check(count($GLOBALS['brandRequests'])===1 && $GLOBALS['brandRequests'][0][0]===PORTAL.'/?action=wordpressMailBrand'
        && $GLOBALS['brandRequests'][0][1]['redirection']===0 && $GLOBALS['brandRequests'][0][1]['sslverify']===true
        && $GLOBALS['brandRequests'][0][1]['cookies']===[] && !str_contains(json_encode($GLOBALS['brandRequests']),$client),
        'Identité publique lue uniquement depuis le portail lié, sans donnée de compte');
    $GLOBALS['testMailBrand']=['name'=>"Nom\r\nBcc: tiers",'theme'=>'../','logo'=>''];
    $testSettings=['portal'=>PORTAL,'client_id'=>$client];
    \CoproFinance\Connect\AdminNotice::send('admin@example.test',11,$testSettings);
    check($connectMail[1]['subject']===$alert['subject'] && $connectMail[1]['assets']===$alert['assets'],
        'Conserver la dernière identité vérifiée de cette liaison en cas de réponse incorrecte');
    \CoproFinance\Connect\AdminNotice::send('admin@example.test',11,['client_id'=>'autre']+$testSettings);
    check(str_starts_with($connectMail[2]['subject'],'Copro Finance · ') && !str_contains($connectMail[2]['subject'],'Bcc'),
        'Aucune réutilisation de la charte d’un autre portail');
    unset($GLOBALS['testMailBrand']);
    check($row($principal,5)['wpAdmin'] && !$row($principal,5)['canEdit'] && $row($principal,5)['profile']==='',
        'Capacité manage_options protégée même sans rôle administrateur natif');
    check(directoryRequest($principal,$profile($principal,5,'administrator'))->status===422,'Rôle natif exigé pour administrer');
    $connectElevated = 0;
    Authority::roleChanged(5);
    check(!$row($principal,5)['wpAdmin'], 'Disparition de la capacité individuelle');
    Access::exclude(5,$client,true);
    $connectUsers[5]->roles=['administrator'];
    Access::revoke(5);
    $excluded=$row($principal,5);
    check($excluded['wpAdmin'] && !$excluded['canEdit'] && !$excluded['canAssign']
        && $excluded['source']==='excluded' && $excluded['profile']===''
        && directoryRequest($principal,$profile($principal,5,'administrator'))->status===403,
        'Une exclusion antérieure reste prioritaire après une promotion WordPress');
    $connectUsers[5]->roles=['comite'];
    Access::exclude(5,$client,false);
    check(directoryApply($principal,$profile($principal,6,''))->body['profile']===''
        && !membership($contacts)->body['bindings'], 'Exclusion spécifique prioritaire sur la règle générale');
    $connectUsers[6]->roles=['comite'];
    Access::revoke(6);
    check($row($principal,6)['formerAdmin'] && $row($principal,6)['profile']===''
        && !$row($principal,6)['canEdit'] && $row($principal,6)['canAssign'], 'Exclusion explicite conservée après rétrogradation');
    check(directoryRequest($principal,$profile($principal,6,ProfileIds::OWNER))->status===422,
        'Un compte rétrogradé doit revenir aux règles ordinaires');
    $connectUsers[6]->roles=['administrator'];
    Access::revoke(6);
    $connectUser=6;
    check(str_contains(authorize()->location,'error=access_denied'), 'Aucune réactivation en retrouvant le rôle administrateur');
    $connectUser=1;
    $connectUsers[6]->roles=['comite'];
    check(directoryApply($principal,$profile($principal,6,'inherit'))->body['profile']===ProfileIds::COUNCIL
        && !$row($principal,6)['wpAdmin'], 'Retour explicite à la règle ordinaire après rétrogradation');
    $connectUsers[6]->roles=['administrator'];
    check(directoryApply($principal,$profile($principal,6,''))->body['profile']==='', 'Refus indépendant du profil par défaut');
    check(directoryApply($principal,$profile($principal,6,'inherit'))->body['profile']==='administrator',
        'Le titulaire peut revenir au réglage général');
    $connectUser=6;
    $inherited=login()['access_token'];
    check(userinfo($inherited)->body['copro_authority']==='delegate', 'Administrateur hérité sans autorité principale');
    $connectUser=1;
    check(directoryRequest($principal,$transfer($principal,6))->status===403, 'Un accès hérité ne suffit pas pour transférer');
    check(directoryApply($principal,$policy($principal,''))->status===200 && userinfo($inherited)->status===401,
        'Retour au réglage fermé et révocation sans délai');
    check(directoryApply($principal,$policy($principal,ProfileIds::OWNER))->status===200
        && $row($principal,6)['profile']===ProfileIds::OWNER, 'Règle générale copropriétaire');
    check(directoryApply($principal,$policy($principal,ProfileIds::COUNCIL))->status===200
        && $row($principal,6)['profile']===ProfileIds::COUNCIL, 'Règle générale Conseil');
    check(directoryApply($principal,$profile($principal,6,ProfileIds::OWNER))->status===200, 'Limitation individuelle sous une règle plus large');
    $connectUsers[6]->roles=['comite'];
    Access::revoke(6);
    $connectUsers[6]->roles=['administrator'];
    Access::revoke(6);
    check($row($principal,6)['profile']==='' && !$row($principal,6)['formerAdmin'],
        'La perte puis la réattribution du rôle ne rend pas les droits de la règle plus large');
    check(directoryApply($principal,$profile($principal,6,'administrator'))->status===200, 'Délégation explicite');
    $connectUser=6;
    $delegate=login()['access_token'];
    $binding=membership(['purpose'=>'mcp','wp_id'=>6,'sub'=>$sub,'binding'=>'version'])->body;
    check($roles($delegate)['state']==='delegate' && userinfo($delegate)->body['copro_authority']==='delegate'
        && $binding['copro_authority']==='delegate', 'Délégation identifiée sur les trois points de contrôle');
    $denyWp();
    check(!$row($delegate,1)['canAssign'] && !$row($delegate,6)['canAssign']
        && directoryRequest($delegate,$policy($delegate,'administrator'))->status===403
        && directoryRequest($delegate,$profile($delegate,1,''))->status===403
        && directoryRequest($delegate,$transfer($delegate,6))->status===403, 'Un délégué ne peut modifier les pouvoirs ou le titulaire');
    $connectUser=1;
    $transferResult=directoryApply($principal,$transfer($principal,6));
    check($transferResult->status===200 && $transferResult->body['applied']==='transfer'
        && $transferResult->body['profile']==='administrator' && $transferResult->body['sub']===$sub, 'Transfert délibéré vers la délégation individuelle');
    check(userinfo($principal)->status===401 && userinfo($delegate)->status===401
        && str_contains(authorize()->location,'error=access_denied'), 'Le transfert invalide les deux sessions et ferme l’accès de l’ancien titulaire');
    $connectUser=6;
    $newPrincipal=login()['access_token'];
    check($roles($newPrincipal)['state']==='principal' && userinfo($newPrincipal)->body['version']!==$binding['version']
        && $row($newPrincipal,1)['adminChoice']==='' && Authority::canConfigure(), 'Liaison récupérée après reconnexion avec nouvelle version');
    check($inspect(6)->body['current'] && !$inspect(1)->body['current'], 'Resynchronisation possible pour le seul bénéficiaire du transfert');
    $connectUser=1;
    refused(fn()=>Link::rotate(), 'L’ancien titulaire ne contrôle plus la liaison');
    check(!$inspect(1)->body['available'], 'Pas de récupération possible si le nouveau titulaire est actif');
    $connectUser=6;
    check(directoryApply($newPrincipal,$policy($newPrincipal,''))->status===200,'Préparation de la perte du titulaire');
    Access::revoke(6);
    check(!$inspect(6)->body['current'], 'Un ancien accès révoqué ne permet aucune resynchronisation');
    $connectReadError='indisponible';
    check(!$inspect(1)->body['available'], 'Une erreur de lecture ne permet jamais une récupération');
    unset($GLOBALS['connectReadError']);
    $wpdb->last_error='';
    $connectUser=0;
    $available = $inspect(1)->body;
    check($available['available'] && $available['id']===1 && strlen($available['stamp'])===64
        && $available['sub']===Access::subject(1), 'Inspection sans session d’une liaison orpheline');
    check($recover(1,str_repeat('0',64))->status===409,'Empreinte de récupération obligatoire');
    $recovery = $recover(1,$available['stamp']);
    check($recovery->status===200 && $recovery->body['applied']==='recover' && $recovery->body['id']===1
        && $recovery->body['profile']==='administrator' && $recovery->body['defaultProfile']===''
        && !$recovery->body['notify'] && !$inspect(6)->body['available'] && $inspect(1)->body['current'], 'Récupération réservée au client, titulaire unique et politique fermée');
    $connectUser=1;
    $principal=login()['access_token'];
    check(directoryApply($principal,$profile($principal,6,'administrator'))->status===200, 'Nouvelle délégation après récupération');
    check(directoryApply($principal,$policy($principal,'administrator'))->status===200,'Droits hérités pour les nouveaux comptes');
    $connectUser=6;
    $token=login()['access_token'];
    $oldSubject=Access::subject(6);
    $connectUsers[6]->user_status=1;
    Departures::suspended(6);
    $connectUsers[6]->user_status=0;
    check(userinfo($token)->status===401 && str_contains(authorize()->location,'error=access_denied')
        && !str_contains(json_encode(Link::settings()['administration']),$oldSubject), 'Sujet suspendu supprimé et accès fermé à la réactivation');
    $retired=Access::subject(6);
    unset($connectMeta[6]);
    check(userinfo($token)->status===401 && str_contains(authorize()->location,'error=access_denied'),
        'Un identifiant WordPress réutilisé ne reprend jamais le profil attribué');
    $connectUser=1;
    check(directoryApply($principal,$policy($principal,''))->status===200,'Désactivation des accès hérités après la suspension');
    Authority::retire(6,$retired);
    check(!isset(Link::settings()['administration']['choices'][6]),'Départ confirmé, sujet de l’ancienne délégation effacé');
    $connectUser=6;
    $current=Link::settings();
    ($connectDeactivate)();
    check(Link::settings()===$current,'Une désactivation par un tiers ne réinitialise pas le titulaire');
    $retired=Access::subject(1);
    unset($connectMeta[1]);
    Authority::retire(1,$retired);
    check($inspect(6)->body['available'] && !str_contains(json_encode(Link::settings()['administration']),$retired),
        'Titulaire supprimé, ressource récupérable uniquement via le client confidentiel');
    update_option('copro_finance_connect_v1',$legacy,false);
    $legacyProbe=$inspect(6)->body;
    check($legacyProbe['available'] && !$legacyProbe['current'] && $recover(6,$legacyProbe['stamp'])->status===200,
        'Récupération d’une ancienne liaison sans aucun administrateur valide');
    [$connectOptions, $connectMeta, $connectUser, $_POST] = $saved;
})();
