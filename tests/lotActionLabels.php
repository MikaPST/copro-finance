<?php
declare(strict_types=1);
namespace CoproFinance;

(static function (string $root): void {
    $dir=$root.'/action-label-catalog';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $reader=new Portal($s,new Identity(3,['copro_finance_coproprietaire']));
    $year='2040-2041';
    $other='2041-2042';
    foreach ([$year,$other] as $id) $s->tx(fn()=>$admin->create(['id'=>$id,'title'=>'Tableau '.$id,
        'start'=>substr($id,0,4).'-10-01','end'=>substr($id,5).'-09-30']));
    $info=fn($y)=>array_column(ActionLabels::catalog($s,$y),null,'name');
    $request=fn($y,$mode,$name,$color='',$count=0)=>['mode'=>$mode,'destination'=>$y,'exerciseRev'=>$s->year($y)['rev'],
        'name'=>$name,'color'=>$color,'count'=>$count,'confirm'=>true];
    $manage=fn($p,$y=null)=>$s->tx(fn()=>ActionLabels::manage($cs,$y??$year,$p));
    $new=$request($year,'create','  Espaces  verts ','#12ab34');
    rejects(403,fn()=>ActionLabels::manage($reader,$year,$new),'Pas de gestion des étiquettes pour un lecteur');
    rejects(409,fn()=>$manage(['destination'=>$other]+$new),'Pas de modification sur un autre exercice');
    rejects(422,fn()=>$manage(['color'=>'#fff;display:none']+$new),'Couleur libre strictement validée');
    rejects(422,fn()=>$manage(['name'=>'Entretien,Visite']+$new),'Un seul nom par étiquette');
    rejects(400,fn()=>$manage(['confirm'=>false]+$new),'Confirmation obligatoire');
    $manage($new);
    ok($info($year)['Espaces verts']['count']===0 && !$info($other),'Création sans carte et portée annuelle');
    rejects(409,fn()=>$manage($request($year,'create','espaces VERTS')),'Pas de nouvelle étiquette en double');
    $task=['title'=>'Contrôler le portail','priority'=>'Basse','status'=>'À faire','description'=>'Notes internes',
        'checklist'=>'[x] Vérifier','pinned'=>true,'labels'=>"Accès\nÉlectricité"];
    $save=fn($data,$edit=[])=>$s->tx(fn()=>Records::save($cs,$year,$edit+['kind'=>'action','data'=>$data,'rev'=>0]));
    rejects(422,fn()=>$save(['pinned'=>'true']+$task),'Épingle booléenne exigée');
    $one=$save($task);
    $legacy=$task;
    unset($legacy['pinned'],$legacy['labels']);
    $one=$save($legacy,$one);
    $two=$save(['title'=>'Visite','labels'=>'ACCÈS']+$task);
    $read=fn($id)=>decode($s->one("SELECT data FROM records WHERE kind='action' AND exercise=? AND id=?",[$year,$id])['data']);
    ok($read($one['id'])==$task,'Épingle et étiquettes préservées à l’édition depuis un ancien formulaire');
    $stale=$request($year,'delete','Accès','',2);
    $manage($request($year,'color','ACCÈS','#DAAA00',2));
    $manage($request($year,'color','Électricité','#146085',1));
    rejects(409,fn()=>$manage($stale),'Aperçu de suppression devenu obsolète');
    $manage($request($other,'create','Accès','#ae0022'),$other);
    $requestCarry=['source'=>$year,'sourceRev'=>$s->year($year)['rev'],'destination'=>$other];
    $plan=$s->tx(fn()=>ActionCarry::apply($admin,$year,$requestCarry));
    $s->tx(fn()=>ActionCarry::apply($admin,$year,$requestCarry+['confirm'=>true,'destinationRev'=>$plan['target']['rev'],
        'create'=>false,'items'=>[$one+['due'=>'']]]));
    $target=$info($other);
    ok($target['Accès']['color']==='#ae0022' && $target['Électricité']['color']==='#146085' &&
        !isset($target['Espaces verts']) && $admin->view($other)['records']['action'][0]['data']['pinned'],
        'Report des épingles et des teintes utiles sans écraser celles du nouvel exercice');
    $move=fn($restore,$item)=>$s->tx(fn()=>Records::moveAction($cs,$year,$item+[
        'confirm'=>true,'destination'=>$year,'exerciseRev'=>$s->year($year)['rev']],$restore));
    $removed=$move(false,$two);
    $labels=$info($year);
    ok($labels['Accès']['color']==='#daaa00' && $labels['Accès']['count']===2 &&
        $labels['Accès']['trashed']===1,'Total concordant y compris la corbeille');
    $before=Finance::totals($admin->view($year));
    $delete=$request($year,'delete','accès','',2);
    rejects(409,fn()=>$manage(['count'=>1]+$delete),'Aucune suppression avec un mauvais nombre de cartes');
    $s->db->exec("CREATE TRIGGER label_failure BEFORE DELETE ON action_labels
        BEGIN SELECT RAISE(ABORT,'arrêt simulé'); END");
    try {
        $manage($delete);
        throw new \RuntimeException('Échec transactionnel attendu');
    } catch (\PDOException $e) {
        ok(str_contains($e->getMessage(),'arrêt simulé') && $labels===$info($year) &&
            $delete['exerciseRev']===$s->year($year)['rev'],'Un échec de suppression préserve toutes les cartes et leurs révisions');
    }
    $s->db->exec('DROP TRIGGER label_failure');
    $manage($delete);
    $remaining=$read($one['id']);
    ok($remaining==array_replace($task,['labels'=>'Électricité']),
        'Retrait ciblé, conservation de l’épingle, des notes et des étapes');
    ok(Finance::totals($admin->view($year))===$before && !isset($info($year)['Accès']) && $info($other)===$target,
        'Suppression limitée à l’exercice et montants préservés');
    rejects(409,fn()=>$move(true,$removed),'La révision antérieure au retrait est refusée');
    $move(true,['id'=>$two['id'],'rev'=>$s->one("SELECT rev FROM records WHERE exercise=? AND id=?",[$year,$two['id']])['rev']]);
    ok(!isset($read($two['id'])['labels']) && count($admin->view($year)['records']['action'])===2,
        'Restauration sans réapparition de l’étiquette supprimée');
    $manage($request($year,'delete','Espaces verts'));
    ok(count($info($year))===1,'Suppression d’une étiquette inutilisée');
    $pair=sodium_crypto_box_keypair();
    $backup=Backups::create($s,base64_encode(sodium_crypto_box_publickey($pair)),[$year]);
    $bundle=$dir.'/backups/'.$backup['file'];
    mkdir($dir.'/destination',0700);
    $restored=new Store($dir.'/destination',true);
    $restored->tx(fn()=>$restored->schema());
    $preview=ExerciseTransfer::import($restored,$bundle,$pair);
    ExerciseTransfer::import($restored,$bundle,$pair,$preview['sha256']);
    ok(ActionLabels::catalog($restored,$year)===ActionLabels::catalog($s,$year) && !ActionLabels::catalog($restored,$other),
        'La sauvegarde restaure uniquement les couleurs de l’exercice choisi');
    // Exercice d’une installation sans catalogue, comme une sauvegarde antérieure à la migration 014.
    mkdir($dir.'/older',0700);
    $older=new Store($dir.'/older',true);
    $older->tx(fn()=>$older->schema());
    $older->db->exec("DROP TABLE action_labels; DELETE FROM schema_migrations WHERE version='014.sql'");
    $owner=new Portal($older,$admin->user);
    $older->tx(fn()=>$owner->create(['id'=>$other,'title'=>'Test','start'=>'2041-10-01','end'=>'2042-09-30']));
    $older->tx(fn()=>Records::save($owner,$other,['kind'=>'action','data'=>$legacy+['labels'=>'Entretien'],'rev'=>0]));
    $oldBackup=Backups::create($older,base64_encode(sodium_crypto_box_publickey($pair)),[$other]);
    $oldBundle=$older->root.'/backups/'.$oldBackup['file'];
    $oldPreview=ExerciseTransfer::import($restored,$oldBundle,$pair);
    ExerciseTransfer::import($restored,$oldBundle,$pair,$oldPreview['sha256']);
    ok(ActionLabels::catalog($restored,$other)===[['name'=>'Entretien','color'=>'','count'=>1,'trashed'=>0]],
        'Les étiquettes d’une ancienne sauvegarde restent disponibles avec la couleur automatique');
    $s->tx(fn()=>$admin->transition($year,['state'=>'Archivé','rev'=>$s->year($year)['rev'],'confirm'=>true]));
    rejects(403,fn()=>$manage($request($year,'delete','Électricité','',1)),'Étiquettes figées sur les archives');
    $settings=Modules::settings($s);
    $s->tx(fn()=>Modules::save($admin,['rev'=>$settings['rev'],'enabled'=>['action'=>false]+$settings['enabled'],'confirm'=>true]));
    rejects(403,fn()=>$manage($request($other,'create','Nouvelle'),$other),'Respect de la désactivation du module Actions');
})($root);
