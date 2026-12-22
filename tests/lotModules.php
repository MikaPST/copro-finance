<?php
declare(strict_types=1);
namespace CoproFinance;

// Exercice, écritures, rappels, PDF et destinataires entièrement fictifs.
(static function(string $root): void {
    $dir=$root.'/modules';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $period=['start'=>'2040-10-01','end'=>'2041-09-30'];
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test des outils']+$period));
    $settings=static fn()=>Modules::settings($s);
    $configure=static fn(array $off)=>$s->tx(fn()=>Modules::save($admin,[
        'enabled'=>array_fill_keys($off,false)+array_fill_keys(array_keys($settings()['enabled']),true),
        'rev'=>$settings()['rev'],'confirm'=>true,
    ]));
    $visible=static fn()=>Modules::visible($cs->view($year),$settings());
    $save=static fn(string $kind,array $data,array $edit=[])=>$s->tx(fn()=>
        Records::save($cs,$year,$edit+['kind'=>$kind,'rev'=>0,'data'=>$data]));
    $initial=$settings();
    ok(count($initial['enabled'])===11 && !in_array(false,$initial['enabled'],true),'les onze outils sont actifs par défaut');
    $configure(['assembly','compare']);
    ok(!$settings()['enabled']['assembly'] && $settings()['enabled']['work'],'ancienne sélection conservée et nouveaux outils disponibles');
    rejects(422,fn()=>Modules::save($admin,['rev'=>$settings()['rev'],'confirm'=>true,
        'enabled'=>array_slice($initial['enabled'],0,6)]),'une ancienne fenêtre ne peut pas écraser les nouveaux réglages');
    $question=$save('question',['title'=>'Contrôle fictif','category'=>'Eau','priority'=>'Normale',
        'finding'=>'Écart fictif','question'=>'Vérification collective ?','source'=>'Essai']);
    $syndic=new Portal($s,new Identity(4,['copro_finance_syndic']));
    $exchange=$s->tx(fn()=>Syndic::manage($cs,$year,['topic'=>$question['id'],'op'=>'open','rev'=>0,
        'title'=>'Question fictive','question'=>'Pouvez-vous confirmer la consommation ?']));
    $configure(['question']);
    $legacy=array_diff_key($initial['enabled'],['question'=>true]);
    $legacy['saving']=false;
    $s->tx(fn()=>Modules::save($admin,['enabled'=>$legacy,'rev'=>$settings()['rev'],'confirm'=>true]));
    ok(!$settings()['enabled']['question'] && !$settings()['enabled']['saving'],
        'la configuration précédente à dix options conserve le choix de navigation Analyses');
    ok($visible()['records']['question'][0]['id']===$question['id'] &&
        Syndic::inbox($syndic)[0]['id']===$exchange['id'],'masquer Analyses conserve les questions et les échanges ouverts');
    $s->tx(fn()=>Syndic::reply($syndic,['id'=>$exchange['id'],'rev'=>1,'answer'=>'Consommation fictive confirmée.']));
    ok(Syndic::forExercise($cs,$year)[0]['history'][0]['answer']==='Consommation fictive confirmée.',
        'le syndic répond et le Conseil retrouve l’historique sans l’écran Analyses');
    $configure([]);
    $due='2020-05-01';
    $contract=$save('contract',['title'=>'CONTRAT_MASQUE','supplier'=>'Test',
        'renewal'=>'Non','notice'=>'30 jours','due'=>$due]+$period);
    $save('price',['contract'=>$contract['id'],'date'=>'2040-11-10','amount'=>'8','source'=>'TARIF_MASQUE']);
    $work=$save('work',['title'=>'Chantier test','status'=>'Voté','decision'=>'DECISION_MASQUEE',
        'date'=>'2041-02-01','plannedDate'=>'2041-04-01','amount'=>'39,80','source'=>'Test décision']);
    $save('quote',['work'=>$work['id'],'date'=>'2041-02-05','supplier'=>'DEVIS_MASQUE','amount'=>'39,80']);
    $save('expense',['work'=>$work['id'],'date'=>'2041-04-07','category'=>'Chantier','amount'=>'25',
        'reference'=>'FACTURE_CONSERVEE','type'=>'Facture','supplier'=>'Test','source'=>'Test écriture']);
    $save('check',['title'=>'DEMANDE_MASQUEE','status'=>'Attendu','due'=>$due]);
    $task=['title'=>'Action avec liens','owner'=>'Test','due'=>$due,'priority'=>'Normale','status'=>'À faire'];
    $links=['contract'=>$contract['id'],'work'=>$work['id']];
    $action=$save('action',$task+$links);
    $pv=['title'=>'Assemblée fictive','agenda'=>'Test','date'=>'2041-02-01'];
    $mandate=['mandateStart'=>'2041-02-01','mandateEnd'=>'2042-06-01','mandatePages'=>'4, 5','mandateSupplier'=>'MANDAT_MASQUE'];
    $meeting=$save('meeting',$pv+$mandate);
    $totals=Finance::totals($cs->view($year));
    $notices=static fn()=>Collaboration::notices($cs,$year,'notifications',[])['items'];
    $s->tx(fn()=>Collaboration::notices($cs,$year,'preferences',['notifications'=>true,'mail'=>true]));
    $fail=static fn()=>throw new \RuntimeException('Aucun destinataire ni envoi attendu');
    Collaboration::cron($s,['mail'=>false],static fn()=>[2],$fail);
    ok(count($notices())===3,'échéances de contrat, d’action et de contrôle présentes');
    $off=['work','contract','review'];
    $configure($off);
    $records=$visible()['records'];
    ok(!array_intersect(['price','contract','quote','check'],array_keys($records)) &&
        !isset($records['action'][0]['data']['work']) && !isset($records['action'][0]['data']['contract']) &&
        !isset($records['meeting'][0]['data']['mandateStart']),'panneaux, liens et pistes de mandat masqués');
    ok($records['work'][0]['data']===['title'=>'Chantier test','amount'=>3980,'status'=>'Voté'] &&
        $records['expense'][0]['data']['work']===$work['id'] && $totals['works']===2500 &&
        Finance::totals($visible())===$totals,'les KPI et le chantier comptable conservent leurs montants');
    foreach (['work','contract','check','quote','price'] as $kind) {
        rejects(403,fn()=>$save($kind,[]),'écriture directe bloquée pour '.$kind);
    }
    rejects(403,fn()=>$save('action',$task+$links),'pas de création manuelle de liens désactivés');
    rejects(403,fn()=>$save('meeting',$pv+$mandate),'pas de création manuelle de mandat désactivé');
    $save('action',['status'=>'En cours']+$task,$action);
    $save('meeting',['minutes'=>'Texte corrigé']+$pv,$meeting);
    ok(array_column($notices(),'target')===[$action['id']],'les anciennes notifications suivent les modules actifs');
    $configure([...$off,'action']);
    ok($notices()===[] && Collaboration::cron($s,['mail'=>true],$fail,$fail)['mailed']===0,
        'aucun rappel des modules masqués, même avec des alertes déjà en attente');
    $configure([...$off,'notifications']);
    rejects(403,$notices,'accès direct aux alertes désactivées refusé');
    ok(Collaboration::cron($s,['mail'=>true],$fail,$fail)===['count'=>0,'mailed'=>0],
        'la désactivation des notifications suspend les rappels internes et les e-mails');

    foreach (['csv','json','zip','xlsx'] as $format) {
        [, $body]=Exports::generate($cs,$year,$format);
        if ($format==='zip'||$format==='xlsx') {
            $archive=$dir.'/test.'.$format;
            file_put_contents($archive,$body);
            $zip=new \ZipArchive();
            $zip->open($archive);
            $body='';
            for ($i=0;$i<$zip->numFiles;$i++) $body.=$zip->getFromIndex($i);
            $zip->close();
        }
        ok(!str_contains($body,'_MASQUE') && str_contains($body,'FACTURE_CONSERVEE'),
            'export '.$format.' limité aux modules actifs et aux données comptables');
    }
    [, $pdf]=Exports::generate($cs,$year,'annual');
    ok(str_starts_with($pdf,'%PDF'),'bilan interne disponible indépendamment des écrans facultatifs');

    // Une sauvegarde de l’exercice doit conserver toutes les fiches masquées.
    mkdir($dir.'/destination',0700);
    $target=new Store($dir.'/destination',true);
    $target->tx(fn()=>$target->schema());
    $pair=sodium_crypto_box_keypair();
    $backup=Backups::create($s,base64_encode(sodium_crypto_box_publickey($pair)),[$year]);
    $bundle=$dir.'/backups/'.$backup['file'];
    $preview=ExerciseTransfer::import($target,$bundle,$pair);
    ExerciseTransfer::import($target,$bundle,$pair,$preview['sha256']);
    $select='SELECT kind,id,data,rev FROM records ORDER BY kind,id';
    ok($target->all($select)===$s->all($select),'sauvegarde et restauration intégrales avec quatre outils masqués');
    $configure([]);
    $records=$visible()['records'];
    ok(count($notices())===3 && isset($records['contract'],$records['check'],$records['quote'],$records['price']) &&
        array_intersect_key($records['action'][0]['data'],$links)==$links &&
        array_intersect_key($records['meeting'][0]['data'],$mandate)==$mandate &&
        $records['work'][0]['data']['decision']==='DECISION_MASQUEE','réactivation après édition sans perte des liens et des échéances');

    $configure(['work','meeting','contract']);
    $file=$dir.'/pv.pdf';
    file_put_contents($file,"%PDF-1.4\n% PV de test fictif\n%%EOF");
    $payload=['type'=>'meeting','title'=>'PV fictif','destination'=>$year,'rev'=>$s->year($year)['rev'],
        'confirm'=>true,'items'=>[['title'=>'PV du chantier','agenda'=>'Décision','date'=>'2041-02-03','page'=>3]],
        'pages'=>8,'hash'=>hash_file('sha256',$file),
        'work'=>['title'=>'Autre chantier','date'=>'2041-02-03','plannedDate'=>'2041-04-01','page'=>5,'feePage'=>6,
            'cost'=>'80','fee'=>'2','amount'=>'82','confirmed'=>true]];
    $s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,$file));
    ok(in_array(8200,array_column(array_column($visible()['records']['work'],'data'),'amount'),true),
        'un vote importé depuis le PV reste comptabilisé sans les écrans Travaux ni Réunion');
})($root);
