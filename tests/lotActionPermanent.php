<?php
declare(strict_types=1);
namespace CoproFinance;

// Le délai du lien simple est indépendant du maintien de l’iframe sur le site autorisé.
(static function (string $root): void {
    $dir=$root.'/task-permanent';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $site='https://wp.example.test';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'INTERNE','start'=>'2040-10-01','end'=>'2041-09-30']));
    $save=fn()=>$s->tx(fn()=>Records::save($cs,$year,['kind'=>'action','rev'=>0,'data'=>[
        'title'=>'Remplacer les lampes','priority'=>'Normale','owner'=>'INTERNE','status'=>'En cours']]));
    $save();
    $manage=fn(array $p)=>$s->tx(fn()=>ActionShare::manage($admin,$year,$p));
    $status=fn()=>$manage(['mode'=>'status']);
    $new=fn()=>['scope'=>'board','previous'=>$status()['id'],'exerciseRev'=>$s->year($year)['rev'],'hours'=>720,'embedOrigin'=>$site];
    $edit=fn()=>['scope'=>'board','previous'=>$status()['id'],'version'=>$status()['version'],'exerciseRev'=>$s->year($year)['rev']];
    $preview=fn(array $p)=>$manage(['mode'=>isset($p['hours'])?'preview':'previewUpdate']+$p);
    $approved=fn(array $p)=>['mode'=>isset($p['hours'])?'create':'update','confirm'=>true,'proof'=>$preview($p)['proof']]+$p;
    $create=fn()=>$manage($approved(['permanent'=>true]+$new()));
    $expire=fn()=>$s->run('UPDATE action_shares SET expires=? WHERE exercise=?',[time()-32*86400,$year]);
    $record=fn()=>$s->one('SELECT link_id,token_hash,expires FROM action_shares WHERE exercise=?',[$year]);
    $read=fn(array $link)=>ActionShare::read($s,$link['embedToken'],$link['linkId']);

    rejects(422,fn()=>$preview(['permanent'=>true,'embedOrigin'=>'']+$new()),'Le lien simple ne peut pas être permanent');
    rejects(422,fn()=>$preview(['permanent'=>true,'embedOrigin'=>'http://example.org']+$new()),'Pas de partage permanent en HTTP');
    rejects(422,fn()=>$preview(['permanent'=>'true']+$new()),'La permanence exige un choix booléen');
    rejects(422,fn()=>$preview(['permanent'=>true,'hours'=>0]+$new()),'Le lien simple conserve toujours une échéance');
    $initial=$approved($new());
    rejects(409,fn()=>$manage(['permanent'=>true]+$initial),'Aucune conversion en partage permanent après aperçu temporaire');
    $link=$manage($initial);
    $expected=$record();
    $make=$approved(['permanent'=>true,'live'=>true]+$edit());
    rejects(403,fn()=>ActionShare::manage($cs,$year,$make),'Le Conseil ne peut pas publier sans échéance');
    rejects(409,fn()=>$manage(['confirm'=>false]+$make),'La conversion nécessite une confirmation');
    rejects(409,fn()=>$manage(['permanent'=>false]+$make),'Le choix permanent est lié à l’aperçu');
    $changed=$manage($make);
    ok($changed['permanent'] && $changed['expires']===null && $changed['linkExpires']===$link['expires']
        && $record()===$expected,'Passage au permanent sans changement du code, du jeton ou de la durée du lien simple');
    $direct=ActionShare::read($s,$link['token']);
    ok(!isset($direct['permanent']) && $direct['expires']===$link['expires'],'Le lien simple reste temporaire');
    rejects(409,fn()=>$manage($make),'Une ancienne sélection ne peut écraser les nouveaux réglages');
    $expire();
    $save();
    $board=$read($link);
    ok($board['permanent'] && $board['expires']===null && $board['live'] && $board['snapshot']['counts']===[0,2,0]
        && !preg_match('/INTERNE|linkExpires|embedOrigin|selection|token_hash/',encode($board)),
        'Après échéance, le bilan intégré suit les changements sans exposer de détail privé');
    ok($status()['id']===$link['linkId'] && $status()['permanent'] && ActionShare::frameOrigin($s,$link['linkId'])===$site
        && ActionShare::indicator($s,$year,true)===['actionSharePermanent'=>true,'actionBoardLive'=>true],'Une iframe permanente reste administrable après échéance du lien simple');
    ok(ActionShare::indicator($s,$year,false)===['actionBoardLive'=>true],'Le Conseil voit le rappel de publication sans accès aux réglages');
    rejects(404,fn()=>ActionShare::read($s,$link['token']),'Le lien simple est expiré malgré la poursuite du suivi intégré');
    rejects(404,fn()=>ActionShare::read($s,$link['embedToken'],str_repeat('f',32)),'Un autre identifiant de cadre ne donne aucun accès');
    rejects(404,fn()=>ActionShare::read($s,str_repeat('0',64),$link['linkId']),'Le secret reste nécessaire pour un partage permanent');
    rejects(409,fn()=>$preview($edit()),'Un ancien client ne peut pas modifier la durée par omission');
    rejects(422,fn()=>$preview(['permanent'=>false]+$edit()),'Le retour au temporaire exige une durée explicite');
    rejects(422,fn()=>$preview(['permanent'=>false,'embedHours'=>999]+$edit()),'Les mêmes limites s’appliquent en revenant au temporaire');
    $return=$approved(['permanent'=>false,'embedHours'=>24]+$edit());
    rejects(409,fn()=>$manage(['embedHours'=>720]+$return),'Aucun changement de durée après aperçu');
    $start=time();
    $end=$manage($return)['expires'];
    ok($end>=$start+86400 && $end<=time()+86400 && $read($link)['expires']===$end
        && ActionShare::indicator($s,$year,true)===['actionShareUntil'=>$end],'Retour à une iframe de 24 heures avec le même code');
    rejects(404,fn()=>ActionShare::read($s,$link['token']),'Le retour au temporaire ne réactive pas un lien simple expiré');
    $manage($approved(['permanent'=>true]+$edit()));
    rejects(404,fn()=>ActionShare::read($s,$link['token']),'Une nouvelle conversion conserve le retrait du lien simple');
    $manage(['mode'=>'revoke','previous'=>$link['linkId'],'confirm'=>true]);
    rejects(404,fn()=>$read($link),'Arrêt immédiat de la lecture du bilan permanent');
    rejects(404,fn()=>ActionShare::frameOrigin($s,$link['linkId']),'Arrêt immédiat de l’intégration permanente');
    $temp=$manage($approved($new()));
    $late=$approved(['permanent'=>true]+$edit());
    $expire();
    rejects(409,fn()=>$manage($late),'Une iframe déjà expirée ne peut pas être convertie');
    ok($status()['id']==='' && !ActionShare::indicator($s,$year,true),'Aucun indicateur actif pour une intégration expirée');
    $permanent=$create();
    $expire();
    $save();
    $fixed=$read($permanent);
    ok($permanent['permanent'] && !isset($fixed['live']) && $fixed['snapshot']['counts']===[0,2,0],
        'Une nouvelle intégration permanente peut aussi conserver un bilan figé');
    $modules=Modules::settings($s);
    $modules['enabled']['action']=false;
    $s->tx(fn()=>Modules::save($admin,['confirm'=>true]+$modules));
    $modules=Modules::settings($s);
    $modules['enabled']['action']=true;
    $s->tx(fn()=>Modules::save($admin,['confirm'=>true]+$modules));
    rejects(404,fn()=>$read($permanent),'Désactiver puis réactiver Actions ne rétablit aucun accès permanent');
    $archive=$create();
    $s->tx(fn()=>$admin->transition($year,['rev'=>$s->year($year)['rev'],'state'=>'Archivé','confirm'=>true]));
    rejects(404,fn()=>$read($archive),'L’archivage ferme aussi les intégrations permanentes');
})($root);
