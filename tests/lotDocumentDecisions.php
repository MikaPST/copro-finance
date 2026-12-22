<?php
declare(strict_types=1);
namespace CoproFinance;

// Données fictives. Les pièces ne sont jamais placées dans une bibliothèque utilisateur.
(static function(string $root): void {
    $dir=$root.'/decisions';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $period=['start'=>'2040-10-01','end'=>'2041-09-30'];
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test décisions']+$period));
    $insert=static function(string $kind,array $line,array $options=[]) use ($dir,$cs,$s,$year): array {
        $pdf=$dir.'/'.$kind.'.pdf';
        file_put_contents($pdf,"%PDF-1.4\n% Test $kind\n%%EOF");
        $payload=['type'=>$kind,'title'=>'Test '.$kind,'destination'=>$year,'rev'=>$s->year($year)['rev'],
            'confirm'=>true,'items'=>[$line],'pages'=>6,'hash'=>hash_file('sha256',$pdf)]+$options;
        $result=$s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,$pdf));
        $file=$s->one('SELECT id FROM files WHERE document=?',[$result['document']]);
        return ['id'=>$result['document'],'file'=>$file['id'],'hash'=>$payload['hash'],'record'=>$result['ids'][0]];
    };
    $budget=$insert('budget',['page'=>2,'category'=>'Eau','version'=>'Initial','amount'=>'100,00','date'=>'2040-10-01'],['total'=>'100']);
    $insert('expense',['page'=>1,'date'=>'2040-10-02','type'=>'Facture','reference'=>'TEST-001','supplier'=>'Fictif','category'=>'Eau','amount'=>'90']);
    $meeting=['title'=>'AG de contrôle','agenda'=>'Approbation','date'=>'2041-11-12','page'=>3,'pages'=>[3,4,5]];
    $balance=['amounts'=>['Eau'=>10000],'pages'=>6,'controlPage'=>2]+$budget;
    $vote=['confirmed'=>true,'amount'=>10000,'version'=>'Initial','page'=>3,'decisionPage'=>4,
        'hash'=>hash('sha256',"%PDF-1.4\n% Test meeting\n%%EOF"),'start'=>'2040-11-01','end'=>$period['end']];
    $apply=fn($v)=>$insert('meeting',$meeting,['budgetLink'=>$balance+['vote'=>$v]]);
    rejects(422,fn()=>$apply($vote),'vote sur une période différente sans confirmation');
    ok(count($cs->view($year)['records']['document'])===2,'un rattachement refusé annule aussi le dépôt du PV');
    $pv=$apply($vote+['periodChecked'=>true]);
    $view=$cs->view($year);
    $t=Finance::totals($view);
    ok($t['budgets']===[10000,9000,null,null,10000] && count($view['records']['budget'])===1 &&
        count($t['evidence']['initialVote']['references'])===3,'PV après budget, deux pages du vote sans doubler les crédits');
    $p=$pv+$period+['meeting'=>$pv['record'],'destination'=>$year,'rev'=>$view['exercise']['rev'],
        'page'=>4,'decisionPage'=>5,'budget'=>10000,'amount'=>9000,'confirmed'=>true];
    $approve=fn($overrides)=>$s->tx(fn()=>DocumentIntake::confirmApproval($admin,$year,$overrides+$p));
    rejects(403,fn()=>DocumentIntake::confirmApproval($cs,$year,$p),'le Conseil ne peut pas approuver seul');
    rejects(409,fn()=>$approve(['amount'=>9001]),'approbation refusée à un centime près');
    rejects(409,fn()=>$approve(['budget'=>9999]),'budget du PV différent');
    rejects(422,fn()=>$approve(['start'=>'2040-11-01']),'dates des comptes différentes');
    rejects(409,fn()=>$approve(['page'=>5,'decisionPage'=>6]),'page de résultat non rattachée');
    rejects(409,fn()=>$approve(['rev'=>1]),'approbation sur un état périmé');
    rejects(422,fn()=>$approve(['confirmed'=>false]),'validation explicite obligatoire');
    $approve([]);
    $approved=$admin->view($year);
    ok($approved['exercise']['actual_status']==='Approuvé' && $approved['exercise']['state']==='Brouillon' &&
        $approved['records']===$view['records'] && count(Finance::totals($approved)['evidence']['accountsApproval']['references'])===2,
        'approbation sourcée sans effet sur les montants ni publication');
    ok(!isset(Publication::filter($approved)['initial']['evidence']['accountsApproval']),'PV interne absent de la projection');
    $finding=static function(string $name,array $refs,bool $remove=false) use($s,$year,$cs) {
        return $s->tx(fn()=>DocumentIntake::finding($cs,$year,['destination'=>$year,'rev'=>$s->year($year)['rev'],
            'confirmed'=>true,'finding'=>$name,'references'=>$refs,'remove'=>$remove]));
    };
    rejects(422,fn()=>$finding('noWorks',[$pv+['page'=>5]]),'les deux annexes doivent être contrôlées');
    rejects(422,fn()=>$finding('accountsApproval',[$pv+['page'=>5]]),'un constat ne permet pas de contourner l’approbation');
    rejects(409,fn()=>$finding('noRevision',[['file'=>identifier(),'page'=>1]+$budget]),'version d’une pièce remplacée');
    $finding('noWorks',[$pv+['page'=>5],$pv+['page'=>6]]);
    $finding('noRevision',[$budget+['page'=>2]]);
    $finding('proposalOptions',[$pv+['page'=>2]]);
    $explain=Finance::totals($admin->view($year));
    ok(isset($explain['evidence']['noWorks'],$explain['evidence']['noRevision'],$explain['evidence']['proposalOptions'])
        && $explain['budgets']===$t['budgets'] && $explain['works']===null,'les constats sourcés ne fabriquent aucun montant');
    $finding('noWorks',[],true);
    ok(!isset(Finance::totals($admin->view($year))['evidence']['noWorks']),'retrait indépendant d’un constat');
    $s->tx(fn()=>Records::save($cs,$year,['kind'=>'expense','rev'=>0,'data'=>['category'=>'Eau','supplier'=>'Test',
        'reference'=>'TEST-002','amount'=>'2','date'=>'2040-10-03','type'=>'Facture','source'=>'Contrôle']]));
    $changed=$admin->view($year);
    ok($changed['exercise']['actual_status']==='À vérifier' && !isset(Finance::totals($changed)['evidence']['accountsApproval']),
        'une dépense supplémentaire remet l’approbation en attente');

    // Le rapport peut arriver après la ventilation et le PV. Le vote existant reste immuable.
    $later=$dir.'/revision.pdf';
    file_put_contents($later,"%PDF-1.4\n% Budget modifié\n%%EOF");
    $decision=['version'=>'Révisé','start'=>$period['start'],'amount'=>9500]+$vote;
    $payload=['type'=>'budget','title'=>'Révision','destination'=>$year,'rev'=>$s->year($year)['rev'],
        'confirm'=>true,'items'=>[['page'=>2,'category'=>'Eau','version'=>'Révisé','amount'=>'95','date'=>'2041-01-01']],
        'pages'=>3,'controlPage'=>3,'total'=>'95','hash'=>hash_file('sha256',$later),'vote'=>$decision];
    $saved=$s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,$later));
    $detail=$s->one('SELECT id FROM files WHERE document=?',[$saved['document']]);
    $report=$dir.'/proposition.pdf';
    file_put_contents($report,"%PDF-1.4\n% Rapport fictif\n%%EOF");
    $s->tx(fn()=>Records::save($cs,$year,['kind'=>'document','rev'=>0,'data'=>['title'=>'Rapport du Conseil','category'=>'Autre document']],$report));
    $props=['hash'=>hash_file('sha256',$report),'page'=>2,'amount'=>9500]+$period;
    $revision=['destination'=>$year,'rev'=>$s->year($year)['rev'],'pages'=>3,'controlPage'=>3,'hash'=>$payload['hash'],
        'id'=>$saved['document'],'file'=>$detail['id'],'amounts'=>['Eau'=>9500]];
    $link=fn($proof,$change=[])=>$s->tx(fn()=>DocumentIntake::confirmVote($cs,$year,
        ['vote'=>['proposal'=>$proof]+$change+$decision]+$revision));
    rejects(422,fn()=>$link(['amount'=>9501]+$props),'proposition différente au centime');
    rejects(422,fn()=>$link(['start'=>'2040-10-02']+$props),'proposition hors période');
    rejects(409,fn()=>$link($props,['decisionPage'=>3]),'un rapport ne peut pas modifier la page du vote');
    $prior=$cs->view($year);
    ok(Finance::totals($prior)['budgets'][3]===null,'aucune proposition retenue après les refus');
    $link($props);
    $linked=$cs->view($year);
    ok(Finance::totals($linked)['budgets']===[10000,9200,9500,9500,9500] && $prior['records']===$linked['records'],
        'rapport tardif rapproché sans autre écriture');

    // Corriger le PV déjà lié sans créer une seconde réunion ou une ligne de budget.
    $meetingDoc=array_column($linked['records']['document'],null,'id')[$pv['id']];
    $blocked=$s->tx(fn()=>DocumentLibrary::restrict($cs,$year,['id'=>$pv['id'],'file'=>$pv['file'],
        'destination'=>$year,'exerciseRev'=>$linked['exercise']['rev'],'confirm'=>true,'rev'=>$meetingDoc['rev']]));
    $clean=$dir.'/copie.pdf';
    file_put_contents($clean,"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 4 /Kids [3 0 R 6 0 R 9 0 R 12 0 R] >>\nendobj\n%%EOF");
    $correction=['page'=>2,'code'=>'identity','key'=>hash('sha256','exemple page PV'),'rev'=>0];
    $copy=['type'=>'document','title'=>'PV collectif','destination'=>$year,'rev'=>$blocked['exerciseRev'],'redactionRules'=>[$correction],
        'confirm'=>true,'items'=>[],'pages'=>4,'hash'=>hash_file('sha256',$clean),'replace'=>[
            'confirmed'=>true,'id'=>$pv['id'],'file'=>$pv['file'],'hash'=>$pv['hash'],'rev'=>$blocked['rev']]];
    $replace=fn($pages,$reviewed=true)=>$s->tx(fn()=>DocumentIntake::apply($cs,$year,
        $copy+['copy'=>['count'=>6,'kept'=>$pages,'reviewed'=>$reviewed]],$clean));
    rejects(422,fn()=>$replace([2,3,4,5],false),'relecture de la copie obligatoire');
    rejects(422,fn()=>$replace([2,3,3,5]),'pages dupliquées');
    rejects(422,fn()=>CollectiveCopy::checkDecision(['originalPages'=>[2,4,5]],1,2),'aucun vote emprunté à une autre résolution après découpe');
    rejects(422,fn()=>CollectiveCopy::checkDecision(['originalPages'=>[2,4,5]],3,4),'vote hors de la copie');
    CollectiveCopy::checkDecision(['originalPages'=>[2,4,5]],2,3);
    rejects(409,fn()=>$replace([2,4,5,6]),'impossible de retirer la page de résolution référencée');
    ok($s->year($year)['rev']===$blocked['exerciseRev'] && !Vault::matches($s,$copy['hash'])
        && !$s->one('SELECT 1 FROM document_redactions'),'refus atomique sans copie ni correction de masquage résiduelle');
    $replace([2,3,4,5]);
    ok($s->one('SELECT `key`,code FROM document_redactions')===['key'=>$correction['key'],'code'=>'identity'],
        'accord de masquage enregistré après remplacement confirmé du PDF signalé');
    $after=$cs->view($year);
    $current=array_column($after['records']['document'],null,'id')[$pv['id']]['data'];
    $updated=Finance::totals($after);
    $pages=array_values(array_filter($updated['evidence']['revisionVote']['references'],fn($r)=>$r['document']===$pv['id']));
    ok(!$current['share'] && $current['originalPages']===[2,3,4,5] && $current['file']!==$pv['file'] &&
        DocumentLibrary::isRestricted($s,$year,$pv['file']) && array_column($pages,'page')===[2,3] &&
        count(array_filter($pages,fn($r)=>$r['file']===$current['file']))===2 &&
        $updated['budgets']===Finance::totals($linked)['budgets'],'remplacement interne, liens de vote renumérotés et montants inchangés');
})($root);
