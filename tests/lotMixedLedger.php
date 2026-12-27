<?php
declare(strict_types=1);
namespace CoproFinance;

// Deux ordres d'arrivée, sans PDF réel ni dépendance à la base de démonstration.
(static function(string $root): void {
    foreach ([true,false] as $minutesFirst) {
        $dir=$root.'/mixed-'.(int)$minutesFirst;
        mkdir($dir,0700);
        $s=new Store($dir,true);
        $s->tx(fn()=>$s->schema());
        $admin=new Portal($s,new Identity(1,['administrator']));
        $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
        $year='2040-2041';
        $period=['start'=>'2040-10-01','end'=>'2041-09-30'];
        $exercise=['id'=>$year,'title'=>'Test relevé mixte','scope'=>'Résidence fictive']+$period;
        $s->tx(fn()=>$admin->create($exercise));
        $pdf=static fn($kind)=>"%PDF-1.4\n% Fictif $kind\n%%EOF";
        $apply=static function(string $kind,array $items,array $options=[]) use ($dir,$cs,$s,$year,$pdf): array {
            $file=$dir.'/'.$kind.'.pdf';
            file_put_contents($file,$pdf($kind));
            $payload=['type'=>$kind,'title'=>'Test '.$kind,'destination'=>$year,'rev'=>$s->year($year)['rev'],
                'confirm'=>true,'items'=>$items,'pages'=>14,'hash'=>hash_file('sha256',$file)]+$options;
            return $s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,$file));
        };
        $budget=$apply('budget',[['page'=>2,'category'=>'Eau','version'=>'Initial','amount'=>'350','date'=>'2040-10-01']],['total'=>'350']);
        $doc=array_column($cs->view($year)['records']['document'],'data','id')[$budget['document']];
        $link=['amounts'=>['Eau'=>35000],'pages'=>14,'controlPage'=>2,'id'=>$budget['document'],'file'=>$doc['file'],
            'hash'=>hash('sha256',$pdf('budget')),'reclassifyInitial'=>true,
            'vote'=>$period+['confirmed'=>true,'amount'=>35000,'version'=>'Révisé','page'=>3,'decisionPage'=>4,'hash'=>hash('sha256',$pdf('meeting'))]];
        $meeting=['title'=>'Assemblée fictive','agenda'=>'Travaux','page'=>3,'pages'=>[4],'date'=>'2041-02-01'];
        $work=['title'=>'Projet test','date'=>$meeting['date'],'plannedDate'=>'2041-04-01','page'=>5,'feePage'=>6,'cost'=>'80','fee'=>'2','amount'=>'82','confirmed'=>true];
        rejects(422,fn()=>$apply('meeting',[$meeting],['work'=>['date'=>'2041-04-01']+$work]),'date de vote différente de la réunion');
        rejects(422,fn()=>$apply('meeting',[$meeting],['work'=>['plannedDate'=>'2041-10-01']+$work]),'travaux prévus hors exercice');
        if (!$minutesFirst) {
            // Ancien navigateur qui renseigne uniquement la date prévue.
            $work['date']=$work['plannedDate'];
            unset($work['plannedDate']);
        }
        $vote=fn($proof)=>$apply('meeting',[$meeting],['work'=>$work,'budgetLink'=>$proof]);
        $bad=$link;
        $bad['vote']['decisionPage']=9;
        rejects(422,fn()=>$vote($bad),'reclassement annulé si la page de décision est incohérente');
        $unchanged=$cs->view($year);
        ok($unchanged['records']['budget'][0]['data']['version']==='Initial' && empty($unchanged['records']['work']),'aucun chantier ni reclassement après échec');
        if ($minutesFirst) $vote($link);
        $items=[];
        $base=['supplier'=>'Test','type'=>'Facture','date'=>'2041-05-01'];
        $single=$base+['category'=>'67100100 · Travaux','amount'=>'80','reference'=>'TEST-ISOLÉ','page'=>1];
        rejects(422,fn()=>$apply('expense',[$single]),'une catégorie de travaux impose un chantier');
        rejects(422,fn()=>$apply('expense',[['accountCode'=>'67100000','category'=>'Honoraires']+$single]),'un compte de travaux impose un chantier');
        for ($i=1;$i<=302;$i++) $items[]=$base+['category'=>'Eau','page'=>1,'amount'=>'1','reference'=>'A'.$i,'accountCode'=>'60100000','distinct'=>true];
        $job=$base+['workTitle'=>'Projet test','category'=>'Chantier','page'=>13];
        $items[]=$job+['accountCode'=>'67100000','amount'=>'2','reference'=>'TEST-HON'];
        $items[]=$job+['accountCode'=>'67100100','amount'=>'80','reference'=>'TEST-POSE'];
        $control=['total'=>'384','confirmWorks'=>true,'workControl'=>['count'=>2,'amount'=>8200]];
        if (!$minutesFirst) {
            rejects(422,fn()=>$apply('statement',array_fill(0,1001,$items[0]),$control),'plafond des relevés');
            rejects(422,fn()=>$apply('statement',array_slice($items,-2),['total'=>'82']),'travaux non confirmés refusés');
            rejects(422,fn()=>$apply('statement',array_slice($items,-2),['total'=>'82,01']+$control),'écart de contrôle de 1 centime');
            ok(empty($cs->view($year)['records']['expense']) && empty($cs->view($year)['records']['work']),'aucun chantier sans son relevé');
        }
        $statement=$apply('statement',$items,$control);
        $before=$cs->view($year);
        $project=$before['records']['work'][0];
        if (!$minutesFirst) {
            ok(!isset($project['data']['amount']) && $project['data']['status']==='À étudier','aucun budget déduit des factures');
            $vote($link);
        }
        $v=$cs->view($year);
        $voted=$v['records']['work'][0]['data'];
        ok($voted['date']==='2041-02-01' && $voted['plannedDate']==='2041-04-01' &&
            array_column($voted['references'],'page')===[5,6],'décision, date prévue et deux pages du PV dans les deux ordres');
        $without=$v;
        unset($without['records']['expense']);
        ok(!isset(DocumentLibrary::state($cs,$without)['protected'][$statement['document']]),'aucun verrou résiduel du chantier sur le relevé sans les tickets');
        ok(empty(Publication::filter($v)['records']['work']),'chantier privé à l’import');
        $shared=$v;
        $shared['records']['work'][0]['data']['share']=true;
        foreach ($shared['records']['expense'] as $i=>$entry) {
            if (isset($entry['data']['work'])) $shared['records']['expense'][$i]['data']['share']=true;
        }
        $visible=Publication::filter($shared)['records'];
        ok($visible['work'][0]['data']['plannedDate']==='2041-04-01' && empty($visible['work'][0]['data']['references']) &&
            count($visible['expense'])===2 && !array_column(array_column($visible['expense'],'data'),'references') && empty($visible['document']),
            'dates et tickets partagés sans lien vers le relevé privé ni le PV');
        $totals=Finance::totals($v);
        $jobs=array_filter($v['records']['expense'],fn($r)=>!empty($r['data']['work']));
        ok(count($v['records']['expense'])===304 && $totals['works']===8200 && $totals['budgets']===[null,30200,35000,null,35000] &&
            $v['records']['budget'][0]['id']===$budget['ids'][0],'relevé de 304 écritures, travaux séparés et grille initiale reclassée');
        ok(count($jobs)===2 && count($v['records']['work'])===1 && $v['records']['work'][0]['data']['amount']===8200 &&
            count(array_filter($jobs,fn($r)=>$r['data']['work']===$project['id'] && $r['data']['references'][0]['page']===13))===2,
            'même identifiant et même page pour les deux dépenses du chantier');
        rejects(409,fn()=>$apply('statement',$items,$control),'second dépôt du relevé refusé');
        if ($minutesFirst) {
            // Seuls les imports enregistrés dans imports (ici un lot annuel) sont annulables.
            file_put_contents($dir.'/extra.pdf',$pdf('supplément'));
            $lot=['schemaVersion'=>1,'coverage'=>'partial','exercise'=>$exercise,
                'documents'=>[['code'=>'D21','file'=>'extra.pdf','sha256'=>hash_file('sha256',$dir.'/extra.pdf'),
                    'category'=>'Relevé de dépenses','audience'=>'collectif','title'=>'Complément','source'=>'Exemple','pages'=>1]],
                'expenses'=>[$base+['category'=>'Chantier','amountCents'=>900,'reference'=>'EXTRA','accountCode'=>'67100100',
                    'work'=>$project['id'],'references'=>[['document'=>'D21','page'=>1]]]],
                'votedBudget'=>[],'controlTotalsCents'=>['expenses'=>900,'votedBudget'=>0]];
            $preview=AnnualImport::run($admin,$lot,$dir);
            $applied=AnnualImport::run($admin,$lot,$dir,$preview['approval']);
            $withLot=$admin->view($year);
            $doc=$withLot['records']['document'][0];
            $move=fn()=>$s->tx(fn()=>DocumentLibrary::move($admin,$year,['id'=>$doc['id'],'destination'=>$year,
                'exerciseRev'=>$s->year($year)['rev'],'rev'=>$doc['rev'],'confirm'=>true],false));
            rejects(409,$move,'relevé protégé lorsque la dépense est encore active');
            $s->tx(fn()=>Imports::undo($admin,$year,$applied['batch']));
            $move();
            $after=$admin->view($year);
            ok($after['records']['work']===$v['records']['work'] && Finance::totals($after)['works']===8200,
                'annuler le lot annuel libère le relevé et préserve le vote ainsi que les autres tickets');
        }
    }
})($root);
