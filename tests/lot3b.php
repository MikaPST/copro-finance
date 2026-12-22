<?php
namespace CoproFinance;
$csv=$root.'/fixture.csv';
$matrix=[['category','amount','version','source','date'],['Test','20,15','Initial','valeur','2040-09-10']];
file_put_contents($csv,Sheets::csv($matrix));
$xlsx=$root.'/fixture.xlsx';
file_put_contents($xlsx,Sheets::xlsx($matrix));
ok(Sheets::read($xlsx,'xlsx')===$matrix && Sheets::read($csv,'csv')===$matrix,'aller-retour CSV et XLSX');
ok(str_contains(Sheets::csv([['=x']]),"'=x"),'neutralisation des formules');
$params=['kind'=>'budget','format'=>'csv'];
$apply=fn($p,$path)=>$s->tx(fn()=>Imports::prepare($a,$year,$path,$p,true));
$preview=Imports::prepare($a,$year,$csv,$params);
$confirmed=$params+['token'=>$preview['token'],'confirm'=>true];
$applied=$apply($confirmed,$csv);
ok($applied['count']===1 && $apply($confirmed,$csv)['already'],'import confirmé et idempotent');
$s->tx(fn()=>Imports::undo($a,$year,$applied['batch']));
ok(count($a->view($year)['records']['budget'])===1,'annulation de lot');
$correction=$root.'/correction.json';
$payload=Exports::effective($a->view($year));
$payload['items'][0]['answer']='réponse corrigée';
file_put_contents($correction,encode($payload));
$preview=Imports::prepare($a,$year,$correction,['format'=>'json']);
ok(count($preview['changes'])===1,'différence JSON V3 isolée');
$save($editor,'1:answer','plus récente',9);
rejects(409,fn()=>$apply(['format'=>'json','token'=>$preview['token'],'confirm'=>true],$correction),'aperçu périmé');
foreach (['json','csv','xlsx','zip','minutes','summary','report'] as $fmt) {
    [$ext,$body]=Exports::generate($r,$year,$fmt);
    if ($ext==='zip'||$ext==='xlsx') {
        $path=$root.'/export.'.$ext;
        file_put_contents($path,$body);
        $z=new \ZipArchive();
        $z->open($path);
        $body='';
        for ($i=0;$i<$z->numFiles;++$i) $body.=$z->getFromIndex($i);
        $z->close();
    }
    ok(strlen($body)>100 && !str_contains($body,'SECRET') && !str_contains($body,'plus récente'),'export filtré '.$fmt);
}
