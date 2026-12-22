<?php
declare(strict_types=1);
namespace CoproFinance;

$scenario=[
    'initial'=>['budgets'=>[100,null,null,999],'budgetRows'=>[['Eau',100,null,999]]],
    'records'=>[
        'budget'=>[['data'=>['version'=>'Voté','category'=>'Entretien','amount'=>15000]]],
        'expense'=>[['data'=>['type'=>'Facture','category'=>'Eau','supplier'=>'Fictif','amount'=>2500]]]
    ]
];
$aggregate=Finance::totals($scenario);
ok($aggregate['referenceVersion']==='Voté' && $aggregate['referenceIndex']===4 && $aggregate['referenceAmount']===15000 &&
    $aggregate['delta']===-12500 && $aggregate['percent']==='-83,33','voté avant initial et proposé exclu');
$water=array_column($aggregate['byCategory'],null,'category')['Eau'];
ok($water['values'][0]===10000 && $water['values'][4]===null && $water['delta']===null,'un poste manquant ne change pas de référence');
$scenario['records']['budget'][]=['data'=>['version'=>'Révisé','category'=>'Eau','amount'=>0]];
$aggregate=Finance::totals($scenario);
ok($aggregate['referenceVersion']==='Révisé' && $aggregate['referenceAmount']===0 &&
    $aggregate['delta']===2500 && $aggregate['percent']===null,'priorité du révisé nul et taux non calculable');
$scenario['records']=[];
$aggregate=Finance::totals($scenario);
ok($aggregate['referenceVersion']==='Initial' && $aggregate['referenceAmount']===10000 &&
    $aggregate['budgets'][1]===null && $aggregate['delta']===null,'initial seul et réalisé absent');
$scenario['initial']=['budgets'=>[null,null,null,999]];
$aggregate=Finance::totals($scenario);
ok($aggregate['referenceIndex']===null && $aggregate['referenceAmount']===null &&
    $aggregate['referenceVersion']===null,'budget proposé seul sans référence');
