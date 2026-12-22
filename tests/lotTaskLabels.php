<?php
declare(strict_types=1);
namespace CoproFinance;

(static function (string $root): void {
    $dir=$root.'/task-labels';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test actions','start'=>'2040-10-01','end'=>'2041-09-30']));
    $base=['title'=>'Contrôler la facture','due'=>'2041-05-01','owner'=>'Commission','priority'=>'Normale','status'=>'À faire'];
    $save=static fn(array $data,array $edit=[])=>$s->tx(fn()=>Records::save($cs,$year,$edit+['kind'=>'action','data'=>$data,'rev'=>0]));
    $read=static fn()=>$cs->view($year)['records']['action'][0]['data'];
    $row=$save($base+['description'=>"  Devis\r\net conditions   ",'labels'=>"  Énergie ,  ÉNERGIE ; Bâtiment    A\n",
        'checklist'=>" [X]  Lire devis\r\n Appeler fournisseur\n- [ ] Joindre la facture"]);
    $d=$read();
    ok($d['description']==="Devis\net conditions" && $d['labels']==="Énergie\nBâtiment A" &&
        $d['checklist']==="[x] Lire devis\n[ ] Appeler fournisseur\n[ ] Joindre la facture",
        'normalisation des étiquettes, de la description et des étapes');
    $row=$save(['status'=>'En cours']+$base,$row);
    ok($read()==['status'=>'En cours']+$d,
        'déplacer avec un formulaire ancien préserve les champs facultatifs');
    foreach ([
        ['labels'=>implode(',',range(1,13))],['labels'=>str_repeat('É',41)],['labels'=>['format invalide']],
        ['checklist'=>implode("\n",range(1,41))],['checklist'=>'[x] '],['checklist'=>str_repeat('x',161)],
        ['description'=>str_repeat('a',2001)],['description'=>"mot\0interdit"],
    ] as $invalid) rejects(422,fn()=>$save($base+$invalid,$row),'détail d’action invalide refusé');
    ok($read()['labels']===$d['labels'],'aucune modification partielle après un refus');
    $save($base+['description'=>'','labels'=>'','checklist'=>''],$row);
    ok($read()==$base,'effacement volontaire des trois champs facultatifs');
})($root);
