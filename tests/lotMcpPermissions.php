<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $base=$root.'/mcp-permissions';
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
    $old=$context($grant);
    ok(count(McpTools::catalog($s,$old))===7 && $old['mode']==='read' && !$old['documents'] && !$old['detail'],'ancienne clé limitée à sept lectures');
    foreach([$other,$reader,$syndic] as $i=>$p)rejects(403,fn()=>McpAccess::settings($p,$cfg),'compte sans délégation '.$i);
    foreach(['creer_question','creer_action','creer_point_ag','publier','record','lire_pdf','lister_pdf'] as $name)rejects(422,fn()=>$call($grant,$name,[]),'lecture seule '.$name);
    rejects(403,fn()=>$issue($admin,['member'=>$reader->user->id]+$selected),'aucune délégation copropriétaire');
    $delegation=$issue($admin,['member'=>$member->user->id,'mode'=>'propose','kpi'=>false]+$selected);
    $entry=$delegation['settings']['delegations'][0];
    ok(!isset($delegation['token'])&&!$entry['claimed']&&$entry['id']===$member->user->id,'délégation nominative sans jeton transmis');
    $claim=['grant'=>$entry['grant']];
    rejects(403,fn()=>$issue($member,$claim+['days'=>30]),'membre ne prolonge pas');
    rejects(403,fn()=>$issue($member,$claim+['mode'=>'direct']),'membre ne modifie pas');
    rejects(403,fn()=>$issue($other,$claim),'autre conseiller ne récupère pas');
    $claimed=$issue($member,$claim);
    ok($claimed['settings']['expires']===$entry['expires']&& $claimed['settings']['mode']==='propose','expiration et mode préservés');
    ok(!$s->one('SELECT 1 FROM mcp_read_access WHERE token_hash=?',
        [hash('sha256',$claimed['settings']['url']."\n".$claimed['token'])]),'clé déléguée non reconnue par un ancien portail');
    $s->run("UPDATE accounts.users SET role='administrator' WHERE id=?",[$member->user->id]);
    rejects(403,fn()=>$context($claimed),'la promotion du destinataire ne transforme pas une délégation en clé administrateur');
    $s->run('UPDATE accounts.users SET role=? WHERE id=?',[Identity::COUNCIL_ROLE,$member->user->id]);
    $ask=['requete'=>'fictif0001','titre'=>'Action fictive','exercice'=>$first];
    rejects(422,fn()=>$call($claimed,'lire_indicateurs',['exercice'=>$first]),'KPI exclus');
    rejects(403,fn()=>$call($claimed,'creer_action',['exercice'=>$third]+$ask),'exercice hors périmètre');
    rejects(422,fn()=>$call($claimed,'creer_action',['share'=>true]+$ask),'pas de partage');
    rejects(422,fn()=>$call($claimed,'creer_action',['id'=>'fictif']+$ask),'pas de mise à jour');
    $call($claimed,'creer_action',$ask);
    ok($call($claimed,'creer_action',$ask)['structuredContent']['dejaRecue'],'renvoi identique sans deuxième proposition');
    rejects(409,fn()=>$call($claimed,'creer_action',['titre'=>'Demande modifiée']+$ask),'identifiant de demande déjà réservé');
    rejects(409,fn()=>$call($claimed,'creer_action',['requete'=>'fictif0002']+$ask),'même demande avec une autre référence');
    ok(!$s->one('SELECT 1 FROM records'),'aucune écriture avant décision');
    $req=McpDrafts::pending($admin,[])[0]['id'];
    ok(!str_contains(encode([$s->all('SELECT * FROM mcp_grant_options'),$s->all('SELECT * FROM mcp_read_access'),
        $s->all('SELECT * FROM mcp_draft_requests'),$s->all('SELECT * FROM audit'),
        McpAccess::settings($admin,$cfg),McpAccess::settings($member,$cfg)]),$claimed['token']),
        'jeton jamais affiché une deuxième fois ni conservé en clair');
    $approve=fn($p)=>$s->tx(fn()=>McpDrafts::decide($p,$cfg,['id'=>$req,'accept'=>true,'confirm'=>true]));
    rejects(403,fn()=>$approve($member),'validation hors administration');
    $s->run('INSERT INTO action_shares VALUES(?,?,?,?,?)',[$first,'id','secret-fictif',time()+1000,encode(['selection'=>['scope'=>'board']])]);
    rejects(409,fn()=>$approve($admin),'validation sur lien statique');
    $s->run('DELETE FROM action_shares');
    $s->run('UPDATE exercises SET state=? WHERE id=?',['En validation',$first]);
    rejects(409,fn()=>$approve($admin),'validation après sortie brouillon');
    $s->run('UPDATE exercises SET state=? WHERE id=?',['Brouillon',$first]);
    $s->run('UPDATE accounts.users SET enabled=0 WHERE id=?',[$admin->user->id]);
    rejects(403,fn()=>$context($claimed),'émetteur inactif');
    rejects(403,fn()=>$approve($admin),'émetteur inactif lors de la décision');
    $s->run('UPDATE accounts.users SET enabled=1 WHERE id=?',[$admin->user->id]);
    $approve($admin);
    ok((int)$s->one('SELECT count(*) n FROM records')['n']===1,'une création validée');
    rejects(409,fn()=>$approve($admin),'seconde validation');
    $d=$issue($admin,['member'=>$member->user->id,'grant'=>$claimed['settings']['grant'],'mode'=>'direct']+$selected);
    rejects(401,fn()=>$context($claimed),'rotation des droits révoque une clé antérieure');
    $direct=$issue($member,['grant'=>$d['settings']['delegations'][0]['grant']]);
    $call($direct,'creer_point_ag',['requete'=>'fictif0002','proposition'=>'Lire la pièce','date'=>'2041-11-11']+$ask);
    ok($call($direct,'creer_point_ag',['requete'=>'fictif0002','proposition'=>'Lire la pièce','date'=>'2041-11-11']+$ask)
        ['structuredContent']['dejaRecue'],'nouvel essai de création directe sans doublon');
    rejects(422,fn()=>$call($direct,'creer_point_ag',['decision'=>'Accepté','requete'=>'fictif0004',
        'proposition'=>'Proposition','date'=>'2041-11-11']+$ask),'aucune décision d’AG par MCP');
    $call($direct,'creer_question',['requete'=>'fictif0003','poste'=>'Eau','constat'=>'À vérifier','question'=>'Vérification ?']+$ask);
    ok(!(bool)$s->one("SELECT 1 FROM records WHERE kind IN ('assembly','question') AND json_extract(data,'$.share')<>0")&&!$s->one('SELECT 1 FROM publications'),'point et question restent privés sans publication');
    ok($s->one('SELECT count(*) n FROM records')['n']===3,'une création de chaque type');
    $s->run('UPDATE exercises SET state=? WHERE id=?',['Publié',$second]);
    rejects(409,fn()=>$call($direct,'creer_action',['exercice'=>$second]+$ask),'pas de création sur exercice publié');
    $upload=static function($year,$doc,$token)use($base,$s){
        $file=$base.DIRECTORY_SEPARATOR.'file.pdf';
        file_put_contents($file,"%PDF-1.4\n%Document fictif $token\n%%EOF");
        $id=Vault::put($s,$year,$doc,$file);
        $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed) VALUES (?, 'document',?,?,1,1,?)",[$year,$doc,encode(['title'=>'Fiche '.$token,'version'=>1,'file'=>$id,'share'=>false]),now()]);
        return ['exercise'=>$year,'id'=>$doc,'file'=>$id];
    };
    $d1=$upload($first,'A','FICTIF A');
    $d2=$upload($first,'B','FICTIF B');
    $d3=$upload($second,'C','FICTIF C');
    $d4=$upload($third,'D','FICTIF D');
    $delegate=['member'=>$member->user->id,'kpi'=>false,'grant'=>$direct['settings']['grant']]+$selected;
    rejects(422,fn()=>$issue($admin,['documents'=>[$d4]]+$delegate),'choix hors périmètre');
    rejects(409,fn()=>$issue($admin,['documents'=>[['exercise'=>$first]+$d3]]+$delegate),'PDF d’un autre exercice');
    rejects(409,fn()=>$issue($admin,['documents'=>[['id'=>'B']+$d1]]+$delegate),'choix d’une autre pièce');
    $chosen=$issue($admin,['documents'=>[$d1,$d3]]+$delegate);
    $pdf=$issue($member,['grant'=>$chosen['settings']['delegations'][0]['grant']]);
    $service=$context($pdf);
    ok(array_column(McpTools::catalog($s,$service),'name')===['lister_exercices','lister_pdf','lire_pdf'],'liste PDF sans KPI');
    $list=fn($y)=>$call($pdf,'lister_pdf',['exercice'=>$y])['structuredContent']['documents'];
    $firstDocs=$list($first);
    $code=$firstDocs[0]['document'];
    $read=fn($y,$code)=>$call($pdf,'lire_pdf',['exercice'=>$y,'document'=>$code]);
    ok(count($firstDocs)===1 && $firstDocs[0]['titre']==='Fiche FICTIF A' && !str_contains(encode($firstDocs),$d1['file']),'une seule pièce dans le premier exercice');
    ok(str_contains(base64_decode($read($first,$code)['content'][1]['resource']['blob']),'FICTIF A'),'lecture de la pièce autorisée');
    rejects(403,fn()=>$read($second,$code),'lecture depuis le mauvais exercice');
    rejects(403,fn()=>$read($first,$d2['file']),'lecture d’une pièce non sélectionnée');
    rejects(403,fn()=>$read($first,$d1['file']),'lecture avec un identifiant interne');
    rejects(403,fn()=>$read($third,$code),'lecture hors périmètre');
    rejects(422,fn()=>$call($pdf,'lire_mois',['exercice'=>$first]),'lecture PDF sans KPI mensuel');
    $s->run("UPDATE records SET deleted=1 WHERE id='A'");
    rejects(403,fn()=>$read($first,$code),'document dans la corbeille');
    $s->run("UPDATE records SET deleted=0 WHERE id='A'");
    $s->run('UPDATE records SET data=? WHERE id=?',[encode(['title'=>'Fiche A','file'=>$d1['file'],'version'=>1,'restrictedFiles'=>[$d1['file']]]),'A']);
    ok($list($first)===[],'la pièce réservée disparaît immédiatement');
    rejects(403,fn()=>$read($first,$code),'pièce devenue réservée');
    $s->run('UPDATE records SET data=? WHERE id=?',[encode(['title'=>'Fiche A','file'=>identifier(),'version'=>2]),'A']);
    rejects(403,fn()=>$read($first,$code),'pièce remplacée');
    $nextCode=$list($second)[0]['document'];
    $s->run('UPDATE exercises SET state=? WHERE id=?',['Archivé',$second]);
    rejects(403,fn()=>$read($second,$nextCode),'pièce archivée');
    $state=McpAccess::settings($member,$cfg);
    ok(!$state['documents'],'aucune pièce périmée disponible au conseiller');
    ok(!$state['selected'],'aucune référence antérieure dans la sélection retournée');

    ok(array_column($context($pdf)['scope'],'id')===[$first],'exercice archivé retiré');
    $s->run('UPDATE exercises SET state=? WHERE id=?',['Archivé',$first]);
    rejects(403,fn()=>$context($pdf),'clé sans exercice actif');
    $s->tx(fn()=>McpAccess::invalidateAccount($s,$admin->user->id));
    ok(!$s->one('SELECT 1 FROM mcp_read_access') && !$s->one('SELECT 1 FROM mcp_grant_options')
        && !$s->one('SELECT 1 FROM mcp_draft_requests'),'les droits personnels et délégués suivent la révocation de l’émetteur');
})($root);
