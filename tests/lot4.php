<?php
namespace CoproFinance;
$action=$record('action',['title'=>'Action de test','owner'=>'Conseil','due'=>'2020-01-02','status'=>'À faire','priority'=>'Haute','question'=>'1']);
$record('comment',['question'=>'1','title'=>'SECRET_COMMENT']);
rejects(403,fn()=>Collaboration::history($c,$year,'events',1),'journal réservé');
$events=Collaboration::history($a,$year,'events',1)['rows'];
$event=current(array_filter($events,fn($x)=>$x['target']==='field:1:answer'));
$restore=['mode'=>'events','seq'=>$event['seq'],'side'=>'before','rev'=>$event['current'],'confirm'=>true];
$s->tx(fn()=>Collaboration::restore($a,$year,$restore));
ok($a->view($year)['fields']['1:answer']['rev']===11,'restauration tracée');
rejects(409,fn()=>$s->tx(fn()=>Collaboration::restore($a,$year,$restore)),'restauration obsolète');
$task=fn()=>Collaboration::cron($s,['mail'=>false],fn()=>[1,2],fn()=>throw new \RuntimeException('Envoi inattendu'));
ok($task()['count']===2 && $task()['count']===0,'rappels dédupliqués sans envoi');
rejects(403,fn()=>Collaboration::notices($r,$year,'notifications',[]),'rappels internes');
ok(!str_contains(encode(Publication::filter($a->view($year))),'SECRET_COMMENT'),'commentaires privés');
