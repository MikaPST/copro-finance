<?php
declare(strict_types=1);
namespace CoproFinance;

// Données fictives. Chaque service est exercé sous la transaction de l’API.
(static function (string $root): void {
    $dir=$root.'/task-carry';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2039-2040';
    $target='2040-2041';
    $later='2041-2042';
    $create=static fn($id)=>$s->tx(fn()=>$admin->create(['id'=>$id,'title'=>'Test '.$id,
        'start'=>substr($id,0,4).'-10-01','end'=>substr($id,5).'-09-30']));
    $create($year);
    $create($later);
    $save=static fn($id,$kind,$data,$edit=[])=>$s->tx(fn()=>Records::save($cs,$id,$edit+['kind'=>$kind,'data'=>$data,'rev'=>0]));
    $archive=static fn($id)=>$s->tx(fn()=>$admin->transition($id,['rev'=>$s->year($id)['rev'],'state'=>'Archivé','confirm'=>true]));
    $request=static fn($id)=>['source'=>$id,'sourceRev'=>$s->year($id)['rev']];
    $call=static fn($id,$p)=>$s->tx(fn()=>ActionCarry::apply($admin,$id,$p));
    $preview=static fn($id,$to)=>$call($id,$request($id)+['destination'=>$to]);
    $payload=static fn($id,$report)=>$request($id)+['confirm'=>true,'destination'=>$report['target']['id'],
        'destinationRev'=>$report['target']['rev'],'create'=>$report['target']['create'],
        'items'=>array_map(static fn($r)=>['id'=>$r['id'],'rev'=>$r['rev'],'due'=>$r['suggested']],$report['items'])];
    $linked=$save($year,'question',['title'=>'Sujet interne','category'=>'Test','priority'=>'Normale',
        'question'=>'Question de test','finding'=>'Constat','source'=>'Essai']);
    $expense=['category'=>'Eau','supplier'=>'Fictif','reference'=>'F-1','type'=>'Facture','amount'=>'15,27','source'=>'Test'];
    $save($year,'expense',['date'=>'2040-02-29']+$expense);
    $save($later,'expense',['date'=>'2042-02-28']+$expense);
    $before=Finance::totals($admin->view($later));
    $data=['title'=>'Collecter les prix','due'=>'2040-02-29','owner'=>'Commission','priority'=>'Haute','status'=>'En cours',
        'labels'=>"Devis\nEntretien",'checklist'=>"[x] Premier devis\n[ ] Comparer",'description'=>'Deux consultations'];
    $pdf=$dir.'/piece-test.pdf';
    file_put_contents($pdf,"%PDF-1.4\n% PIECE_TEST_REPORT\n%%EOF\n");
    $one=$s->tx(fn()=>ActionFiles::save($cs,$year,['kind'=>'action','rev'=>0,
        'data'=>$data+['question'=>$linked['id'],'carryOrigin'=>'Invalide'],'confirm'=>true,
        'exerciseRev'=>$s->year($year)['rev'],'destination'=>$year,'attachments'=>[['title'=>'Photographie fictive']]],[$pdf]));
    $two=$save($year,'action',['title'=>'Travail terminé','status'=>'Terminé','due'=>'2019-01-01']+$data);
    $save($year,'comment',['title'=>'Commentaire interne','action'=>$one['id']]);
    $initial=$request($year);
    $archive($year);
    rejects(409,fn()=>$call($year,$initial),'report refusé si la source a changé');
    rejects(403,fn()=>ActionCarry::apply($cs,$year,$request($year)),'report réservé aux administrateurs');
    $source=$admin->view($year);
    $report=$call($year,$request($year));
    ok($report['target']['id']===$target && $report['target']['create'] &&
        $report['target']['start']==='2040-10-01' && $report['target']['end']==='2041-09-30' &&
        $report['items'][0]['suggested']==='2041-02-28' && $report['items'][1]['suggested']==='2040-10-01' &&
        !$s->one('SELECT id FROM exercises WHERE id=?',[$target]),'aperçu sans écriture depuis une archive, année bissextile et ancienne échéance');
    ok(!str_contains(encode($report),'carryOrigin') && !str_contains(encode($report),$linked['id']) &&
        !str_contains(encode($report),$source['records']['document'][0]['id']) &&
        !str_contains(encode($report),'Commentaire interne'),'aucun lien privé ni commentaire dans le report');
    $p=$payload($year,$report);
    $p['items'][0]['due']='2041-03-15';
    $bad=$p;
    $bad['items'][1]['due']='2041-10-01';
    rejects(422,fn()=>$call($year,$bad),'échéance hors du brouillon refusée');
    $bad=$p;
    $bad['items'][1]['rev']++;
    rejects(409,fn()=>$call($year,$bad),'révision de chaque action contrôlée');
    $bad=$p;
    $bad['items'][1]=$bad['items'][0];
    rejects(409,fn()=>$call($year,$bad),'doublon dans la sélection refusé');
    $s->db->exec("CREATE TRIGGER carry_failure BEFORE INSERT ON records WHEN NEW.exercise='2040-2041'
        AND json_extract(NEW.data,'$.status')='Terminé' BEGIN SELECT RAISE(ABORT,'test report'); END");
    try {
        $call($year,$p);
        throw new \RuntimeException('Le second enregistrement devait échouer');
    } catch (\PDOException $e) {
        ok(str_contains($e->getMessage(),'test report') && !$s->one('SELECT id FROM exercises WHERE id=?',[$target]) &&
            !$s->one('SELECT id FROM records WHERE exercise=?',[$target]),'une erreur annule la création et les actions déjà insérées');
    }
    $s->db->exec('DROP TRIGGER carry_failure');
    $result=$call($year,$p);
    $view=$admin->view($target);
    $copy=array_values(array_filter($view['records']['action'],fn($r)=>$r['data']['status']==='En cours'))[0];
    $origin=$copy['data']['carryOrigin'];
    ok($result['created'] && $result['count']===2 && $view['exercise']['state']==='Brouillon' &&
        array_keys($view['records'])===['action'] && !$s->one('SELECT id FROM files WHERE exercise=?',[$target]) && $admin->view($year)===$source &&
        $copy['data']==['carryOrigin'=>$origin,'due'=>'2041-03-15']+$data &&
        $origin!=='Invalide' && array_column($preview($year,$target)['items'],'duplicate')===['Déjà reportée','Déjà reportée'],
        'report de deux actions avec statut et étapes, sans modification de l’archive');
    rejects(409,fn()=>$call($year,$p),'un ancien aperçu ne peut pas recréer le brouillon');
    $other=$payload($year,$preview($year,$later));
    $save($later,'action',['title'=>'Action du brouillon','due'=>'2042-04-04']+$data);
    rejects(409,fn()=>$call($year,$other),'report refusé si le brouillon de destination a changé');
    $edit=['id'=>$copy['id'],'rev'=>$copy['rev']];
    $edit=$save($target,'action',['title'=>'Action renommée','due'=>'2041-04-09','carryOrigin'=>'Tentative de remplacement']+$data,$edit);
    $move=static fn($restore,$rev)=>$s->tx(fn()=>Records::moveAction($cs,$target,[
        'id'=>$copy['id'],'rev'=>$rev,'confirm'=>true,'destination'=>$target,'exerciseRev'=>$s->year($target)['rev'],
    ],$restore));
    $deleted=$move(false,$edit['rev']);
    ok($preview($year,$target)['items'][0]['duplicate']==='Corbeille du brouillon','une action en corbeille ne peut pas être reportée deux fois');
    $move(true,$deleted['rev']);
    $after=$preview($year,$target);
    ok($after['items'][0]['duplicate']==='Déjà reportée' &&
        !str_contains(Exports::generate($admin,$target,'json')[1],$origin) &&
        !str_contains(Exports::generate($admin,$target,'csv')[1],$origin),'provenance préservée après édition et restauration, absente des exports ordinaires');
    rejects(409,fn()=>$call($year,$payload($year,$after)),'le serveur refuse un report déjà effectué');
    $toLater=$payload($target,$preview($target,$later));
    $toLater['items']=[$toLater['items'][0]];
    $call($target,$toLater);
    ok($preview($year,$later)['items'][0]['duplicate']==='Déjà reportée' &&
        Finance::totals($admin->view($later))===$before,'sélection partielle, provenance sur trois exercices et montants identiques');
    mkdir($dir.'/destination',0700);
    $restored=new Store($dir.'/destination',true);
    $restored->tx(fn()=>$restored->schema());
    $actor=new Portal($restored,$admin->user);
    $pair=sodium_crypto_box_keypair();
    $backup=Backups::create($s,base64_encode(sodium_crypto_box_publickey($pair)),[$year,$target]);
    $bundle=$dir.'/backups/'.$backup['file'];
    $check=ExerciseTransfer::import($restored,$bundle,$pair);
    ExerciseTransfer::import($restored,$bundle,$pair,$check['sha256']);
    $restoredPreview=$restored->tx(fn()=>ActionCarry::apply($actor,$year,['source'=>$year,'sourceRev'=>$restored->year($year)['rev']]));
    ok($restoredPreview['items'][0]['duplicate']==='Déjà reportée' &&
        in_array($origin,array_column(array_column($actor->view($target)['records']['action'],'data'),'carryOrigin'),true),
        'la sauvegarde chiffrée restaure les actions avec leur provenance et prévient un nouveau report');
    $archive($target);
    rejects(409,fn()=>$preview($year,$target),'aucun report dans un exercice archivé');
    $settings=Modules::settings($s);
    $s->tx(fn()=>Modules::save($admin,['rev'=>$settings['rev'],'enabled'=>['action'=>false]+$settings['enabled'],'confirm'=>true]));
    rejects(403,fn()=>$call($year,$request($year)),'report désactivé avec le module Actions');
})($root);
