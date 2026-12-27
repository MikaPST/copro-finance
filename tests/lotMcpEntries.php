<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $base=$root.'/mcp-entries';
    mkdir($base,0700);
    $s=new Store($base,true); $s->installSchema();
    $accounts=new LocalAccounts($s,true);
    $ids=[Identity::LOCAL_MIN+1,Identity::LOCAL_MIN+2,Identity::LOCAL_MIN+3,Identity::LOCAL_MIN+4,Identity::LOCAL_MIN+5];
    $roles=['administrator',Identity::COUNCIL_ROLE,Identity::COUNCIL_ROLE,'copro_finance_coproprietaire','copro_finance_syndic'];
    foreach($ids as $i=>$id){
        $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',[$id,'Fictif'.$i,'m'.$i.'@example.invalid',$roles[$i],'inutilisé']);
        $portals[$i]=new Portal($s,LocalAccounts::identity($accounts->user($id)));
    }
    [$admin,$member,$other,$reader,$syndic]=$portals;
    $cfg=['auth_mode'=>'local','portal'=>'https://exemple.invalid'];
    $first='2041-2042';$second='2042-2043';$third='2043-2044';
    foreach([$first,$second,$third] as $year)$admin->create(['id'=>$year,'title'=>'Test','start'=>substr($year,0,4).'-10-01','end'=>substr($year,5).'-09-30']);
    $issue=fn($p,$args=[])=>$s->tx(fn()=>McpAccess::issue($p,$cfg,$args+['grant'=>null,'confirm'=>true]));
    $selected=['exercises'=>[$first,$second],'days'=>7];
    $grant=$issue($admin,$selected);
    $context=fn($g)=>McpAccess::context($s,$cfg,'Bearer '.$g['token'],$accounts);
    $call=fn($g,$t,$data)=>$s->tx(fn()=>McpTools::call($s,$context($g),$t,$data));
    $upload=static function($year,$doc,$token)use($base,$s){
        $file=$base.DIRECTORY_SEPARATOR.'file.pdf';
        file_put_contents($file,"%PDF-1.4\n%Document fictif $token\n%%EOF");
        $id=Vault::put($s,$year,$doc,$file);
        $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed) VALUES (?, 'document',?,?,1,1,?)",[$year,$doc,encode(['title'=>'Fiche '.$token,'version'=>1,'file'=>$id,'share'=>false]),now()]);
        return ['exercise'=>$year,'id'=>$doc,'file'=>$id];
    };
    $d1=$upload($first,'A','FICTIF A');

    $policy=['grant'=>$grant['settings']['grant'],'mode'=>'direct','documents'=>[$d1],'creations'=>['expense','budget']]+$selected;
    foreach ([[],['expense','expense'],['publication'],['expense',[]]] as $bad)
        rejects(422,fn()=>$issue($admin,['creations'=>$bad]+$policy),'liste fermée de créations');
    rejects(422,fn()=>$issue($admin,['mode'=>'read']+$policy),'lecture sans création');
    rejects(422,fn()=>$issue($admin,['documents'=>[]]+$policy),'écriture financière sans justificatif');
    rejects(422,fn()=>$issue($admin,['kpi'=>false]+$policy),'écriture financière sans indicateurs');
    rejects(422,fn()=>$issue($admin,['detail'=>true,'mode'=>'read','creations'=>[],'documents'=>[]]+$policy),'détail sans PDF');
    rejects(422,fn()=>$issue($admin,['detail'=>true,'mode'=>'read','creations'=>[],'kpi'=>false]+$policy),'détail sans indicateurs');
    $accounting=$issue($admin,$policy);
    $ctx=$context($accounting);
    ok($ctx['creations']===['expense','budget'] && !in_array('creer_action',array_column(McpTools::catalog($s,$ctx),'name'),true),
        'les droits comptables ne donnent aucun autre droit');
    $year=['exercice'=>$first];
    $code=fn($g)=>$call($g,'lister_pdf',$year)['structuredContent']['documents'][0]['document'];
    $ref=['document'=>$code($accounting)]+$year;
    $line=['page'=>1,'date'=>'2041-11-18','poste'=>'Assurance','montantCentimes'=>12520];
    $invoice=['type'=>'Facture','fournisseur'=>'Fictif','reference'=>'AB-01']+$line;
    $credit=['type'=>'Avoir','reference'=>'AB-02','montantCentimes'=>-35]+$invoice;
    $expense=['requete'=>'premiere-saisie','lignes'=>[(object)$invoice,(object)$credit]]+$ref;
    $budget=['requete'=>'premier-budget','lignes'=>[['version'=>'Voté','montantCentimes'=>12000]+$line]]+$ref;
    $add=fn($a)=>$call($accounting,'ajouter_depenses',$a)['structuredContent'];
    $preview=fn($a)=>$call($accounting,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>(object)$a])['structuredContent'];
    $check=$preview($expense);
    ok($check['recevable'] && $check['totalCentimes']===12485 && $check['simulation'] && !$s->one('SELECT 1 FROM mcp_draft_requests')
        && !McpTools::writes('verifier_ajout'),'simulation sans enregistrement ni réservation de requête');
    rejects(422,fn()=>$call($accounting,'verifier_ajout',['outil'=>'creer_action','arguments'=>$year]),'simulation hors périmètre');
    rejects(422,fn()=>$call($accounting,'verifier_ajout',['outil'=>'verifier_ajout','arguments'=>$year]),'aucune simulation récursive');
    ok($preview(['lignes'=>[$invoice,$invoice]]+$expense)['doublonsBloquants']===[2],'doublon signalé avant envoi du lot');
    rejects(422,fn()=>$call($accounting,'creer_action',$year),'outil non accordé');
    rejects(403,fn()=>$add(['exercice'=>$second]+$expense),'autre exercice autorisé sans cette pièce');
    rejects(403,fn()=>$add(['document'=>$d1['file']]+$expense),'pas de chemin ou identifiant interne');
    foreach ([['page'=>0],['page'=>1.5],['montantCentimes'=>44.4],['montantCentimes'=>-3],['type'=>'Provision'],
        ['type'=>'Avoir'],['date'=>'2043-01-01'],['reference'=>' '],['share'=>true],['work'=>'chantier']] as $bad)
        rejects(422,fn()=>$add(['lignes'=>[$bad+$invoice]]+$expense),'ligne non autorisée');
    foreach ([[],array_fill(0,26,$invoice)] as $bad) rejects(422,fn()=>$add(['lignes'=>$bad]+$expense),'taille lot');
    rejects(409,fn()=>$add(['lignes'=>[$invoice,$invoice]]+$expense),'doublon dans le lot');
    $call($accounting,'ajouter_budgets',$budget);
    rejects(409,fn()=>$add(['revisionAttendue'=>$check['revisionAttendue']]+$expense),'brouillon modifié depuis la simulation');
    ok($add($expense)['nombre']===2 && $add($expense)['dejaRecue'],'lot comptable idempotent');
    $diag=fn()=>$call($accounting,'diagnostiquer_exercice',$year)['structuredContent'];
    $d=$diag();
    $post=$d['postesEnDepassement'][0]['poste'];
    $explain=['poste'=>$post,'revision'=>$d['exercice']['rev']]+$year;
    $explained=$call($accounting,'expliquer_poste',$explain)['structuredContent'];
    ok(!isset($explained['lignes']) && $explained['mois'][0]['depenses']===12485 && !$explained['detailAutorise'],
        'le droit PDF seul ne fournit pas les lignes comptables');
    rejects(409,fn()=>$call($accounting,'expliquer_poste',['revision'=>1]+$explain),'poste périmé');
    rejects(422,fn()=>$call($accounting,'expliquer_poste',['poste'=>'Nom introuvable']+$explain),'libellé hors liste');
    foreach ([null,0,1.5,'1'] as $invalidPage)
        rejects(422,fn()=>$call($accounting,'expliquer_poste',['page'=>$invalidPage]+$explain),'numéro de page invalide');
    rejects(403,fn()=>$call($accounting,'expliquer_poste',['page'=>2]+$explain),'pas de pagination sans le détail');
    ok($preview($expense)['demandeExistante']==='applied' && $preview($expense)['doublonsBloquants']===[1,2],'demande traitée et doublons signalés');
    ok($preview(['requete'=>'ressemblance','lignes'=>[['reference'=>'autre']+$invoice]]+$expense)['ressemblancesAVerifier']===[1],'même date, montant et fournisseur');
    ok($d['indicateurs']['budget']===12000 && $d['indicateurs']['depenses']===12485 && $d['controles']['mois']['concordant']
        && $d['postesEnDepassement'][0]['ecart']===485 && $d['justificatifs']['lignes']['charges']['avecPage']===2
        && in_array('depassement_budget',array_column($d['alertes'],'code'),true),'KPI, écarts et pages calculés après ajout direct');
    rejects(409,fn()=>$add(['requete'=>'conflit-1','lignes'=>[['reference'=>'AB-03']+$invoice,$invoice]]+$expense),'conflit de fin de lot');
    ok($diag()['indicateurs']['ecritures']===2,'aucune ligne partielle');
    $s->run("UPDATE exercises SET actual_status='Approuvé' WHERE id=?",[$first]);
    rejects(422,fn()=>$add($expense),'outil comptable masqué après approbation du réalisé');
    rejects(409,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$ctx,'ajouter_depenses',$expense)),'réalisé approuvé entre deux appels');
    $s->run("UPDATE exercises SET actual_status='À vérifier' WHERE id=?",[$first]);
    $rights=['contract','work','saving','expense'];
    $delegated=$issue($admin,['grant'=>null,'member'=>$member->user->id,'mode'=>'propose','creations'=>$rights,'detail'=>true]+$policy);
    $claim=['grant'=>$delegated['settings']['delegations'][0]['grant']];
    rejects(403,fn()=>$issue($member,['creations'=>['budget']]+$claim),'pas de droit ajouté par le membre');
    $g=$issue($member,$claim);
    $similar=['requete'=>'ressemblance-cs','document'=>$code($g),'lignes'=>[['reference'=>'autre']+$invoice]]+$year;
    $match=fn($changes)=>McpTools::call($s,$changes+$context($g),'verifier_ajout',
        ['outil'=>'ajouter_depenses','arguments'=>$similar])['structuredContent']['ressemblancesAVerifier'];
    ok($match([])===[1] && $match(['detail'=>false])===[],'rapprochement avec une charge d’un autre compte soumis au droit de détail');
    $detail=$call($g,'expliquer_poste',$explain)['structuredContent'];
    ok($detail['detailAutorise'] && $detail['lignesDetaillees']===2 && $detail['lignes'][0]['sources'][0]['document']===$code($g)
        && $detail['lignes'][1]['montant']===-35 && !str_contains(encode($detail),'AB-01')
        && !str_contains(encode($detail),'Fictif') && !str_contains(encode($detail),$d1['file']),'liens de page autorisés sans données internes');
    rejects(422,fn()=>$call($g,'expliquer_poste',['page'=>2]+$explain),'page au-delà du dernier résultat');
    $s->run("UPDATE records SET deleted=1 WHERE kind='document'");
    $missing=$call($g,'expliquer_poste',$explain)['structuredContent'];
    ok(!$missing['lignes'] && $missing['lignesNonDetaillees']===2,'plus de détail sur pièce retirée');
    $s->run("UPDATE records SET deleted=0 WHERE kind='document'");
    ok($context($g)['creations']===$rights,'périmètre du membre conservé');
    $p=['titre'=>'Essai','date'=>'2042-01-12']+$year;
    $send=fn($name,$payload)=>$call($g,$name,['requete'=>'test-'.$name]+$payload+$year);
    $work=['decision'=>'Décision transcrite','budgetVoteCentimes'=>123456]+$p;
    rejects(422,fn()=>$send('creer_travaux',$work),'budget voté sans page');
    $piece=['document'=>$code($g),'page'=>1];
    $send('creer_travaux',$piece+$work);
    $send('creer_contrat',['titre'=>'Assurance','prestataire'=>'Exemple','debut'=>'2042-01-01','fin'=>'2043-01-01',
        'preavis'=>'3 mois','renouvellement'=>'Annuel','echeance'=>'2042-10-01']);
    $saving=['titre'=>'Éclairage','gainCentimes'=>3456,'methode'=>'Différence','periode'=>'2041','reference'=>'2040'];
    rejects(422,fn()=>$send('creer_economie',['status'=>'Réalisé']+$saving),'aucune confirmation automatique d’économie');
    $send('creer_economie',$saving);
    $send('ajouter_depenses',['document'=>$piece['document'],'lignes'=>[['reference'=>'AB-03']+$invoice]]);
    $overlap=['requete'=>'autre-lot','lignes'=>[['reference'=>'AB-04']+$invoice,['reference'=>'AB-03']+$invoice]]+$similar;
    $pendingCheck=$call($g,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>$overlap])['structuredContent'];
    ok(!$pendingCheck['recevable'] && $pendingCheck['lignesDejaProposees']===[2] && $pendingCheck['doublonsBloquants']===[2],
        'proposition partiellement recoupée dans un autre lot');
    rejects(409,fn()=>$call($g,'ajouter_depenses',$overlap),'pas de doublon en attente même sans simulation');
    ok($preview(['document'=>$code($accounting)]+$overlap)['recevable'],'les propositions en attente d’un autre compte sont privées');
    $pending=McpDrafts::pending($admin,[]);
    ok(count($pending)===4 && $diag()['indicateurs']['ecritures']===2,'conseil en proposition sans effet sur les chiffres');
    $decision=fn($r)=>$s->tx(fn()=>McpDrafts::decide($admin,$cfg,['id'=>$r['id'],'accept'=>true,'confirm'=>true]));
    foreach ($pending as $r) {
        if ($r['kind']==='expense') {
            $s->run("UPDATE exercises SET start='2041-12-01' WHERE id=?",[$first]);
            rejects(422,fn()=>$decision($r),'période modifiée avant la décision');
            $s->run("UPDATE exercises SET start='2041-10-01' WHERE id=?",[$first]);
            $s->run("UPDATE records SET deleted=1 WHERE kind='document'");
            rejects(403,fn()=>$decision($r),'pièce indisponible lors de la validation');
            $s->run("UPDATE records SET deleted=0 WHERE kind='document'");
        }
        $decision($r);
    }
    $record=fn($kind)=>decode($s->one('SELECT data FROM records WHERE kind=?',[$kind])['data']);
    ok($record('contract')['supplier']==='Exemple' && $record('saving')['status']==='Estimé' && $record('saving')['amount']===3456
        && $record('work')['amount']===123456 && $diag()['indicateurs']['ecritures']===3 && $diag()['indicateurs']['travauxBudgetVote']===123456,
        'contrat, économie estimée, chantier justifié et lot validé');
    foreach (['publier','approuver','envoyer_question','modifier','supprimer'] as $name)
        rejects(422,fn()=>$call($accounting,$name,$year),'opération humaine uniquement');

    $batch=array_map(fn($i)=>['reference'=>'lot-'.$i,'montantCentimes'=>$i]+$invoice,range(1,25));
    $add(['requete'=>'pagination-25','lignes'=>$batch]+$ref);
    $otherFile=$upload($first,'B','FICTIF B');
    $private=McpDocuments::link($otherFile+['pages'=>1],1)+['reference'=>'autre-piece','amount'=>'1000.00','type'=>'Facture']+$record('expense');
    $s->tx(fn()=>Records::save($admin,$first,['kind'=>'expense','rev'=>0,'data'=>$private]));
    $current=$diag();
    $request=['revision'=>$current['exercice']['rev']]+$explain;
    $pageOne=$call($g,'expliquer_poste',$request)['structuredContent'];
    $pageTwo=$call($g,'expliquer_poste',['page'=>2]+$request)['structuredContent'];
    $amounts=array_column([...$pageOne['lignes'],...$pageTwo['lignes']],'montant');
    ok($pageOne['pages']===2 && count($pageOne['lignes'])===25 && count($pageTwo['lignes'])===3
        && $pageTwo['lignesDetaillees']===28 && $pageTwo['lignesNonDetaillees']===1,'pagination du détail après filtrage des justificatifs');
    ok(!in_array(100000,$amounts,true) && array_sum($amounts)+100000===$current['indicateurs']['depenses']
        && $pageOne['mois'][0]['depenses']===$current['indicateurs']['depenses'],'le PDF non sélectionné reste uniquement dans les totaux');
    $tryOther=['lignes'=>[['reference'=>'autre-ref','montantCentimes'=>100000]+$invoice]]+$similar;
    $checkOther=$call($g,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>$tryOther])['structuredContent'];
    ok(!$checkOther['ressemblancesAVerifier'],'aucun rapprochement indirect avec une pièce non autorisée');

    // Les accès déjà émis ne gagnent pas la lecture des rubriques.
    $catalog=fn($key)=>array_column(McpTools::catalog($s,$context($key)),'name');
    foreach ([$accounting,$g] as $legacy) {
        ok(array_key_exists('featureModes',$legacy['settings']) && $legacy['settings']['featureModes']===null
            && !in_array('lire_synthese',$catalog($legacy),true),'ancien accès sans synthèse supplémentaire');
        rejects(422,fn()=>$call($legacy,'lire_synthese',['fonctionnalite'=>'expense']+$year),'aucune synthèse par appel direct avec une ancienne clé');
        foreach (['lister_chantiers','ajouter_depenses_travaux'] as $name)
            rejects(422,fn()=>$call($legacy,$name,$year),'aucun droit implicite sur les chantiers avec une ancienne clé · '.$name);
    }

    $s->run("UPDATE exercises SET state='Publié' WHERE id=?",[$second]);
    $byFeature=fn($modes,$args=[])=>$issue($admin,['featureModes'=>$modes]+$args+['grant'=>$accounting['settings']['grant']]+$selected);
    foreach ([null,'read',['action'],['publication'=>'read'],['action'=>'mixed'],['contract'=>false],['expense'=>['read']]] as $bad)
        rejects(422,fn()=>$byFeature($bad,['kpi'=>true]),'format, fonctionnalité ou mode non admis');
    rejects(422,fn()=>$byFeature([]),'aucun droit de lecture ou de création');
    foreach ([['mode'=>'read'],['creations'=>[]],['exercises'=>[]],['exercises'=>['2099-2100']]] as $bad)
        rejects(422,fn()=>$byFeature(['action'=>'read'],$bad),'schémas incompatibles ou exercice indisponible');
    foreach ([[],['confirmDirect'=>false],['confirmDirect'=>1]] as $bad)
        rejects(422,fn()=>$byFeature(['action'=>'read','question'=>'direct'],$bad),'un ajout direct même isolé exige une confirmation explicite');
    rejects(422,fn()=>$byFeature(['action'=>'propose'],['exercises'=>[$second]]),'pas de proposition sur un exercice publié seul');
    foreach (['expense','budget'] as $kind) {
        $write=[$kind=>'propose','action'=>'read'];
        rejects(422,fn()=>$byFeature($write,['documents'=>[$d1]]),'proposition comptable sans KPI · '.$kind);
        rejects(422,fn()=>$byFeature($write,['kpi'=>true]),'proposition comptable sans PDF · '.$kind);
    }

    // Une lecture seule sans KPI ni PDF compte uniquement les fiches actives de la rubrique et de l’exercice.
    foreach ([[$first,0],[$first,1],[$second,0],[$second,0]] as [$period,$deleted])
        $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed,deleted) VALUES (?,'action',?,?,1,1,?,?)",
            [$period,identifier(),encode(['title'=>'PRIVE_ACTION','owner'=>'PRIVE_NOM','description'=>'PRIVE_DESCRIPTION','status'=>'À faire']),now(),$deleted]);
    $counts=['action'=>1,'question'=>0,'assembly'=>0,'expense'=>$current['indicateurs']['ecritures'],
        'budget'=>1,'contract'=>1,'saving'=>1,'work'=>1];
    $readModes=array_fill_keys(array_keys($counts),'read');
    $readOnly=$byFeature($readModes);
    $names=$catalog($readOnly);
    sort($names);
    ok($readOnly['settings']['mode']==='read' && !$readOnly['settings']['kpi'] && !$readOnly['settings']['creations'] && $readOnly['settings']['featureModes']==$readModes
        && $names===['lire_synthese','lister_exercices'] && !McpTools::writes('lire_synthese'),'huit lectures sans création, indicateur ni PDF');
    $summary=fn($key,$kind,$period)=>$call($key,'lire_synthese',['exercice'=>$period,'fonctionnalite'=>$kind])['structuredContent'];
    foreach ($counts as $kind=>$count) {
        $response=$call($readOnly,'lire_synthese',['fonctionnalite'=>$kind]+$year);
        $data=$response['structuredContent'];
        ok($data['fonctionnalite']===$kind && $data['mode']==='read' && $data['nombre']===$count && array_sum((array)$data['repartition'])===$count
            && !preg_match('/PRIVE_|Fictif|AB-01|Exemple|Éclairage|123456|12000|3456|100000|'.$current['indicateurs']['depenses'].'/i',encode($response)),
            'synthèse sans libellé individuel, nom ni montant · '.$kind);
    }
    ok($summary($readOnly,'action',$second)['nombre']===2,'lecture de l’exercice publié autorisé');
    rejects(403,fn()=>$summary($readOnly,'action',$third),'synthèse hors des exercices autorisés');
    rejects(422,fn()=>$call($readOnly,'lire_synthese',['fonctionnalite'=>'action','detail'=>true]+$year),'aucun détail individuel par paramètre');
    rejects(422,fn()=>$call($readOnly,'lire_indicateurs',$year),'lecture des dépenses sans accès aux KPI');
    $toggleAction=fn($enabled)=>$s->tx(fn()=>Modules::save($admin,['enabled'=>['action'=>$enabled]+Modules::settings($s)['enabled'],
        'rev'=>Modules::settings($s)['rev'],'confirm'=>true]));
    $toggleAction(false);
    rejects(403,fn()=>$summary($readOnly,'action',$first),'lecture suspendue dès la désactivation du module');
    rejects(422,fn()=>$byFeature(['action'=>'read'],['grant'=>$readOnly['settings']['grant']]),'pas de nouveau droit sur un module désactivé');
    $toggleAction(true);
    $currentKey=$readOnly;
    foreach (['propose','direct'] as $mode) {
        $currentKey=$byFeature(['question'=>$mode],['grant'=>$currentKey['settings']['grant'],'confirmDirect'=>$mode==='direct']);
        ok($currentKey['settings']['mode']===$mode && $currentKey['settings']['creations']===['question']
            && in_array('creer_question',$catalog($currentKey),true),'une seule rubrique sans KPI ni PDF · '.$mode);
        $published=$summary($currentKey,'question',$second);
        ok($published['modeAutorise']===$mode && $published['mode']==='read','écriture suspendue sur l’exercice publié · '.$mode);
    }
    $onlyKpi=$byFeature([],['grant'=>$currentKey['settings']['grant'],'kpi'=>true]);
    ok($onlyKpi['settings']['featureModes']===[] && $onlyKpi['settings']['mode']==='read' && !$onlyKpi['settings']['creations']
        && !in_array('lire_synthese',$catalog($onlyKpi),true),'liste explicite vide avec KPI seuls');

    // Un même conseiller peut lire les actions, proposer des dépenses et créer des budgets.
    $modes=['expense'=>'propose','action'=>'read','budget'=>'direct'];
    $delegate=['member'=>$member->user->id,'grant'=>$g['settings']['grant'],'featureModes'=>$modes,'kpi'=>true,'documents'=>[$d1]]+$selected;
    rejects(422,fn()=>$issue($admin,$delegate),'accord direct également obligatoire sur une délégation');
    $entry=$issue($admin,['confirmDirect'=>true]+$delegate)['settings']['delegations'][0];
    $claim=['grant'=>$entry['grant']];
    rejects(403,fn()=>$issue($member,['featureModes'=>['action'=>'direct'],'confirmDirect'=>true]+$claim),'le conseiller ne peut pas augmenter ses droits');
    $mixed=$issue($member,$claim);
    $mixedCtx=$context($mixed);
    foreach ([$entry,$mixed['settings'],$mixedCtx] as $access) {
        $creations=$access['creations'];
        sort($creations);
        ok($access['featureModes']==$modes && $access['mode']==='mixed' && $creations===['budget','expense'],
            'mêmes droits distincts dans la délégation, la clé récupérée et le contexte');
    }
    foreach ($modes as $kind=>$mode)
        ok($summary($mixed,$kind,$first)['mode']===$mode,'mode de la rubrique dans la synthèse · '.$kind);
    rejects(403,fn()=>$summary($mixed,'assembly',$first),'pas de synthèse pour une rubrique omise');
    $ask=['requete'=>'action-interdite','titre'=>'Action fictive']+$year;
    foreach (['creer_action'=>$ask,'creer_point_ag'=>['proposition'=>'Texte','date'=>'2041-11-18']+$ask] as $tool=>$args) {
        rejects(422,fn()=>$call($mixed,$tool,$args),'création indisponible · '.$tool);
        rejects(422,fn()=>$call($mixed,'verifier_ajout',['outil'=>$tool,'arguments'=>$args]),'simulation indisponible · '.$tool);
        rejects(403,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$mixedCtx,$tool,$args)),'contrôle du domaine au moment de créer · '.$tool);
    }
    $source=['document'=>$code($mixed)]+$year;
    $charge=['requete'=>'mixte-charge','lignes'=>[['reference'=>'AB-MIXTE']+$invoice]]+$source;
    $vote=['requete'=>'mixte-budget','lignes'=>[['poste'=>'Ascenseurs','version'=>'Voté']+$line]]+$source;
    $simulate=fn($tool,$args)=>$call($mixed,'verifier_ajout',['outil'=>$tool,'arguments'=>$args])['structuredContent'];
    rejects(422,fn()=>$call($mixed,'ajouter_depenses',['mode'=>'direct']+$charge),'pas de changement de mode depuis une création');
    rejects(422,fn()=>$simulate('ajouter_depenses',['featureModes'=>['expense'=>'direct']]+$charge),'pas de changement de droits depuis une simulation');
    rejects(409,fn()=>$call($mixed,'ajouter_budgets',['exercice'=>$second]+$vote),'le droit direct ne contourne pas la publication');
    $removePdf=fn($removed)=>$s->run("UPDATE records SET deleted=? WHERE exercise=? AND kind='document' AND id=?",[$removed,$first,$d1['id']]);
    $removePdf(1);
    ok($summary($mixed,'expense',$first)['mode']==='read' && $summary($mixed,'budget',$first)['mode']==='read',
        'proposition et ajout direct suspendus dès le retrait du seul PDF choisi');
    rejects(403,fn()=>$s->tx(fn()=>McpDrafts::submit($s,$mixedCtx,'ajouter_budgets',$vote)),'PDF retiré entre le choix et la saisie directe');
    $removePdf(0);
    foreach (['ajouter_depenses'=>[$charge,'propose','pending'],'ajouter_budgets'=>[$vote,'direct','applied']] as $tool=>[$args,$mode,$state]) {
        $check=$simulate($tool,$args);
        $result=$call($mixed,$tool,$args)['structuredContent'];
        ok($check['mode']===$mode && $check['recevable'] && $result['mode']===$mode && $result['etat']===$state,
            'même mode effectif à la simulation et à la création · '.$tool);
        $repeat=$call($mixed,$tool,$args)['structuredContent'];
        ok($repeat['dejaRecue'] && $repeat['mode']===$mode && $repeat['etat']===$state,'renvoi idempotent avec le bon mode · '.$tool);
    }
    $pending=McpDrafts::pending($admin,[]);
    ok(array_column($pending,'kind')===['expense'] && $summary($mixed,'budget',$first)['nombre']===2
        && $summary($mixed,'expense',$first)['nombre']===$counts['expense'],'seul le budget est enregistré avant décision');
    $again=['requete'=>'mixte-recoupement','lignes'=>[['reference'=>'AB-AUTRE']+$invoice,...$charge['lignes']]]+$source;
    ok($simulate('ajouter_depenses',$again)['lignesDejaProposees']===[2],'les propositions en attente restent contrôlées en mode mixte');
    rejects(409,fn()=>$call($mixed,'ajouter_depenses',$again),'lot recoupant une proposition mixte');

    // Changer le mode d’une seule rubrique, sans révoquer la clé ni effacer la proposition de test.
    $saved=decode($s->one('SELECT policy FROM mcp_grant_options WHERE admin=?',[$member->user->id])['policy']);
    $setPolicy=fn($value)=>$s->run('UPDATE mcp_grant_options SET policy=? WHERE admin=?',[encode($value),$member->user->id]);
    $changed=$saved;
    $changed['featureModes']['expense']='direct';
    $setPolicy($changed);
    rejects(403,fn()=>$decision($pending[0]),'la décision exige toujours le droit de proposer sur cette rubrique');
    $setPolicy($saved);
    $decision($pending[0]);
    ok($summary($mixed,'expense',$first)['nombre']===$counts['expense']+1 && !McpDrafts::pending($admin,[]),
        'une seule dépense après validation avec le droit rétabli');

    // L'appel de fonds est une fiche privée. Seules les écritures de charges alimentent le réalisé.
    $provision=['type'=>'Provision','compte'=>'70100000','reference'=>'APPEL-1','poste'=>'Appels de fonds','montantCentimes'=>11000]+$invoice;
    $regular=['type'=>'Régularisation','nature'=>'Charge','compte'=>'60201500','reference'=>'REG-1',
        'poste'=>'Électricité du parking','montantCentimes'=>4000]+$invoice;
    $estimate=['nature'=>'Charge estimée','reference'=>'REG-2','poste'=>'Eau','compte'=>'60100000','montantCentimes'=>350]+$regular;
    $estimateCredit=['nature'=>'Estimation créditrice','reference'=>'REG-3','montantCentimes'=>-175]+$estimate;
    $adjustment=['nature'=>'Régularisation créditrice','reference'=>'REG-4','montantCentimes'=>-75]+$estimate;
    $out=['nature'=>'Ventilation interne','groupeTransfert'=>'vent-test-01','reference'=>'VENT-1','montantCentimes'=>-850]+$regular;
    $in=['compte'=>'60203000','reference'=>'VENT-2','poste'=>'Électricité garages','montantCentimes'=>850,'page'=>2]+$out;
    $rows=[['reference'=>'FAC-TEST','montantCentimes'=>1000]+$invoice,$in,$provision,$regular,$estimate,
        $estimateCredit,$adjustment,$out,['reference'=>'AV-TEST','montantCentimes'=>-200]+$credit];
    $proposal=['requete'=>'charges-et-appels','lignes'=>$rows]+$source;
    $propose=fn($args)=>$call($mixed,'ajouter_depenses',$args)['structuredContent'];
    $before=$call($mixed,'diagnostiquer_exercice',$year)['structuredContent'];
    $count=fn()=>$summary($mixed,'expense',$first)['nombre'];
    $initialCount=$count();
    $revision=['revisionAttendue'=>$before['exercice']['rev']];
    rejects(422,fn()=>$call($onlyKpi,'ajouter_depenses',$revision+$proposal),'les indicateurs seuls ne permettent aucune régularisation');
    $direct=$byFeature(['expense'=>'direct'],['grant'=>$onlyKpi['settings']['grant'],'kpi'=>true,'documents'=>[$d1],'confirmDirect'=>true]);
    $directSource=['document'=>$code($direct)]+$year;
    $sendDirect=fn($args)=>$call($direct,'ajouter_depenses',$args+$directSource)['structuredContent'];
    $inspect=fn($rows)=>$simulate('ajouter_depenses',['lignes'=>$rows]+$proposal);
    $schema=array_column(McpTools::catalog($s,$mixedCtx),'inputSchema','name')['ajouter_depenses'];
    $items=$schema['properties']->lignes['items'];
    ok(!array_diff(['Facture','Avoir','Provision','Régularisation'],$items['properties']['type']['enum'])
        && !array_diff(array_column([$regular,$estimate,$estimateCredit,$adjustment,$out],'nature'),$items['properties']['nature']['enum'])
        && isset($items['properties']['groupeTransfert']) && !$items['additionalProperties']
        && !array_intersect(['nature','compte','groupeTransfert'],$items['required']) && !in_array('revisionAttendue',$schema['required'],true),
        'catalogue des types et traitements, compatible avec les factures et avoirs sans compte ni révision');
    foreach ([$provision,$regular] as $entry) {
        foreach (['compte','fournisseur','reference'] as $field)
            rejects(422,fn()=>$inspect([array_diff_key($entry,[$field=>1])]),$entry['type'].' sans '.$field);
        foreach (['6020150','602015000','60201A00',60201500] as $account)
            rejects(422,fn()=>$inspect([['compte'=>$account]+$entry]),$entry['type'].' avec compte invalide');
        rejects(422,fn()=>$sendDirect(['requete'=>'sans-revision','lignes'=>[$entry]]),$entry['type'].' sans révision à la création');
    }
    foreach ([$invoice,$credit,$provision] as $entry)
        rejects(422,fn()=>$inspect([['nature'=>'Charge']+$entry]),'nature interdite sur '.$entry['type']);
    foreach ([$invoice,$credit,$provision,$regular] as $entry)
        rejects(422,fn()=>$inspect([['groupeTransfert'=>'vent-test-01']+$entry]),'groupe hors ventilation sur '.$entry['type']);
    foreach ([$invoice,$credit,$provision,$regular] as $entry) {
        rejects(422,fn()=>$inspect([['compte'=>'67100100']+$entry]),$entry['type'].' sur compte de travaux');
        rejects(422,fn()=>$inspect([['poste'=>'671 · Travaux']+$entry]),$entry['type'].' sur poste de travaux');
    }
    foreach (['67100000 · Honoraires sur travaux','67100100- Travaux','67100100Travaux'] as $post) {
        rejects(422,fn()=>$inspect([['poste'=>$post]+$invoice]),'compte 671 sans chantier dans les dépenses courantes');
        rejects(422,fn()=>$simulate('ajouter_budgets',['lignes'=>[['poste'=>$post]+$vote['lignes'][0]]]+$vote),
            'aucun budget courant sur un compte 671, même en simulation');
    }
    foreach ([$provision,$regular,$estimate,$estimateCredit,$adjustment] as $entry)
        foreach ([0,-$entry['montantCentimes']] as $amount)
            rejects(422,fn()=>$inspect([['montantCentimes'=>$amount]+$entry]),'montant nul ou signe inversé · '.($entry['nature']??$entry['type']));
    rejects(422,fn()=>$inspect([array_diff_key($regular,['nature'=>1])]),'régularisation sans traitement comptable');
    rejects(422,fn()=>$inspect([['nature'=>'Autre']+$regular]),'traitement comptable inconnu');
    foreach (['garageShare'=>true,'transferGroup'=>'vent-test-01','work'=>'test','matched'=>true,'share'=>true] as $field=>$value)
        rejects(422,fn()=>$inspect([[$field=>$value]+$out,$in]),'champ interne interdit · '.$field);
    $otherOut=['groupeTransfert'=>'vent-test-02','reference'=>'VENT-3','montantCentimes'=>-310]+$out;
    $otherIn=['groupeTransfert'=>'vent-test-02','reference'=>'VENT-4','montantCentimes'=>310,'compte'=>'60200000']+$in;
    $invalidPairs=[
        'groupe absent'=>[array_diff_key($out,['groupeTransfert'=>1]),array_diff_key($in,['groupeTransfert'=>1])],
        'ligne isolée'=>[$out],
        'groupes distincts'=>[$out,['groupeTransfert'=>'vent-test-02']+$in],
        'même compte'=>[$out,['compte'=>$out['compte']]+$in],
        'dates différentes'=>[$out,['date'=>'2041-11-19']+$in],
        'montants nuls'=>[['montantCentimes'=>0]+$out,['montantCentimes'=>0]+$in],
        'écart d’un centime'=>[$out,['montantCentimes'=>851]+$in],
        'même signe'=>[$out,['montantCentimes'=>-850]+$in],
        'trois lignes équilibrées'=>[$out,['montantCentimes'=>540]+$in,['groupeTransfert'=>'vent-test-01']+$otherIn],
        'solde global nul mais groupes déséquilibrés'=>[$out,['montantCentimes'=>310]+$in,$otherOut,['montantCentimes'=>850]+$otherIn],
    ];
    foreach ($invalidPairs as $label=>$pair) {
        rejects(422,fn()=>$inspect($pair),'simulation de ventilation · '.$label);
        rejects(422,fn()=>$sendDirect(['requete'=>'lot-invalide','lignes'=>[$provision,...$pair]]+$revision),'lot direct indivisible · '.$label);
    }
    foreach (['',42,"vent\ntest",str_repeat('x',81)] as $group)
        rejects(422,fn()=>$inspect([['groupeTransfert'=>$group]+$out,['groupeTransfert'=>$group]+$in]),'identifiant de ventilation invalide');
    $balanced=$inspect([$otherIn,$out,$otherOut,$in]);
    ok($balanced['recevable'] && $balanced['pairesTransfert']===2 && $balanced['impactChargesCentimes']===0
        && $balanced['provisionsCentimes']===0,'deux ventilations entrelacées contrôlées par groupe');
    $check=$inspect($rows);
    ok($check['recevable'] && $check['mode']==='propose' && $check['revisionAttendue']===$revision['revisionAttendue']
        && $check['totalCentimes']===15900 && $check['impactChargesCentimes']===4900 && $check['provisionsCentimes']===11000
        && $check['pairesTransfert']===1 && !McpDrafts::pending($admin,[]),'simulation du lot mixte, montant brut et effet sur le réalisé');
    rejects(422,fn()=>$propose($proposal),'révision obligatoire même si la première ligne reste une facture');
    foreach ([null,true,(string)$revision['revisionAttendue']] as $invalidRevision)
        rejects(422,fn()=>$propose(['revisionAttendue'=>$invalidRevision]+$proposal),'révision attendue entière pour le lot mixte');
    rejects(403,fn()=>$propose(['document'=>$directSource['document']]+$revision+$proposal),'pièce liée à une autre clé');

    $funds=['requete'=>'appel-direct','lignes'=>[['reference'=>'APPEL-2']+$provision]]+$directSource;
    $check=$call($direct,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>$funds])['structuredContent'];
    ok($check['recevable'] && $check['impactChargesCentimes']===0 && $check['provisionsCentimes']===11000
        && $check['pairesTransfert']===0,'appel de fonds seul sans effet sur les charges');
    $funds+=['revisionAttendue'=>$check['revisionAttendue']];
    ok($sendDirect($funds)['etat']==='applied' && $sendDirect($funds)['dejaRecue'],'appel direct idempotent avec la révision initiale');
    $diagnose=fn()=>$call($direct,'diagnostiquer_exercice',$year)['structuredContent'];
    $afterFunds=$diagnose();
    $coverage=$before['justificatifs'];
    ++$coverage['lignes']['provisions']['avecPage'];
    ++$coverage['lignes']['provisions']['total'];
    ok($afterFunds['indicateurs']===$before['indicateurs'] && $afterFunds['justificatifs']===$coverage
        && $count()===$initialCount+1,'provision enregistrée une seule fois, hors KPI et couverture des charges');
    rejects(409,fn()=>$propose($revision+$proposal),'révision obsolète après ajout d’une provision');
    $proposal+=['revisionAttendue'=>$inspect($rows)['revisionAttendue']];
    $result=$propose($proposal);
    ok($result['etat']==='pending' && $result['nombre']===9 && $propose($proposal)['dejaRecue']
        && $inspect($rows)['lignesDejaProposees']===range(1,9),'un seul lot en attente, toutes les lignes protégées contre les doublons');
    $modified=$rows;
    $modified[3]['nature']='Charge estimée';
    rejects(409,fn()=>$propose(['lignes'=>$modified]+$proposal),'même requête avec une nature modifiée');
    $pending=McpDrafts::pending($admin,[]);
    ok(count($pending)===1 && $diagnose()['indicateurs']===$before['indicateurs'],'aucune régularisation avant décision');
    rejects(403,fn()=>$s->tx(fn()=>McpDrafts::decide($member,$cfg,['id'=>$pending[0]['id'],'confirm'=>true,'accept'=>true])),
        'le conseiller ne peut pas valider son lot');
    $removePdf(1);
    rejects(403,fn()=>$decision($pending[0]),'retrait du PDF avant décision sur la ventilation');
    $removePdf(0);
    $setPolicy($changed);
    rejects(403,fn()=>$decision($pending[0]),'changement de droits avant décision sur la ventilation');
    $setPolicy($saved);
    $decision($pending[0]);
    rejects(409,fn()=>$decision($pending[0]),'une seule décision sur le lot mixte');
    $after=$diagnose();
    $kpi=$after['indicateurs'];
    ok($propose($proposal)['etat']==='applied' && !McpDrafts::pending($admin,[]) && $count()===$initialCount+10
        && $kpi['depenses']===$before['indicateurs']['depenses']+4900 && $kpi['ecritures']===$before['indicateurs']['ecritures']+8
        && $after['controles']['postes']['concordant'] && $after['controles']['mois']['concordant']
        && $after['justificatifs']['lignes']['charges']['avecPage']===$before['justificatifs']['lignes']['charges']['avecPage']+8,
        'réalisé du lot validé conforme à la simulation, hors provisions et sans double compte');
    ok($after['justificatifs']['lignes']['provisions']['avecPage']===$afterFunds['justificatifs']['lignes']['provisions']['avecPage']+1,
        'lien de la provision contrôlé séparément des charges courantes');
    ok($kpi['parkingAvant']===4000 && $kpi['partGarages']===-850 && $kpi['parkingNet']===3150 && $kpi['electriciteResidence']===4000,
        'réaffectation du parking vers les garages sans variation de l’électricité de la résidence');
    $entries=fn()=>array_column(array_column($admin->view($first)['records']['expense'],'data'),null,'reference');
    $stored=$entries();
    ok($stored['VENT-1']['garageShare'] && !$stored['VENT-2']['garageShare'] && !empty($stored['VENT-1']['transferGroup'])
        && $stored['VENT-1']['transferGroup']===$stored['VENT-2']['transferGroup'] && !isset($stored['APPEL-1']['nature']),
        'groupe conservé et marquage automatique de la seule ligne négative du compte parking');
    foreach ($rows as $item) {
        $entry=$stored[$item['reference']];
        ok($entry['type']===$item['type'] && ($entry['nature']??null)===($item['nature']??null)
            && ($entry['accountCode']??null)===($item['compte']??null) && $entry['amount']===$item['montantCentimes']
            && !$entry['share'] && $entry['references'][0]===['document'=>$d1['id'],'page'=>$item['page'],'file'=>$d1['file']],
            'écriture privée, signée en centimes et liée à la page autorisée · '.$item['reference']);
    }
    $reuse=['requete'=>'groupe-reutilise','lignes'=>[['groupeTransfert'=>'vent-test-01']+$otherOut,['groupeTransfert'=>'vent-test-01']+$otherIn]]+$directSource;
    $check=$call($direct,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>$reuse])['structuredContent'];
    ok(!$check['recevable'] && $check['doublonsBloquants']===[1,2],'groupe déjà utilisé malgré deux références inédites');
    rejects(409,fn()=>$sendDirect(['revisionAttendue'=>$check['revisionAttendue']]+$reuse),'réutilisation du groupe dans le même exercice');

    $refusal=['requete'=>'ventilation-refusee','revisionAttendue'=>$after['exercice']['rev'],'lignes'=>[$otherOut,$otherIn]]+$source;
    $propose($refusal);
    $pending=McpDrafts::pending($admin,[]);
    $s->tx(fn()=>McpDrafts::decide($admin,$cfg,['id'=>$pending[0]['id'],'confirm'=>true,'accept'=>false]));
    ok($propose($refusal)['etat']==='rejected' && !McpDrafts::pending($admin,[]) && $diagnose()['indicateurs']===$kpi,
        'le refus vaut pour les deux lignes, même après renvoi de la proposition');
    $transfer=['requete'=>'autre-ventilation','revisionAttendue'=>$after['exercice']['rev']];
    rejects(409,fn()=>$sendDirect(['lignes'=>[$otherOut,['reference'=>'VENT-2']+$otherIn]]+$transfer),'doublon sur la deuxième ligne de ventilation');
    ok($diagnose()['exercice']['rev']===$transfer['revisionAttendue'] && !isset($entries()['VENT-3']),'aucune demi-ventilation après conflit');

    // Deux personnes retiennent le même groupe avant que l'administrateur ne statue.
    $propose(['requete'=>'ventilation-concurrente','lignes'=>[['reference'=>'VENT-5']+$otherOut,['reference'=>'VENT-6']+$otherIn]]+$transfer+$source);
    $pending=McpDrafts::pending($admin,[]);
    $transfer+=['lignes'=>[$otherOut,$otherIn]];
    $check=$simulate('ajouter_depenses',$transfer+$source);
    ok(!$check['recevable'] && $check['lignesDejaProposees']===[1,2] && $check['doublonsBloquants']===[1,2],
        'le groupe d’une proposition du même membre bloque les deux lignes, même avec des références différentes');
    rejects(409,fn()=>$propose($transfer+$source),'réutilisation du groupe dans une seconde proposition');
    $check=$call($direct,'verifier_ajout',['outil'=>'ajouter_depenses','arguments'=>$transfer+$directSource])['structuredContent'];
    ok($check['recevable'] && !$check['lignesDejaProposees'],'les groupes en attente d’une autre clé restent privés');
    $sendDirect($transfer);
    rejects(409,fn()=>$decision($pending[0]),'groupe utilisé par un autre compte entre proposition et décision');
    $stored=$entries();
    ok(!isset($stored['VENT-5']) && !isset($stored['VENT-6']) && $count()===$initialCount+12
        && count(McpDrafts::pending($admin,[]))===1,'la proposition en conflit reste en attente sans écriture partielle');
    ok(!$stored['VENT-3']['garageShare'] && $diagnose()['indicateurs']['partGarages']===-850,
        'une autre destination du compte parking ne crée pas de part garages');
})($root);
