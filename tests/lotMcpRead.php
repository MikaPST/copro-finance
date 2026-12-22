<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $dir=$root.'/lecture-mcp';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $s->db->exec("DROP TABLE mcp_draft_requests; DROP TABLE mcp_grant_options;
        DROP TABLE mcp_read_scope; DROP TABLE mcp_read_access; DELETE FROM schema_migrations WHERE version IN ('012.sql','019.sql')");
    $portal=new Portal($s,new Identity(Identity::LOCAL_MIN+1,['administrator'],local:true));
    $config=['auth_mode'=>'local','portal'=>'https://exemple.invalid'];
    $year='2040-2041';
    $create=fn()=>$s->tx(fn()=>$portal->create(['id'=>$year,'title'=>'PRIVE_TITRE','start'=>'2040-10-01','end'=>'2041-09-30']));
    $create();
    $settings=fn()=>McpAccess::settings($portal,$config);
    ok(!$settings()['active'] && !$s->one("SELECT 1 FROM sqlite_master WHERE name='mcp_read_access'"),
        'la consultation des paramètres ne migre pas et n’active pas le serveur');
    $grant=$s->tx(fn()=>McpAccess::issue($portal,$config,['days'=>7,'exercises'=>[$year],'grant'=>null,'confirm'=>true]));
    $secret=$grant['token'];
    ok($settings()['active'] && $settings()['allowed']===[$year] && !str_contains(encode([
        $settings(),$s->all('SELECT * FROM audit'),$s->all('SELECT * FROM mcp_read_access')]),$secret),
        'migration à la création, jeton absent des paramètres, de l’audit et de la table d’accès');
    $read=new Store($dir,readOnly:true);
    $forbidden=false;
    try {$read->run("UPDATE exercises SET title='Interdit'");} catch (\PDOException) {$forbidden=true;}
    ok($forbidden,'la connexion SQLite MCP refuse aussi une écriture directe');
    $scope=$read->all('SELECT id,start,end,rev,state,actual_status FROM exercises');
    $call=fn($kind)=>McpReadTools::call($read,$scope,$kind,['exercice'=>$year]);
    $empty=$call('lire_indicateurs');
    $diag=$call('diagnostiquer_exercice');
    ok($diag['controles']['mois']['concordant']===null && in_array('budget_absent',array_column($diag['alertes'],'code'),true),
        'diagnostic sans faux rapprochement à zéro');
    ok($empty['budget']===null && $empty['depenses']===null && $empty['consommePourcent']===null &&
        $empty['postesEnDepassement']===null && $empty['travauxBudgetVote']===null,'exercice vide sans faux zéros');
    $insert=static function(string $kind,string $id,array $data) use ($s,$year): void {
        $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed) VALUES (?,?,?,?,1,1,?)",[$year,$kind,$id,encode($data),now()]);
    };
    $doc=['file'=>'PRIVE_FILE','title'=>'PRIVE_TITRE','share'=>false];
    $insert('document','PRIVE_DOC',$doc);
    $ref=['document'=>'PRIVE_DOC','file'=>'PRIVE_FILE','page'=>3];
    $base=['category'=>'602 · Électricité','amount'=>10000,'references'=>[$ref],'share'=>false];
    $insert('budget','PRIVE_BUDGET',['version'=>'Initial']+$base);
    $insert('work','PRIVE_TRAVAUX',['title'=>'PRIVE_SITE','status'=>'Voté','amount'=>49000]);
    $expense=['supplier'=>'PRIVE_ENTREPRISE','date'=>'2040-10-05','type'=>'Facture','accountCode'=>'60201500']+$base;
    $insert('expense','a',$expense);
    $insert('expense','b',['amount'=>-500,'garageShare'=>true,'date'=>'2040-12-01']+$expense);
    $insert('expense','c',['amount'=>500,'accountCode'=>'60203000','references'=>[]]+$expense);
    $insert('expense','d',['category'=>'PRIVE_POSTE','amount'=>0,'accountCode'=>'60100000']+$expense);
    $insert('expense','e',['type'=>'Provision']+$expense);
    $insert('expense','f',['amount'=>800,'work'=>'PRIVE_TRAVAUX']+$expense);
    $info=$call('lire_indicateurs');
    $diag=$call('diagnostiquer_exercice');
    ok($diag['indicateurs']===array_intersect_key($info,$diag['indicateurs']) && $diag['controles']['mois']['concordant'] && $diag['controles']['postes']['concordant']
        && in_array('page_manquante',array_column($diag['alertes'],'code'),true) && !str_contains(encode($diag),'PRIVE_'),
        'diagnostic cohérent, justificatifs manquants et confidentialité');
    $months=$call('lire_mois')['mois'];
    $posts=$call('lire_postes')['postes'];
    $coverage=$call('verifier_justificatifs');
    ok($info['budget']===10000 && $info['depenses']===10000 && $info['consommePourcent']==100 &&
        $info['ecartDepensesMoinsBudget']===0 && $info['travauxBudgetVote']===49000 && $info['travauxDepenses']===800 &&
        $info['ecritures']===4 && $info['postesEnDepassement']===0,'KPI MCP conformes, travaux et provisions séparés');
    ok($info['parkingAvant']===10000 && $info['parkingNet']===9500 && $info['partGarages']===-500 &&
        $info['electriciteResidence']===10000 && $months[1]['depenses']===null && $months[2]['parkingNet']===-500 &&
        count($months)===12 && $coverage['lignes']['charges']['sansPage']===1,'séries signées et qualité des renvois');
    ok(!str_contains(encode([$posts,$months,$info,$coverage]),'PRIVE_') && count($posts)===2,
        'aucun libellé libre, fournisseur, nom de fichier ou identifiant interne');
    $s->run('UPDATE records SET data=? WHERE kind=?',[encode($doc+['restrictedFiles'=>['PRIVE_FILE']]),'document']);
    ok($call('verifier_justificatifs')['lignes']['charges']['avecPage']===0,'version signalée exclue des contrôles de pages');
    $s->run('UPDATE mcp_read_access SET expires=?',[time()-1]);
    rejects(401,fn()=>McpAccess::authorize($read,$config,'Bearer '.$secret),'jeton expiré');
    $s->run('UPDATE mcp_read_access SET expires=?',[time()+3600]);
    ExerciseLifecycle::delete($portal,$year,['confirm'=>true,'identifier'=>$year,'rev'=>$s->year($year)['rev']]);
    $create();
    ok(!$settings()['active'] && !$settings()['allowed'],'la recréation de la même année ne réactive pas un accès');
})($root);
