<?php
namespace CoproFinance;
$dates=[
    ['id'=>'2041-2042','start'=>'2041-10-01','end'=>'2042-09-30'],
    ['id'=>'2040-2041','start'=>'2040-10-01','end'=>'2041-09-30']
];
ok(Finance::activePeriod($dates,'2040-12-13')==='2040-2041','le futur budget ne masque pas la période en cours');
ok(Finance::activePeriod($dates,'2041-09-30')==='2040-2041' && Finance::activePeriod($dates,'2041-10-01')==='2041-2042','passage à la date réelle de clôture');
ok(Finance::activePeriod([],'2041-10-01')==='' && Finance::activePeriod($dates,'2044-12-01')==='2041-2042','repli sur une période visible uniquement');
ok(Finance::cents('1 234,56')===123456 && Finance::cents('-0,01')===-1,'conversion exacte des euros');
rejects(422,fn()=>Finance::cents('1,005'),'fraction de centime refusée');
ok(Finance::variance(0,0)['percent']===null && Finance::variance(null,100)['delta']===null && Finance::variance(110,100)['percent']==='10,00','écarts, budget nul et absence');
$record=fn($kind,$data,$id=null,$rev=0)=>$s->tx(fn()=>Records::save($c,$year,['kind'=>$kind,'data'=>$data,'id'=>$id,'rev'=>$rev]));
$base=['category'=>'Eau','date'=>'2040-09-01','amount'=>'10,25','source'=>'test'];
$record('budget',$base+['version'=>'Révisé']);
$expense=$base+['supplier'=>'Entreprise fictive','type'=>'Facture','reference'=>'F-1'];
$record('expense',$expense);
$reallocation=array_replace($expense,['accountCode'=>'60201500','type'=>'Régularisation','garageShare'=>true,'amount'=>'-1,50']);
ok(Records::validate($s,$year,'expense',$reallocation)['garageShare']===true,'réaffectation au sous-compte du parking');
rejects(422,fn()=>Records::validate($s,$year,'expense',array_replace($expense,['accountCode'=>'602'])),'compte incomplet');
rejects(422,fn()=>Records::validate($s,$year,'expense',array_replace($reallocation,['accountCode'=>'60101000'])),'réaffectation des garages hors parking');
$record('expense',array_replace($expense,['type'=>'Avoir','amount'=>'-0,05','reference'=>'A-1']));
$record('expense',array_replace($expense,['type'=>'Provision','amount'=>'5','reference'=>'P-1']));
rejects(409,fn()=>$record('expense',$expense),'facture dupliquée');
ok(Finance::totals($a->view($year))['delta']===-5,'avoir compté et provision exclue');
$doc=$a->view($year)['records']['document'][0];
$record('document',array_replace($doc['data'],['share'=>true]),$doc['id'],1);
$transition($a,'En validation');
$transition($a,'Publié');
ok(is_file(Vault::resolve($s,$year,$r->view($year),'prive.pdf')),'partage explicite d’une version');
rejects(403,fn()=>$record('document',$doc['data'],$doc['id'],2),'une fiche ne permet pas de rouvrir sans autorisation');
$transition($a,'Brouillon');
$record('document',$doc['data'],$doc['id'],2);
ok(isset($r->view($year)['records']['document']),'pièce publiée figée');
