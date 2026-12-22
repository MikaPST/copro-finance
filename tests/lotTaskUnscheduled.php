<?php
declare(strict_types=1);
namespace CoproFinance;

(static function (string $root): void {
    $dir=$root.'/task-dates';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test des échéances','start'=>'2040-10-01','end'=>'2041-09-30']));
    $task=['title'=>'À planifier','status'=>'À faire','priority'=>'Haute','labels'=>"Accès\nEntretien"];
    $save=static fn($data)=>$s->tx(fn()=>Records::save($admin,$year,['kind'=>'action','data'=>$data,'rev'=>0]));
    $save($task+['due'=>'','owner'=>'']);
    $sum=TaskReport::summary($admin->view($year));
    ok($sum['undated']['total']===1 && $sum['open']===1 && $sum['high']===1 && $sum['late']===0 &&
        $sum['owners'][0]['name']==='Non attribuée' && count($sum['labels'])===2,'Action à planifier incluse au bilan sans retard');
    rejects(422,fn()=>$save($task+['due'=>'2041-02-31']),'Une date renseignée doit être valide');
    $rev=$s->year($year)['rev'];
    $preview=$s->tx(fn()=>ActionShare::manage($admin,$year,['mode'=>'preview','exerciseRev'=>$rev,
        'previous'=>'','hours'=>1,'calendar'=>true,'scope'=>'board']))['snapshot'];
    ok($preview['counts']===[1,0,0] && !$preview['months'],'Partage sans mois fictif pour les actions sans échéance');
    $request=['source'=>$year,'sourceRev'=>$rev];
    $plan=$s->tx(fn()=>ActionCarry::apply($admin,$year,$request));
    $item=$plan['items'][0];
    $target=$plan['target'];
    $s->tx(fn()=>ActionCarry::apply($admin,$year,$request+['destination'=>$target['id'],
        'destinationRev'=>$target['rev'],'create'=>true,'confirm'=>true,
        'items'=>[['id'=>$item['id'],'rev'=>$item['rev'],'due'=>$item['suggested']]]]));
    $copy=$admin->view($target['id'])['records']['action'][0]['data'];
    ok($item['suggested']==='' && !isset($copy['due']) && !isset($copy['owner']) && $copy['title']===$task['title'],
        'Report sans inventer ni échéance ni responsable');
})($root);
