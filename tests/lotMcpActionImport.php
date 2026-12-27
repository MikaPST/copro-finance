<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $base=$root.'/mcp-actions-import';
    mkdir($base,0700);
    $s=new Store($base,true);
    $s->installSchema();
    $accounts=new LocalAccounts($s,true);
    $id=Identity::LOCAL_MIN+1;
    $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',
        [$id,'Administrateur','actions@example.invalid','administrator','inutilisé']);
    $admin=new Portal($s,LocalAccounts::identity($accounts->user($id)));
    $cfg=['auth_mode'=>'local','portal'=>'https://exemple.invalid'];
    $year='2041-2042';
    $admin->create(['id'=>$year,'title'=>'Test actions','start'=>'2041-10-01','end'=>'2042-09-30']);
    $read=new Store($base,readOnly:true);
    $issue=static function(array $args) use($s,$admin,$cfg,$year): string {
        $args+=['grant'=>McpAccess::settings($admin,$cfg)['grant'],'exercises'=>[$year],'days'=>7,
            'kpi'=>false,'documents'=>[],'confirm'=>true,'confirmDirect'=>true];
        return $s->tx(fn()=>McpAccess::issue($admin,$cfg,$args))['token'];
    };
    $context=fn($key)=>McpAccess::context($s,$cfg,'Bearer '.$key,$accounts);
    $tools=fn($key)=>array_column(McpTools::catalog($read,$context($key)),null,'name');
    $call=static function($key,$name,$args) use($s,$read,$context): array {
        $write=McpTools::writes($name);
        $db=$write?$s:$read;
        return $db->tx(fn()=>McpTools::call($db,$context($key),$name,(array)json_decode(encode($args))),$write)['structuredContent'];
    };
    $tool='importer_actions';
    $a=['titre'=>'Revoir les devis','statut'=>'En cours','priorite'=>'Haute','echeance'=>'2042-10-12',
        'description'=>"Une étape\nUne autre",'etiquettes'=>['Étude','Entretien','étude']];
    $b=['titre'=>'Visiter le jardin','statut'=>'Terminé'];
    $batch=['exercice'=>$year,'requete'=>'lot-actions-001','actions'=>[$a,$b]];
    $preview=fn($key,$args)=>$call($key,'verifier_ajout',['outil'=>$tool,'arguments'=>$args]);
    foreach ([['mode'=>'direct','creations'=>['action'],'kpi'=>true],['featureModes'=>['action'=>'read']],
        ['featureModes'=>['action'=>'propose']],['featureModes'=>['assembly'=>'direct']]] as $rights) {
        $key=$issue($rights);
        ok(!isset($tools($key)[$tool]),'aucun import sans droit direct explicite sur Actions');
        rejects(422,fn()=>$preview($key,$batch),'simulation interdite sans le droit d’import');
        rejects(422,fn()=>$call($key,$tool,$batch),'import interdit sans le droit d’import');
    }
    $key=$issue(['featureModes'=>['action'=>'direct']]);
    $catalog=$tools($key);
    $schema=$catalog[$tool]['inputSchema'];
    ok(!isset($catalog['lister_pdf']) && in_array('preuveSimulation',$schema['required'],true)
        && in_array('revisionAttendue',$schema['required'],true)
        && $schema['properties']->actions['items']['properties']['statut']['enum']===['À faire','En cours','Terminé'],
        'trois statuts existants, révision et preuve exigées sans PDF ni KPI');
    $simulate=fn($cards)=>$preview($key,['actions'=>$cards]+$batch);
    $count=fn()=>$call($key,'lire_synthese',['exercice'=>$year,'fonctionnalite'=>'action']);
    foreach ([[],array_fill(0,26,$a),[$a,null],[$a,['titre'=>'Seul']],[$a,['statut'=>'Archivé']+$b],
        [$a,['priorite'=>'Urgente']+$b],[$a,['echeance'=>'2042-02-31']+$b],[$a,['owner'=>'Autre compte']+$b],
        [$a,['description'=>str_repeat('a',2001)]+$b],[$a,['etiquettes'=>['A,B']]+$b],
        [$a,['etiquettes'=>[str_repeat('é',41)]]+$b],[$a,['etiquettes'=>range(1,13)]+$b]] as $bad) {
        rejects(422,fn()=>$simulate($bad),'lot de cartes invalide');
    }
    rejects(422,fn()=>$preview($key,$batch+['export'=>[]]),'export brut refusé');
    rejects(422,fn()=>$call($key,'creer_action',['exercice'=>$year,'requete'=>'action-simple']+$b),'création classique limitée à À faire');
    $duplicate=$simulate([$a,['titre'=>' REVOIR  les Devis ']+$b]);
    ok(!$duplicate['recevable'] && $duplicate['doublonsBloquants']===[2] && !isset($duplicate['preuveSimulation']),'doublon interne bloqué');
    $signed=static function(array $args) use($key,$preview): array {
        $r=$preview($key,$args);
        return $args+['revisionAttendue'=>$r['revisionAttendue'],'preuveSimulation'=>$r['preuveSimulation']];
    };
    $test=$preview($key,$batch);
    ok($test['recevable'] && $test['parStatut']===['En cours'=>1,'Terminé'=>1]
        && !str_contains(encode($test),$a['titre']) && !$count()['nombre'],'simulation privée sans écriture');
    $ready=$signed($batch);
    rejects(422,fn()=>$call($key,$tool,$batch),'import sans simulation');
    $changed=$ready;
    $changed['actions'][0]['etiquettes']=['Différent'];
    rejects(409,fn()=>$call($key,$tool,$changed),'étiquette modifiée après simulation');
    $s->run('INSERT INTO action_shares VALUES(?,?,?,?,?)',[$year,'id','secret-fictif',time()+1000,encode(['selection'=>['scope'=>'board']])]);
    rejects(409,fn()=>$call($key,$tool,$ready),'partage activé avant enregistrement');
    $s->run('DELETE FROM action_shares WHERE exercise=?',[$year]);
    $call($key,'creer_action',['exercice'=>$year,'requete'=>'autre-action','titre'=>'Suivre le chantier']);
    rejects(409,fn()=>$call($key,$tool,$ready),'brouillon modifié, simulation à refaire');
    $cards=[$a,$b,['titre'=>'Établir le bilan','statut'=>'À faire']];
    for ($i=4;$i<=25;++$i) $cards[]=['titre'=>"Demande $i",'statut'=>'Terminé'];
    $ready=$signed(['actions'=>$cards]+$batch);
    $s->run("CREATE TRIGGER refus BEFORE INSERT ON records WHEN json_extract(NEW.data,'$.title')='Demande 25' BEGIN SELECT RAISE(ABORT,'test'); END");
    try { $call($key,$tool,$ready); throw new \RuntimeException('Erreur attendue sur la dernière carte'); }
    catch (\PDOException $e) { ok($count()['nombre']===1,'échec de la dernière carte, aucune création partielle'); }
    $s->run('DROP TRIGGER refus');
    $saved=$call($key,$tool,$ready);
    ok($saved['etat']==='applied' && $saved['nombre']===25 && $call($key,$tool,$ready)['dejaRecue'],'un lot de 25, renvoi sans doublon');
    $summary=$count();
    $counts=(array)$summary['repartition'];
    ok($summary['nombre']===26 && $counts['À faire']===2 && $counts['En cours']===1 && $counts['Terminé']===23,'aucune quatrième colonne');
    $rows=array_column(array_map(fn($r)=>decode($r['data']),$s->all("SELECT data FROM records WHERE kind='action'")),null,'title');
    $row=$rows[$a['titre']];
    ok($row['labels']==="Étude\nEntretien" && $row['description']===$a['description'] && $row['due']===$a['echeance']
        && $row['priority']==='Haute' && $rows[$b['titre']]['priority']==='Normale','étiquettes, description, échéance et priorité conservées');
    $retry=$preview($key,['actions'=>[$b],'requete'=>'lot-actions-002']+$batch);
    ok($retry['doublonsBloquants']===[1],'même carte dans un autre lot bloquée');
    $s->run("UPDATE exercises SET state='Publié' WHERE id=?",[$year]);
    ok(!isset($tools($key)[$tool]) && $count()['mode']==='read','aucun import dans un exercice publié');
})($root);
