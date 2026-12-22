<?php
declare(strict_types=1);
namespace CoproFinance;

// Exercice entièrement fictif, sans serveur, base ni ouverture de justificatif.
(static function(): void {
    $logo=(new \ReflectionMethod(Exports::class,'logo'))->invoke(null);
    $pdf=static fn(array $view,bool $internal=true)=>ExerciseReport::generate($view,$internal,$logo);
    $has=static function(string $body,string ...$texts): bool {
        foreach ($texts as $text) if (!str_contains($body,iconv('UTF-8','Windows-1252',$text))) return false;
        return true;
    };
    $record=static fn(string $id,array $data)=>['id'=>$id,'data'=>$data+['share'=>true,'source'=>'SECRET_SOURCE']];
    $ref=static fn(string $name,int $page)=>['document'=>'id_'.$name,'file'=>'file_'.$name,'page'=>$page];
    $empty=[
        'exercise'=>['id'=>'2034-2035','start'=>'2034-07-01','end'=>'2035-06-30','title'=>'Exemple fictif · Résidence des Tilleuls',
            'scope'=>'Ensemble des bâtiments et stationnements','state'=>'Brouillon','actual_status'=>'À vérifier'],
        'initial'=>['items'=>[],'budgets'=>[null,null,null,null],'summary'=>'SECRET_RESUME','generalNotes'=>'SECRET_NOTES'],
        'fields'=>['general'=>['value'=>'SECRET_GENERAL']],'records'=>[]
    ];
    $v=$empty;
    $v['exercise']['actual_status']='Approuvé';
    $v['initial']['budgets']=[84000,null,null,89500];
    foreach (['charges'=>['Relevé des dépenses','2035-06-30'],'ag'=>['Procès-verbal de l’assemblée générale','2034-12-05'],
        'comptes'=>['Approbation des comptes','2035-11-15'],'budget'=>['Comparatif des budgets','2034-11-12']] as $name=>[$title,$date]) {
        $v['records']['document'][]=$record('id_'.$name,['file'=>'file_'.$name,'title'=>$title,'date'=>$date,'filename'=>'SECRET_FICHIER.pdf']);
    }
    $names=['Eau froide','602 · Électricité','Chauffage collectif','Produits d’entretien','Contrats d’entretien',
        'Entretien des espaces verts','Entretien des ascenseurs','Petites réparations','Honoraires du syndic',
        'Frais de gestion','Assurance de l’immeuble','Nettoyage des locaux','Maintenance des accès','Sécurité incendie',
        'Collecte des déchets','Frais divers'];
    $budgets=[1100000,610000,1800000,330000,1700000,250000,320000,109000,815000,210000,516000,310000,180000,214000,509000,0];
    $expenses=[1180000,null,1800291,330000,1658000,267100,301455,64000,818021,199000,500350,300000,184111,286901,531000,7900];
    $add=static function(string $category,int $amount,int $page,array $other=[]) use (&$v,$record,$ref): void {
        $v['records']['expense'][]=$record('e'.count($v['records']['expense']??[]),$other+compact('category','amount')+[
            'type'=>$amount<0?'Avoir':'Facture','supplier'=>'SECRET_ENTREPRISE','reference'=>'SECRET_FACTURE',
            'references'=>[$ref('charges',$page)],'date'=>'2034-07-14']);
    };
    foreach ($names as $i=>$name) {
        $v['records']['budget'][]=$record('b'.$i,['category'=>$name,'amount'=>$budgets[$i],
            'version'=>'Révisé','references'=>[$ref('budget',3)]]);
        if ($expenses[$i]!==null) $add($name,$expenses[$i],1+intdiv($i,2));
    }
    $before=[21430,32400,31900,42500,32150,16200,9700,-4300,19200,42350,41720,34800];
    $other=[18330,14420,22900,12500,11640,12200,9720,3900,19200,22350,21320,19800];
    foreach ($before as $i=>$value) {
        $date=(new \DateTimeImmutable('2034-07-01'))->modify("+$i months")->format('Y-m-d');
        $add($names[1],$value,2,['accountCode'=>'60201500','date'=>$date]);
        $add($names[1],$other[$i],2,['accountCode'=>'60211111','date'=>$date]);
    }
    $add($names[1],-12000,2,['accountCode'=>'60201500','type'=>'Régularisation','garageShare'=>true,'date'=>'2035-06-03']);
    $add($names[1],9999999,65,['accountCode'=>'60201500','type'=>'Provision']);
    $add($names[1],180099,9,['accountCode'=>'60201500','work'=>'work_a']);
    $v['records']['work']=[
        $record('work_a',['title'=>'Réfection du portail','status'=>'En cours','amount'=>250000,'references'=>[$ref('ag',5)]]),
        $record('work_b',['title'=>'Étude de toiture','status'=>'À étudier','amount'=>700000])
    ];
    $v['initial']['evidence']=['revisionVote'=>['digest'=>Finance::budgetDigest($v['records'],2),'references'=>[$ref('ag',4)]],
        'accountsApproval'=>['references'=>[$ref('comptes',6)]]];

    $internal=$pdf($v);
    ok($has($internal,'Écritures courantes · 40','Écritures de travaux · 1','PDF cités · 4','Plus fort dépassement · Eau froide · +800,00 €'),
        'contrôle du nombre de mouvements hors provisions, des justificatifs et du premier dépassement');
    ok(str_starts_with($internal,'%PDF-1.4') && str_ends_with($internal,"%%EOF\n") &&
        substr_count($internal,'/MediaBox [0 0 595 842]')===4 && substr_count($internal,'/Logo Do')===4 &&
        $has($internal,'Bilan d’exercice','Conseil syndical · Interne','Réalisé approuvé','18 calculés','4 / 4'),
        'bilan A4 avec logo, exercice, état des comptes et pagination');
    ok($has($internal,'89 730,00 €','89 244,59 €','-485,41 €','99,46 %','(15) Tj','51,26 %','(8) Tj','2 073,24 €',
        '84 000,00 €','89 500,00 €','+5 730,00 €','Le vote confirme le budget révisé.','2 500,00 €','1 800,99 €',
        '3 200,50 €','3 080,50 €','4 963,30 €','-120,00 €','-43,00 €','-4,00 €') &&
        !$has($internal,'(7 000,00 €) Tj') && !$has($internal,'(99 999,99 €) Tj'),
        '18 indicateurs conformes au tableau de bord, réaffectation signée, provisions et travaux isolés');
    ok($has($internal,'Réfection du portail','Relevé des dépenses','p. 1 à 8','p. 9','p. 6') &&
        !preg_match('~SECRET_|file_charges|id_charges|work_a|p\. 65~',$internal),'renvois vers les seules pages utiles, sans métadonnées ni notes');
    rejects(403,fn()=>$pdf($v,false),'un brouillon ne peut alimenter le bilan copropriétaire');
    $v['records']['expense'][0]['data']['share']=false;
    $published=$pdf(Publication::filter($v),false);
    ok($has($published,'Publié','Copropriétaires · Chiffres publiés','Réalisé à vérifier','77 444,59 €','p. 2 à 8','uniquement sur les montants publiés') &&
        !$has($published,'89 244,59 €') && !$has($published,'Réfection du portail') && !$has($published,'Relevé des dépenses') &&
        !preg_match('~SECRET_|work_a|file_ag|id_ag|/URI|https?://~',$published),'bilan lecteur limité aux chiffres et repères publiés');

    // Même dossier, tous les tickets et PDF confidentiels, projection des seuls agrégats.
    $private=$v;
    $private['initial']['summary']='';
    foreach ($private['records'] as $kind=>$rows) {
        foreach ($rows as $i=>$row) $private['records'][$kind][$i]['data']['share']=false;
    }
    $published=Publication::snapshot($private);
    $reader=Finance::totals($published);
    $report=$pdf($published,false);
    ok(!$published['records'] && !$reader['suppliers'] && !$reader['projects'] &&
        !preg_match('~SECRET_|work_a|id_ag|file_ag|digest|Réfection du portail~',encode([$published,$reader,Exports::rows($published)])),
        'aucune fiche, empreinte, facture, entreprise ou référence interne parmi les agrégats');
    ok($reader['evidence']['revisionVote']===['references'=>[]] && $reader['evidence']['accountsApproval']===['references'=>[]] &&
        $reader['referenceAmount']===8973000 && $reader['budgets'][4]===8973000 &&
        $has($report,'Réalisé approuvé','18 calculés','Écritures courantes · 40','Écritures de travaux · 1','PDF cités · 0',
            '89 244,59 €','-485,41 €','99,46 %','2 500,00 €','1 800,99 €','3 200,50 €','3 080,50 €','4 963,30 €','-120,00 €'),
        'bilan copropriétaire complet avec travaux, vote et approbation sans justificatif diffusé');
    $absent=$pdf($empty);
    ok($has($absent,'Réalisé absent','18 à compléter','1 / 1') && !$has($absent,'0,00 %'),'bilan vide sans résultat artificiel');
    $zero=$empty;
    $zero['records']['document']=$v['records']['document'];
    $zero['records']['budget'][]=$record('zero',['category'=>'Eau','amount'=>0,'version'=>'Initial']);
    $zero['records']['expense'][]=$record('facture',['category'=>'Eau','amount'=>0,'type'=>'Facture','supplier'=>'SECRET']);
    $proof=['references'=>[$ref('ag',8)]];
    $zero['initial']['evidence']=['initialVote'=>$proof+['digest'=>Finance::initialDigest($zero['records'])],
        'noRevision'=>$proof,'proposalOptions'=>$proof,'noWorks'=>$proof];
    $justified=$pdf($zero);
    ok($has($justified,'8 calculés','5 justifiés','5 à compléter','Aucune révision identifiée','Sans objet','Plusieurs estimations',
        'Budget nul, taux non défini','(0,00 €) Tj','(0) Tj'),'zéros, taux impossible et absences documentées distincts');
    $zero['records']['document'][1]['data']['file']='nouvelle_version';
    $changed=$pdf($zero);
    ok($has($changed,'0 justifié') && !$has($changed,'p. 8'),'pas de renvoi ni de justification sur une version remplacée');

    $partial=$empty;
    $partial['exercise']['actual_status']='Partiel';
    $partial['exercise']['end']='2035-09-30';
    $partial['initial']['budgets'][3]=1480;
    $item=['supplier'=>'SECRET','date'=>'2034-07-14','type'=>'Facture'];
    $partial['records']['expense']=[
        $record('a',['category'=>'Électricité du parking','amount'=>10457]+$item),
        $record('b',['category'=>'Électricité parking','amount'=>0,'date'=>'2034-08-02']+$item),
        $record('c',['category'=>'Électricité du parking','accountCode'=>'60100000','amount'=>3456]+$item),
        $record('d',['category'=>'602 - Éclairage commun','amount'=>4433]+$item),
        $record('e',['category'=>'Électricité','amount'=>132,'date'=>'2035-09-25']+$item)
    ];
    $sparse=$pdf($partial);
    ok($has($sparse,'Réalisé partiel','Il manque le budget de référence','1 480,00 €','184,78 €','104,57 €','150,22 €',
        'Électricité par mois · suite','Sept. 2035','Août 2034','(0,00 €) Tj') && !$has($sparse,'(0,00 %) Tj'),
        'projet seul, priorité au compte électrique, mois sans écriture et exercice de quinze mois');
    $partial['records']['expense']=[$record('f',['category'=>'Mouvements','amount'=>-1250,'accountCode'=>'60201500',
        'type'=>'Régularisation','garageShare'=>true]+$item)];
    $onlyTransfer=$pdf($partial);
    ok($has($onlyTransfer,'-12,50 €','Écritures du parking avant répartition.') &&
        preg_match(iconv('UTF-8','Windows-1252','~\(Parking avant répartition\) Tj ET\s+BT [^(]*\(À compléter\) Tj~'),$onlyTransfer)===1,
        'réaffectation seule sans création d’un montant brut fictif');

    $long=$empty;
    for ($i=1;$i<=54;$i++) {
        $name='Poste '.sprintf('%02d',$i).' (collectif) '.str_repeat('à vérifier ',7).' https://exemple.invalid/?token=SECRET';
        $long['records']['budget'][]=$record('b'.$i,['category'=>$name,'amount'=>244354,'version'=>'Initial']);
    }
    $large=$pdf($long);
    ok(substr_count($large,'/Type /Page ')>=4 && $has($large,'Écarts par poste · suite','Poste 01','Poste 54') &&
        !$has($large,'exemple.invalid'),'pagination des libellés longs, échappement PDF et suppression des liens');
    if (defined('COPRO_FINANCE_REPORT_SAMPLES') && COPRO_FINANCE_REPORT_SAMPLES===true) {
        $dir=dirname(__DIR__).'/tmp/pdfs/bilan-app';
        if (!is_dir($dir)) mkdir($dir,0700,true);
        foreach (compact('internal','published','absent','justified','large','sparse') as $name=>$body) file_put_contents("$dir/$name.pdf",$body);
    }
})();
