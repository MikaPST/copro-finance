<?php
declare(strict_types=1);
namespace CoproFinance;

// Documents fictifs dans un coffre distinct, y compris les refus après écriture d’un premier fichier.
(static function (string $root): void {
    $dir=$root.'/action-files';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $reader=new Portal($s,new Identity(3,['copro_finance_coproprietaire']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test des pièces','start'=>'2040-10-01','end'=>'2041-09-30']));
    $rev=fn()=>$s->year($year)['rev'];
    $state=fn()=>[$s->year($year),$s->all('SELECT * FROM files'),$s->all('SELECT * FROM records'),
        $s->all('SELECT * FROM events'),$s->all('SELECT * FROM audit'),glob($dir.'/vault/*')];
    $paths=[];
    foreach (range(0,7) as $i) {
        $paths[]=$path=$dir.'/piece-'.$i.'.pdf';
        file_put_contents($path,"%PDF-1.4\n% PIECE_TEST_$i\n%%EOF\n");
    }
    $invalid=$dir.'/invalide.pdf';
    file_put_contents($invalid,'Texte sans PDF');
    $data=['title'=>'Action de test','owner'=>'Conseil','due'=>'2041-04-04','status'=>'À faire','priority'=>'Normale'];
    $payload=fn(array $files)=>['kind'=>'action','data'=>$data,'rev'=>0,'exerciseRev'=>$rev(),'destination'=>$year,
        'confirm'=>true,'attachments'=>array_map(fn($path)=>['title'=>'TEST_INTERNE '.basename($path)],$files)];
    $save=fn(Portal $who,array $files,array $changes=[])=>$s->tx(fn()=>ActionFiles::save($who,$year,$changes+$payload($files),$files));
    $initial=$state();
    $one=[$paths[0]];
    rejects(403,fn()=>$save($reader,$one),'les copropriétaires ne joignent pas de fichier aux actions');
    rejects(400,fn()=>$save($cs,$one,['confirm'=>false]),'contrôle explicite des pièces jointes');
    rejects(409,fn()=>$save($cs,$one,['exerciseRev'=>0]),'exercice modifié avant le dépôt');
    rejects(409,fn()=>$save($cs,$one,['destination'=>'2039-2040']),'autre exercice refusé');
    rejects(422,fn()=>$save($cs,$one,['kind'=>'expense']),'aucune dépense via le dépôt de pièces');
    rejects(422,fn()=>$save($cs,[]),'aucun fichier reçu');
    rejects(422,fn()=>$save($cs,$one,['attachments'=>[]]),'métadonnées et fichiers en nombre différent');
    rejects(422,fn()=>$save($cs,array_slice($paths,0,6)),'six pièces refusées');
    $tooBig=$dir.'/volumineux.pdf';
    $h=fopen($tooBig,'wb');
    ftruncate($h,Vault::MAX);
    fclose($h);
    rejects(413,fn()=>$save($cs,[$paths[0],$tooBig]),'20 Mio cumulés dépassés');
    rejects(422,fn()=>$save($cs,[$paths[0],$invalid]),'format de la deuxième pièce refusé');
    rejects(422,fn()=>$save($cs,$one,['data'=>['title'=>'']+$data]),'validation finale de l’action après dépôt du PDF');
    rejects(409,fn()=>$save($cs,[$paths[0],$paths[0]]),'même pièce déposée deux fois dans le lot');
    ok($state()===$initial,'aucun fichier, document, événement ni révision résiduelle après refus');

    $before=Finance::totals($cs->view($year));
    $created=$save($cs,array_slice($paths,0,5));
    $v=$cs->view($year);
    $task=$v['records']['action'][0];
    $docs=array_column($v['records']['document'],'data','id');
    $refs=$task['data']['references'];
    ok($created===['id'=>$task['id'],'rev'=>1] && count($refs)===5 && count($docs)===5 &&
        Finance::totals($v)===$before,'cinq pièces jointes à une seule action sans modifier les chiffres');
    foreach ($refs as $i=>$ref) {
        $doc=$docs[$ref['document']];
        $file=Vault::resolve($s,$year,$v,$ref['document'],$ref['file'],true);
        ok($doc['share']===false && $doc['title']==='TEST_INTERNE '.basename($paths[$i]) && $ref['page']===1 &&
            $doc['file']===$ref['file'] && file_get_contents($file)===file_get_contents($paths[$i]),
            'pièce privée liée à la bonne version dans l’ordre choisi');
    }
    $snapshot=$state();
    rejects(409,fn()=>$save($cs,[$paths[5]],['rev'=>0]+$created),'révision d’action périmée');
    $many=array_fill(0,25,$refs[0]);
    rejects(422,fn()=>$save($cs,[$paths[5]],['data'=>['references'=>$many]+$data]+$created),'la limite de 25 inclut les pièces déjà associées');
    try {
        $save($cs,[$paths[5],$paths[0]],$created);
        throw new \RuntimeException('Doublon existant accepté');
    } catch (Problem $e) {
        ok($e->getCode()===409 && ($e->details['duplicate']['id']??null)===$refs[0]['document'] && $state()===$snapshot,
            'seule la version courante est proposée en cas de doublon et le lot entier est annulé');
    }
    $updated=$save($admin,[$paths[5]],$created);
    $newRefs=$cs->view($year)['records']['action'][0]['data']['references'];
    ok($updated===['id'=>$created['id'],'rev'=>2] && count($newRefs)===6 && array_slice($newRefs,0,5)===$refs,
        'modification par l’administrateur sans perte des anciennes pièces');
    $options=Modules::settings($s);
    $options['enabled']['action']=false;
    $s->tx(fn()=>Modules::save($admin,['confirm'=>true]+$options));
    rejects(403,fn()=>$save($cs,[$paths[6]],$updated),'pièce refusée si les actions sont désactivées');
    $options=Modules::settings($s);
    $options['enabled']['action']=true;
    $s->tx(fn()=>Modules::save($admin,['confirm'=>true]+$options));
    $docId=$refs[0]['document'];
    $s->tx(fn()=>Records::save($cs,$year,['kind'=>'document','id'=>$docId,'rev'=>1,'data'=>$docs[$docId]],$paths[6]));
    $s->tx(fn()=>DocumentLibrary::restrict($admin,$year,['destination'=>$year,'exerciseRev'=>$rev(),'confirm'=>true,
        'id'=>$refs[1]['document'],'file'=>$refs[1]['file'],'rev'=>1]));
    foreach ([$paths[0],$paths[1]] as $obsolete) {
        try {
            $save($cs,[$obsolete],$updated);
            throw new \RuntimeException('Ancienne version ou pièce signalée acceptée');
        } catch (Problem $e) {
            ok($e->getCode()===409 && !isset($e->details['duplicate']),'aucune invitation à lier une version remplacée ou signalée');
        }
    }
    $transition=fn(string $to)=>$s->tx(fn()=>$admin->transition($year,['rev'=>$rev(),'state'=>$to,'confirm'=>true]));
    $transition('En validation');
    $transition('Publié');
    $public=$reader->view($year);
    ok(empty($public['records']['action']) && empty($public['records']['document']) && !str_contains(encode($public),'TEST_INTERNE'),
        'la publication ne transmet ni action ni pièce interne');
    rejects(404,fn()=>Vault::resolve($s,$year,$public,$refs[2]['document'],$refs[2]['file']),'aucun accès direct au PDF interne');
    $transition('Archivé');
    rejects(403,fn()=>$save($admin,[$paths[7]],$updated),'pièces interdites sur une archive');
})($root);
