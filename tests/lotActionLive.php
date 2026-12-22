<?php
declare(strict_types=1);
namespace CoproFinance;

// Vérifier le suivi avec une ancienne iframe, puis avec un nouveau partage, sans publication réelle.
(static function (string $root): void {
    $dir=$root.'/task-live';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $origin='https://wp.example.test';
    foreach ([$year,'2041-2042'] as $exercise) {
        [$start,$end]=explode('-',$exercise);
        $s->tx(fn()=>$admin->create(['id'=>$exercise,'title'=>'INTERNE','start'=>$start.'-10-01','end'=>$end.'-09-30']));
    }
    $save=fn(array $data=[],array $item=[],?string $target=null)=>$s->tx(fn()=>Records::save($cs,$target??$year,
        $item+['kind'=>'action','rev'=>0,'data'=>$data+['title'=>'Hall','priority'=>'Normale','status'=>'À faire']]));
    $move=fn(bool $restore,array $item)=>$s->tx(fn()=>Records::moveAction($cs,$year,$item+[
        'confirm'=>true,'destination'=>$year,'exerciseRev'=>$s->year($year)['rev']],$restore));
    $manage=fn(array $p)=>$s->tx(fn()=>ActionShare::manage($admin,$year,$p));
    $status=fn()=>$manage(['mode'=>'status']);
    $create=fn(array $p)=>$manage(['mode'=>'create','confirm'=>true,'proof'=>$manage(['mode'=>'preview']+$p)['proof']]+$p);
    $record=fn()=>$s->one('SELECT link_id,token_hash,expires FROM action_shares WHERE exercise=?',[$year]);
    $one=$save();
    $two=$save();
    $outside=$save(['title'=>'AUTRE_EXERCICE'],[],'2041-2042');
    $card=fn(array $task)=>[['id'=>$task['id'],'label'=>'Hall']];
    $base=['scope'=>'board','previous'=>'','exerciseRev'=>$s->year($year)['rev'],'hours'=>24];
    $options=['embedOrigin'=>$origin]+$base;
    rejects(422,fn()=>$create(['live'=>true]+$base),'Aucun suivi automatique sans site autorisé');
    rejects(422,fn()=>$create(['live'=>'false']+$options),'Le suivi exige un booléen explicite');
    rejects(409,fn()=>$create(['cards'=>$card($outside),'live'=>true]+$options),'Pas de sélection dans un autre exercice');
    $link=$create($options);
    $original=$record();
    $read=fn()=>ActionShare::read($s,$link['token'],$link['linkId']);
    $direct=fn()=>ActionShare::read($s,$link['token']);
    $frozen=$direct()['snapshot'];
    $legacy=['year'=>$year,'counts'=>[2,0,0],'months'=>[],'cards'=>[['label'=>'Entrée','status'=>0]]];
    $oldFormat=$legacy+['embedOrigin'=>$origin];
    $s->run('UPDATE action_shares SET snapshot=? WHERE exercise=?',[encode($oldFormat),$year]);
    ok($status()['selection']===null && !isset($read()['live']) && $read()['snapshot']===$legacy,'Ancienne iframe figée par défaut');
    $oldFormat['selection']=['live'=>true,'calendar'=>true,'labels'=>[$one['id']=>'Entrée']];
    $s->run('UPDATE action_shares SET snapshot=? WHERE exercise=?',[encode($oldFormat),$year]);
    ok($read()['snapshot']===$legacy && $read()['live'] && $direct()['snapshot']===$legacy,
        'Les anciennes intégrations automatiques gardent uniquement leurs intitulés autorisés');
    $old=$status();
    $p=['previous'=>$old['id'],'version'=>$old['version'],'exerciseRev'=>$s->year($year)['rev'],
        'calendar'=>true,'live'=>true,'scope'=>'board'];
    $preview=$manage(['mode'=>'previewUpdate']+$p);
    ok($preview['snapshot']===$frozen && $read()['snapshot']===$legacy,'L’aperçu ne modifie aucun partage antérieur');
    $update=['mode'=>'update','confirm'=>true,'proof'=>$preview['proof']]+$p;
    rejects(403,fn()=>ActionShare::manage($cs,$year,$update),'Seul un administrateur peut activer le suivi');
    rejects(409,fn()=>$manage(['hours'=>720]+$update),'Durée impossible à prolonger sur le même lien');
    rejects(409,fn()=>$manage(['embedOrigin'=>'https://example.test']+$update),'Site impossible à changer sur le même lien');
    rejects(409,fn()=>$manage(['live'=>false]+$update),'Mode de suivi lié à l’aperçu');
    rejects(409,fn()=>$manage(['calendar'=>false]+$update),'Calendrier lié à l’aperçu même si aucune échéance');
    rejects(409,fn()=>$manage(['cards'=>$card($two)]+$update),'Impossible de substituer une carte de même statut après validation');
    $manage($update);
    ok($record()===$original && $read()['live']===true && $read()['snapshot']===$frozen,'Activation sans remplacer le lien ou le jeton');
    rejects(409,fn()=>$manage($update),'Modification concurrente de la sélection refusée');
    $changed=$save(['title'=>'Portail','description'=>'Vérifier la fermeture','owner'=>'INTERNE_RESP',
        'labels'=>'Accès','checklist'=>'[ ] INTERNE','status'=>'Terminé','due'=>'2041-04-15','pinned'=>true],$one);
    $added=$save(['title'=>'Éclairage','status'=>'En cours']);
    $color=fn($name,$count)=>$s->tx(fn()=>ActionLabels::manage($admin,$year,['mode'=>$count?'color':'create',
        'name'=>$name,'count'=>$count,'color'=>'#116655','confirm'=>true,'destination'=>$year,'exerciseRev'=>$s->year($year)['rev']]));
    $color('Accès',1);
    $color('INTERNE_INUTILISÉE',0);
    $live=$read();
    $current=$live['snapshot'];
    ok($current['stats']['undated']===2 && $current['stats']['late']===0 && $current['stats']['week']===0,'Les KPI publics excluent des retards les cartes terminées et sans date');
    $portal=['title'=>'Portail','status'=>2,'description'=>'Vérifier la fermeture','labels'=>[['name'=>'Accès','color'=>'#116655']]];
    ok($current['counts']===[1,1,1] && $current['months']===['2041-04'=>[0,0,1]] && $current['cards'][0]===$portal
        && count($current['cards'])===3 && in_array('Éclairage',array_column($current['cards'],'title'),true)
        && $status()['snapshot']===$current && $direct()['snapshot']===$frozen,
        'Chiffres, nouvelle carte, description et couleur à jour sur le site, lien simple figé');
    ok(!preg_match('/INTERNE|AUTRE_EXERCICE|2041-04-15|selection|embedOrigin|'.$one['id'].'|'.$added['id'].'/',encode($live)),
        'Aucune donnée interne, échéance précise ou clé de sélection dans le suivi');
    $opening=['embedView'=>'dashboard','version'=>$status()['version'],'exerciseRev'=>$s->year($year)['rev']]+$p;
    $beforeChange=$manage(['mode'=>'previewUpdate']+$opening);
    ok($beforeChange['viewOnly'] && $beforeChange['snapshot']===$current && $read()['embedView']==='board',
        'L’aperçu de la vue du site affiche les données à jour sans modifier le partage');
    $manage(['mode'=>'update','confirm'=>true,'proof'=>$beforeChange['proof']]+$opening);
    ok($read()['embedView']==='dashboard' && $read()['snapshot']===$current && $direct()['snapshot']===$frozen
        && !isset($direct()['embedView']) && $record()===$original,
        'Une nouvelle vue sur le site préserve le suivi, le code et l’instantané du lien simple');
    $removed=$move(false,$changed);
    $remaining=$read()['snapshot'];
    ok($remaining['counts']===[1,1,0] && !$remaining['months'] && count($remaining['cards'])===2 &&
        !str_contains(encode($remaining),'Portail'),'La corbeille retire la carte et son échéance');
    $move(false,$two);
    $move(false,$added);
    ok($read()['snapshot']['counts']===[0,0,0],'Tableau sans tâche active affiché avec des compteurs nuls');
    $restored=$move(true,$removed);
    ok($read()['snapshot']['cards']===[$portal],'La restauration retrouve la carte avec ses informations publiques');
    $freeze=['live'=>false,'version'=>$status()['version'],'exerciseRev'=>$s->year($year)['rev']]+$p;
    $seen=$manage(['mode'=>'previewUpdate']+$freeze);
    $manage(['mode'=>'update','confirm'=>true,'proof'=>$seen['proof']]+$freeze);
    $save(['status'=>'En cours'],$restored);
    ok(!isset($read()['live']) && $read()['snapshot']===$seen['snapshot'] && $direct()['snapshot']===$seen['snapshot']
        && $record()===$original,'Désactivation sans nouveau lien, sur le dernier aperçu validé');
    $manage(['mode'=>'revoke','previous'=>$link['linkId'],'confirm'=>true]);
    rejects(404,fn()=>$read(),'L’arrêt coupe aussi la consultation de l’iframe');
    rejects(409,fn()=>$create(['live'=>true,'calendar'=>false,'exerciseRev'=>$s->year($year)['rev']]+$options),
        'Un ancien formulaire sans calendrier doit afficher le nouvel aperçu');
    $new=$create(['live'=>true,'exerciseRev'=>$s->year($year)['rev']]+$options);
    $save(['due'=>'2041-08-25']);
    $current=ActionShare::read($s,$new['embedToken'],$new['linkId']);
    ok($current['live'] && $current['snapshot']['counts']===[1,1,0] && $current['snapshot']['months']===['2041-08'=>[1,0,0]]
        && count($current['snapshot']['cards'])===2,'Le calendrier est automatique à la création et suit les nouvelles tâches');
    for ($i=1;$i<=50;++$i) $save(['title'=>'Action '.$i]);
    ok(count(ActionShare::read($s,$new['embedToken'],$new['linkId'])['snapshot']['cards'])===52,'Le suivi inclut toutes les actions au-delà de 50');
    $s->run('UPDATE action_shares SET expires=0 WHERE exercise=?',[$year]);
    rejects(404,fn()=>ActionShare::read($s,$new['embedToken'],$new['linkId']),'Un suivi automatique expiré reste inaccessible');
})($root);
