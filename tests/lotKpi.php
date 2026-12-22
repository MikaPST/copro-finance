<?php
declare(strict_types=1);
namespace CoproFinance;

// Une série adoptée telle quelle, deux postes dont un à zéro et un justificatif partagé.
(static function(): void {
    $budget=static fn(string $id,string $category,string $version,int $n)=>[
        'kind'=>'budget','id'=>$id,'data'=>['category'=>$category,'amount'=>$n,'version'=>$version,'share'=>true]
    ];
    $v=[
        'exercise'=>['title'=>'Exercice fictif','actual_status'=>'À vérifier'],
        'initial'=>['items'=>[],'budgets'=>[null,null,null,null],'budgetRows'=>[]],
        'fields'=>[],
        'records'=>[
            'document'=>[['kind'=>'document','id'=>'doc','data'=>['title'=>'Procès-verbal fictif','file'=>'v1','share'=>true]]],
            'budget'=>[$budget('a','Eau','Initial',10500),$budget('b','Divers','Initial',0)],
            'expense'=>[['kind'=>'expense','id'=>'f','data'=>['type'=>'Facture','supplier'=>'Fournisseur test','category'=>'Eau','amount'=>10050,'share'=>true]]]
        ]
    ];
    $t=Finance::totals($v);
    ok($t['budgets']===[10500,10050,null,null,null] && $t['referenceIndex']===0 && !$t['evidence'],'aucun vote déduit du seul budget initial');
    $proof=['references'=>[['document'=>'doc','file'=>'v1','page'=>3,'notes'=>'interne']]];
    $v['initial']['evidence']=['initialVote'=>$proof+['digest'=>Finance::initialDigest($v['records'])],
        'noRevision'=>$proof,'proposalOptions'=>$proof,'noWorks'=>$proof,'notes'=>'interne'];
    $published=Publication::filter($v);
    $t=Finance::totals($published);
    ok($t['budgets']===[10500,10050,null,null,10500] && $t['delta']===-450 && $t['referenceIndex']===4 && $t['works']===null &&
        $t['byCategory'][1]['values'][4]===0 && $t['byCategory'][0]['delta']===-450,'vote attesté sans double comptage, zéro conservé et travaux sans montant');
    ok(count($t['evidence'])===4 && !str_contains(encode($published),'interne'),'publication limitée aux preuves et attributs prévus');
    $summary=array_filter(Exports::rows($published),static fn($r)=>$r[0]==='Synthèse' && $r[1]!=='Réalisé');
    ok(count($summary)===2 && count(array_unique(array_column($summary,1)))===1 && array_values($summary)[0][1]==='Initial voté','un seul montant par poste dans la synthèse exportée');
    $v['records']['budget']=array_reverse($v['records']['budget']);
    ok(Finance::totals($v)['budgets'][4]===10500,'vote indépendant de l’ordre des lignes');
    $test=$v;
    $test['records']['budget'][1]['data']['amount']++;
    ok(Finance::totals($test)['budgets'][4]===null,'un centime de modification invalide le vote initial');
    $test=$v;
    $test['records']['budget'][0]['data']['share']=false;
    ok(Finance::totals(Publication::filter($test))['budgets'][4]===null,'aucun vote sur une ventilation partiellement partagée');
    $test=$v;
    $test['records']['document'][0]['data']['share']=false;
    ok(!isset(Publication::filter($test)['initial']['evidence']),'aucune preuve liée à une pièce privée');
    $snapshot=Publication::snapshot($v);
    $withdrawn=Publication::visible($snapshot,['v1'=>true]);
    $t=Finance::totals($withdrawn);
    ok($t['budgets']===[10500,10050,null,null,10500] && $t['evidence']['initialVote']===['references'=>[]] &&
        !isset($withdrawn['records']['document'],$withdrawn['initial']['evidence']) &&
        !str_contains(encode([$t,$withdrawn]),'v1'),'le retrait du PV conserve le montant voté et supprime toutes les références');
    $test=$v;
    $test['records']['document'][0]['data']['file']='v2';
    ok(!Finance::totals($test)['evidence'],'remplacement du PDF sans reconduction automatique des constats');
    $test=$v;
    $test['initial']['evidence']['initialVote']['references'][0]['page']=0;
    ok(Finance::totals($test)['budgets'][4]===null,'numérotation des justificatifs à partir de la page 1');
    $v['records']['budget'][]=$budget('c','Eau','Voté',12000);
    $v['records']['budget'][]=$budget('d','Eau','Proposé',11800);
    $v['records']['budget'][]=$budget('e','Eau','Révisé',11500);
    $v['records']['work'][]=['id'=>'w','data'=>['status'=>'Voté','amount'=>0]];
    $t=Finance::totals($v);
    ok(!$t['evidence'] && $t['budgets']===[10500,10050,11500,11800,12000] && $t['delta']===-1450,'les montants saisis et les travaux priment sur les constats antérieurs');
    $v['records']['budget']=[$budget('a','Eau','Initial',10500),$budget('b','Eau','Révisé',9900)];
    $revised=$proof+['digest'=>Finance::budgetDigest($v['records'],2)];
    $v['initial']['evidence']=['revisionVote'=>$revised,'revisionProposal'=>$revised];
    $t=Finance::totals(Publication::filter($v));
    ok($t['budgets']===[10500,10050,9900,9900,9900] && $t['referenceIndex']===2 &&
        $t['delta']===150 && $t['byCategory'][0]['values']===$t['budgets'],'proposition de révision adoptée, référence unique et écart conservé');
    $count=static fn(array $view)=>count(array_filter(Exports::rows($view),static fn($r)=>$r[0]==='Synthèse'&&$r[1]!=='Réalisé'));
    ok($count($v)===2,'deux séries saisies et deux séries exportées');
    $v['records']['budget'][1]['data']['amount']++;
    ok(Finance::totals($v)['budgets']===[10500,10050,9901,null,null],'révision modifiée, nouvelle validation du vote requise');
    $v['records']['budget']=[$budget('v','Eau','Voté',10800)];
    $adopted=$proof+['digest'=>Finance::budgetDigest($v['records'],4)];
    $v['initial']['evidence']=['voteInitial'=>$adopted,'voteProposal'=>$adopted,'noRevision'=>$proof];
    $t=Finance::totals(Publication::filter($v));
    ok($t['budgets']===[10800,10050,null,10800,10800] && $t['referenceIndex']===4 && $count($v)===1,'première proposition votée sans révision, une seule ventilation');
    $v['records']['budget'][]=$budget('p','Eau','Proposé',10000);
    $v['records']['budget'][]=$budget('i','Eau','Initial',10200);
    $t=Finance::totals($v);
    ok(!$t['aliases'] && $t['budgets']===[10200,10050,null,10000,10800],'les propositions et budgets initiaux distincts restent prioritaires');
    $v['records']['budget']=[$budget('p','Eau','Proposé',10800)];
    $v['initial']['evidence']=[];
    ok(Finance::totals($v)['referenceAmount']===null,'un projet seul ne donne pas de référence');
    $fromProject=$proof+['digest'=>Finance::budgetDigest($v['records'],3)];
    $v['initial']['evidence']=['proposalInitial'=>$fromProject,'proposalVote'=>$fromProject];
    ok(Finance::totals($v)['budgets']===[10800,10050,null,10800,10800] && $count($v)===1,'adoption après le projet, une seule ventilation dans les exports');
    $v['records']['budget'][0]['data']['amount']++;
    ok(Finance::totals($v)['referenceAmount']===null,'la correction du projet impose de vérifier le vote à nouveau');
})();
