<?php
declare(strict_types=1);
namespace CoproFinance;

// Deux liens simultanés sur une base fictive pour vérifier l’association identifiant, secret et origine.
(static function (string $root): void {
    $dir=$root.'/task-embed';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $other=new Portal($s,new Identity(2,['administrator']));
    $cs=new Portal($s,new Identity(3,['copro_finance_conseil_syndical']));
    $first='2040-2041';
    $second='2041-2042';
    foreach ([$first,$second] as $year) {
        [$start,$end]=explode('-',$year);
        $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'TEST_INTERNE','start'=>$start.'-10-01','end'=>$end.'-09-30']));
        $s->tx(fn()=>Records::save($cs,$year,['kind'=>'action','rev'=>0,'data'=>[
            'title'=>'Travaux du hall','owner'=>'INTERNE','priority'=>'Normale','due'=>$end.'-02-01','status'=>'À faire']]));
    }
    $manage=fn(string $year,array $p)=>$s->tx(fn()=>ActionShare::manage($admin,$year,$p));
    $status=fn(string $year)=>$manage($year,['mode'=>'status']);
    $base=fn(string $year)=>['scope'=>'board','hours'=>24,'previous'=>$status($year)['id'],'exerciseRev'=>$s->year($year)['rev']];
    $preview=fn(string $year,array $p)=>$manage($year,['mode'=>'preview']+$p);
    $create=fn(string $year,array $p)=>$manage($year,['mode'=>'create','confirm'=>true,
        'proof'=>$preview($year,$p)['proof']]+$p);
    $args=$base($first);
    $plain=$create($first,$args);
    ok($plain['embedOrigin']==='' && $status($first)['embedOrigin']==='','intégration désactivée par défaut');
    rejects(404,fn()=>ActionShare::frameOrigin($s,$plain['linkId']),'un lien classique ne permet pas l’intégration');
    rejects(404,fn()=>ActionShare::read($s,$plain['token'],$plain['linkId']),'lecture intégrée interdite sans autorisation');
    $args=$base($first);
    foreach ([
        null,false,[],'*','https:','//site.example','http://site.example','https://*.example','https://site.example:*',
        'https://admin@site.example','https://site.example/wordpress','https://site.example?foo','https://site.example#token',
        'https://site.example\@autre.example','https://site.example,https://autre.example','https://site.example https://autre.example',
        'https://site.example;frame-src','https://site.example%0a','https://site.example:0','https://site.example:65536',
        'https://site..example','https://-site.example','https://site.example.','https://127.1','https://0x7f000001',
        'https://'.str_repeat('a',64).'.example',"https://site.example\r\nX-Frame-Options: DENY","https://site.example\n"
    ] as $i=>$bad) {
        rejects(422,fn()=>$preview($first,['embedOrigin'=>$bad]+$args),'origine d’intégration invalide n°'.($i+1));
    }
    $origin='https://actualites.example.test';
    $choice=['embedOrigin'=>'HTTPS://Actualites.Example.Test:443/']+$args;
    $image=str_repeat('a',64);
    rejects(403,fn()=>ActionShare::manage($cs,$first,['mode'=>'photoChoices']),'Sélection des photos réservée à l’administration');
    rejects(403,fn()=>ActionShare::manage($cs,$first,['mode'=>'photo','key'=>$image]),'Aperçus des photos réservés à l’administration');
    rejects(422,fn()=>$preview($first,['photos'=>[$image]]+$args),'Aucune photo sur le lien simple');
    rejects(422,fn()=>$preview($first,['embedView'=>'dashboard','embedSwitch'=>false,'photos'=>[$image]]+$choice),'Aucune photo sur les seuls KPI');
    rejects(422,fn()=>$preview($first,['photos'=>['/document.pdf']]+$choice),'Seules les clés opaques sont acceptées');
    rejects(409,fn()=>$preview($first,['photos'=>[$image]]+$choice),'Une photo non liée à une action ne peut pas être partagée');
    rejects(422,fn()=>$preview($first,['embedView'=>'dashboard']+$args),'Pas de vue d’intégration sur un lien simple');
    rejects(422,fn()=>$preview($first,['embedSwitch'=>false]+$args),'Pas de navigation à régler sur un lien simple');
    foreach ([null,'false',0,1,[]] as $bad) {
        rejects(422,fn()=>$preview($first,['embedSwitch'=>$bad]+$choice),'Choix de navigation strictement booléen');
    }
    foreach ([null,1,false,'','table','https://autre.example',['dashboard']] as $invalid) {
        rejects(422,fn()=>$preview($first,['embedView'=>$invalid]+$choice),'Seules les deux vues intégrées sont acceptées');
    }
    $seen=$preview($first,$choice);
    ok($seen['embedView']==='board','Le Kanban est la vue initiale si le choix est omis');
    ok($seen['embedOrigin']===$origin && !isset($seen['snapshot']['embedOrigin']),'origine canonique séparée du contenu public');
    $apply=['mode'=>'create','proof'=>$seen['proof'],'confirm'=>true]+$choice;
    rejects(409,fn()=>$manage($first,['embedSwitch'=>false]+$apply),'La navigation fait partie de l’aperçu validé');
    rejects(409,fn()=>$manage($first,['embedView'=>'dashboard']+$apply),'La vue du site ne change pas après aperçu');
    rejects(409,fn()=>$manage($first,['embedOrigin'=>'https://autre.example']+$apply),'impossible de changer le site après aperçu');
    rejects(409,fn()=>$manage($first,['embedOrigin'=>'']+$apply),'désactivation à confirmer dans un nouvel aperçu');
    rejects(409,fn()=>ActionShare::manage($other,$first,$apply),'aperçu lié au compte administrateur');
    rejects(403,fn()=>ActionShare::manage($cs,$first,['mode'=>'status']),'origine non communiquée au Conseil');
    $link=$manage($first,$apply);
    $id=$link['linkId'];
    $token=$link['token'];
    ok(preg_match('/^[a-f0-9]{32}$/D',$id)===1 && $id===$status($first)['id'] && $status($first)['embedOrigin']===$origin
        && ActionShare::frameOrigin($s,$id)===$origin,'l’identifiant du lien retrouve uniquement son origine autorisée');
    $public=ActionShare::read($s,$link['embedToken'],$id);
    rejects(404,fn()=>ActionShare::read($s,$token,null,$image),'Un lien simple ne permet pas de lire une photo');
    rejects(404,fn()=>ActionShare::read($s,$link['embedToken'],$id,$image),'Une iframe ne donne pas accès aux photos non autorisées');
    ok($link['embedToken']!==$token && $public['embedSwitch']===true && !$status($first)['sharedAccess']
        && !str_contains(encode($s->all('SELECT * FROM action_shares')),$link['embedToken']),
        'Accès distincts au site et au lien, aucun secret en clair');
    rejects(404,fn()=>ActionShare::read($s,$token,$id),'Le lien simple ne permet pas de suivre les modifications du site');
    rejects(404,fn()=>ActionShare::read($s,$link['embedToken']),'L’accès intégré ne permet pas de récupérer le lien simple');
    ok($public['embedView']==='board' && !isset(ActionShare::read($s,$token)['embedView']),
        'Le réglage de la vue concerne uniquement l’intégration');
    ok($public['snapshot']===$seen['snapshot'] && $public['snapshot']===ActionShare::read($s,$token)['snapshot']
        && !preg_match('/INTERNE|embedOrigin|actualites|'.$id.'|'.$token.'/',encode($public)),
        'mêmes chiffres avec ou sans intégration, sans identifiant, origine, secret ni données privées');
    $b=$create($second,['embedOrigin'=>'https://wp.example.test:8443']+$base($second));
    $s->tx(fn()=>Records::save($cs,$second,['kind'=>'action','rev'=>0,'data'=>[
        'title'=>'INTERNE après partage','status'=>'À faire','priority'=>'Basse']]));
    $edit=['scope'=>'board','previous'=>$b['linkId'],'version'=>$status($second)['version'],
        'exerciseRev'=>$s->year($second)['rev'],'embedView'=>'dashboard'];
    $checked=$manage($second,['mode'=>'previewUpdate']+$edit);
    ok($checked['viewOnly'] && $checked['embedView']==='dashboard' && count($checked['snapshot']['cards'])===1,
        'La prévisualisation d’un changement de vue garde l’instantané figé');
    $edit+=['mode'=>'update','confirm'=>true,'proof'=>$checked['proof']];
    rejects(409,fn()=>$manage($second,['embedView'=>'board']+$edit),'Le changement de vue nécessite son propre aperçu');
    $manage($second,$edit);
    $iframe=ActionShare::read($s,$b['embedToken'],$b['linkId']);
    $simple=ActionShare::read($s,$b['token']);
    ok($status($second)['selection']['embedView']==='dashboard' && $iframe['embedView']==='dashboard'
        && !isset($simple['embedView']) && $simple['snapshot']===$iframe['snapshot']
        && $iframe['expires']===$b['expires'] && !str_contains(encode($iframe),'INTERNE'),
        'Le même code ouvre le bilan figé sans diffuser la nouvelle tâche ni modifier le lien simple');
    rejects(409,fn()=>$manage($second,$edit),'Un ancien formulaire ne peut écraser la nouvelle vue');
    unset($edit['embedView'],$edit['proof'],$edit['mode']);
    $edit['version']=$status($second)['version'];
    ok($manage($second,['mode'=>'previewUpdate']+$edit)['embedView']==='dashboard',
        'Une mise à jour sans choix conserve la vue active');
    $adjust=static function(array $changes)use($manage,$status,$second,$edit):array{
        $options=$changes+['version'=>$status($second)['version']]+$edit;
        $seen=$manage($second,['mode'=>'previewUpdate']+$options);
        $manage($second,['mode'=>'update','proof'=>$seen['proof']]+$options);
        return $seen['snapshot'];
    };
    $limited=$adjust(['embedSwitch'=>false]);
    ok($limited['scope']==='dashboard' && $limited['counts']===[1,0,0] && $limited['tagTotals']===[]
        && !preg_match('/cards|Travaux du hall|INTERNE/',encode($limited))
        && ActionShare::read($s,$b['embedToken'],$b['linkId'])['snapshot']===$limited
        && $status($second)['selection']['embedSwitch']===false,'Le bilan seul conserve les totaux figés sans les fiches');
    ok($adjust(['embedSwitch'=>true])===$simple['snapshot']
        && ActionShare::read($s,$b['token'])['snapshot']===$simple['snapshot'],
        'Les deux vues retrouvent les mêmes données sans réactualiser les tâches');
    $liveOnly=$adjust(['embedSwitch'=>false,'live'=>true]);
    ok($liveOnly['counts']===[2,0,0] && !str_contains(encode($liveOnly),'INTERNE')
        && ActionShare::read($s,$b['embedToken'],$b['linkId'])['snapshot']===$liveOnly
        && ActionShare::read($s,$b['token'])['snapshot']===$simple['snapshot'],
        'La mise en suivi du bilan seul ne transmet aucune nouvelle fiche au lien simple');
    ok(ActionShare::frameOrigin($s,$b['linkId'])==='https://wp.example.test:8443','le port HTTPS explicite reste obligatoire');
    rejects(404,fn()=>ActionShare::read($s,$link['embedToken'],$b['linkId']),'jeton et identifiant de deux bilans distincts');
    rejects(404,fn()=>ActionShare::read($s,$id,$id),'un identifiant public ne donne pas les données');
    rejects(404,fn()=>ActionShare::frameOrigin($s,''),'identifiant vide');
    rejects(404,fn()=>ActionShare::frameOrigin($s,$token),'le secret ne sert pas d’identifiant');
    $stored=decode($s->one('SELECT snapshot FROM action_shares WHERE exercise=?',[$first])['snapshot']);
    $set=fn(array $body)=>$s->run('UPDATE action_shares SET snapshot=? WHERE exercise=?',[encode($body),$first]);
    unset($stored['selection']['embedView'],$stored['selection']['embedSwitch'],$stored['embedTokenHash']);
    $set($stored);
    ok(ActionShare::read($s,$token,$id)['embedView']==='board','Les codes existants gardent le Kanban');
    $oldChoice=['scope'=>'board','previous'=>$id,'version'=>$status($first)['version'],
        'exerciseRev'=>$s->year($first)['rev'],'embedSwitch'=>false,'embedView'=>'dashboard'];
    $oldPreview=$manage($first,['mode'=>'previewUpdate']+$oldChoice);
    ok($oldPreview['sharedAccess'] && $oldPreview['snapshot']['scope']==='dashboard','Avertissement avant de limiter les deux accès historiques');
    $manage($first,['mode'=>'update','confirm'=>true,'proof'=>$oldPreview['proof']]+$oldChoice);
    ok(ActionShare::read($s,$token)['snapshot']===$oldPreview['snapshot']
        && ActionShare::read($s,$token,$id)['snapshot']===$oldPreview['snapshot']
        && !isset($oldPreview['snapshot']['cards']),'Un même accès historique donne toujours la même vue restreinte');
    unset($stored['embedOrigin']);
    $set($stored);
    ok(ActionShare::read($s,$token)['snapshot']===$seen['snapshot'],'ancien lien accessible en consultation normale');
    rejects(404,fn()=>ActionShare::frameOrigin($s,$id),'ancien instantané fermé aux intégrations');
    $set($stored+['embedOrigin'=>'https://*.example.test']);
    rejects(404,fn()=>ActionShare::frameOrigin($s,$id),'origine relue et contrôlée avant l’en-tête CSP');
    rejects(404,fn()=>ActionShare::read($s,$token,$id),'origine invalide refusée aussi au POST');
    $set($stored+['embedOrigin'=>$origin]);
    $manage($first,['mode'=>'revoke','previous'=>$id,'confirm'=>true]);
    rejects(404,fn()=>ActionShare::frameOrigin($s,$id),'révocation du cadre');
    rejects(404,fn()=>ActionShare::read($s,$token,$id),'révocation du contenu intégré');
    $renew=fn()=>$create($first,['embedOrigin'=>$origin]+$base($first));
    $expired=$renew();
    $s->run('UPDATE action_shares SET expires=0 WHERE exercise=?',[$first]);
    rejects(404,fn()=>ActionShare::frameOrigin($s,$expired['linkId']),'cadre expiré refusé');
    rejects(404,fn()=>ActionShare::read($s,$expired['embedToken'],$expired['linkId']),'contenu intégré expiré refusé');
    $disabled=$renew();
    $s->tx(fn()=>$admin->transition($second,['state'=>'Archivé','rev'=>$s->year($second)['rev'],'confirm'=>true]));
    rejects(404,fn()=>ActionShare::frameOrigin($s,$b['linkId']),'aucun cadre sur un exercice archivé');
    $modules=Modules::settings($s);
    $modules['enabled']['action']=false;
    $s->tx(fn()=>Modules::save($admin,['confirm'=>true]+$modules));
    rejects(404,fn()=>ActionShare::frameOrigin($s,$disabled['linkId']),'aucun cadre si le module Actions est désactivé');
})($root);
