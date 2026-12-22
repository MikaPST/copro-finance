<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $dir=$root.'/relecture-votes';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $first='2040-2041';
    $last='2041-2042';
    $p1=['start'=>'2040-10-01','end'=>'2041-09-30'];
    $p2=['start'=>'2041-10-01','end'=>'2042-09-30'];
    foreach ([$first=>$p1,$last=>$p2] as $year=>$period)
        $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test de rapprochement']+$period));
    $add=static function(string $year,string $kind,array $line,array $options=[]) use ($dir,$admin,$s): array {
        $pdf=$dir.'/piece.pdf';
        file_put_contents($pdf,"%PDF-1.4\n% Test $year $kind\n%%EOF");
        $payload=['type'=>$kind,'title'=>'Test '.$kind,'destination'=>$year,'rev'=>$s->year($year)['rev'],
            'confirm'=>true,'items'=>[$line],'pages'=>8,'hash'=>hash_file('sha256',$pdf),'date'=>$line['date']]+$options;
        $result=$s->tx(fn()=>DocumentIntake::apply($admin,$year,$payload,$pdf));
        $file=$s->one('SELECT id FROM files WHERE document=?',[$result['document']]);
        return ['sourceYear'=>$year,'id'=>$result['document'],'file'=>$file['id'],'hash'=>$payload['hash'],'pages'=>8];
    };
    $budget=$add($first,'budget',['page'=>2,'category'=>'Eau','version'=>'Initial','amount'=>'120','date'=>'2040-09-01'],['total'=>'120']);
    $add($first,'expense',['page'=>1,'date'=>'2040-11-02','type'=>'Facture','reference'=>'TEST-001','supplier'=>'Fictif','category'=>'Eau','amount'=>'90']);
    $add($last,'budget',['page'=>2,'category'=>'Eau','version'=>'Révisé','amount'=>'250','date'=>'2042-02-01'],['total'=>'250']);
    $meeting=['title'=>'Assemblée fictive','agenda'=>'Comptes et budget','page'=>3,'pages'=>[3,4]];
    $pv1=$add($first,'meeting',$meeting+['date'=>'2041-02-01']);
    $pv2=$add($last,'meeting',$meeting+['date'=>'2042-02-01']);
    $approval=$pv2+$p1+['kind'=>'approval','date'=>'2042-02-01','page'=>2,'decisionPage'=>3,'budget'=>12000,'amount'=>9000];
    $initial=$pv1+$p2+['kind'=>'initial','date'=>'2041-02-01','page'=>4,'decisionPage'=>5,'revision'=>false,'amount'=>27500];
    $date=$budget+['kind'=>'date','before'=>'2040-09-01','date'=>'2041-11-30'];
    $apply=static fn(Portal $user,string $year,array $items,?int $rev=null)=>$s->tx(fn()=>DocumentDecisions::apply($user,$year,
        ['confirmed'=>true,'rev'=>$rev??$s->year($year)['rev'],'destination'=>$year,'changes'=>$items]));
    rejects(403,fn()=>$apply($cs,$first,[$approval]),'approbation réservée à l’administrateur');
    rejects(409,fn()=>$apply($cs,$last,[$initial],0),'version de rapprochement périmée');
    rejects(422,fn()=>$apply($cs,$last,[['decisionPage'=>6]+$initial]),'pages du premier vote disjointes');
    rejects(422,fn()=>$apply($cs,$last,[['revision'=>true]+$initial]),'un vote révisé ne complète pas le budget initial');
    rejects(409,fn()=>$apply($cs,$last,[['hash'=>str_repeat('f',64)]+$initial]),'contrôle de la version du PV source');
    $rev=$s->year($first)['rev'];
    rejects(409,fn()=>$apply($admin,$first,[$date,['amount'=>8999]+$approval]),'approbation inter-exercices refusée à un centime près');
    ok($s->year($first)['rev']===$rev && count($admin->view($first)['records']['document'])===3,'échec atomique des dates et du rattachement du PV');
    $apply($cs,$last,[$initial]);
    $view=$cs->view($last);
    $t=Finance::totals($view);
    ok($t['budgets']===[27500,null,25000,null,null] && count($view['records']['budget'])===1 &&
        !isset($t['byCategory'][0]['values'][0]),'total initial sans détail inventé ni doublement du budget');
    ok($s->year($first)['rev']===$rev && count($view['records']['document'])===3,'source inchangée et copie privée dans l’exercice cible');
    $snapshot=Publication::snapshot($view);
    ok(Finance::totals($snapshot)['budgets'][0]===27500 && empty($snapshot['records']['document']) &&
        !str_contains(encode($snapshot),$t['evidence']['originalBudget']['references'][0]['file']),
        'publication fictive du total sans exposer la copie ni ses références');
    rejects(409,fn()=>$apply($cs,$last,[$initial]),'aucun double dépôt du même PV');
    $apply($admin,$first,[$date,$approval]);
    $view=$cs->view($first);
    $docs=array_column($view['records']['document'],'data','id');
    $t=Finance::totals($view);
    ok($docs[$budget['id']]['date']===$date['date'] && $view['records']['budget'][0]['data']['date']===$date['before'],
        'date d’édition corrigée indépendamment du vote');
    ok($view['exercise']['actual_status']==='Approuvé' && $t['budgets'][1]===9000 &&
        count($t['evidence']['accountsApproval']['references'])===2 && !array_filter($docs,fn($d)=>$d['share']),
        'PV suivant lié aux comptes du brouillon uniquement, pièces privées');
    $s->run("UPDATE exercises SET state='Publié' WHERE id=?",[$first]);
    rejects(403,fn()=>$apply($admin,$first,[$date]),'aucune correction automatique sur un exercice publié');
})($root);
