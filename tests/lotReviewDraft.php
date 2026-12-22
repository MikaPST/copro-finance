<?php
declare(strict_types=1);
namespace CoproFinance;

// Brouillons personnels avec des octets fictifs. L'état comptable doit rester stable.
(static function (string $dir): void {
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->installSchema();
    $s->db->exec("DROP TABLE review_drafts; DELETE FROM schema_migrations WHERE version='017.sql'");
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $next='2041-2042';
    foreach ([$year,$next] as $id) {
        $s->tx(fn()=>$admin->create(['id'=>$id,'title'=>'Test relecture','start'=>substr($id,0,4).'-10-01','end'=>substr($id,5).'-09-30']));
    }
    $slot=hash('sha256','document de test');
    $sealed=base64_encode(random_bytes(96));
    $run=fn(array $p,?Portal $who=null,?string $id=null)=>$s->tx(
        fn()=>ReviewDraft::manage($who??$cs,$id??$year,$p+['slot'=>$slot]));
    $list=fn(?Portal $who=null,?string $id=null)=>$s->tx(
        fn()=>ReviewDraft::manage($who??$cs,$id??$year,['op'=>'list']));
    $noList=['entries'=>[],'summaryKey'=>null];
    $load=['op'=>'load'];
    $withSummary=$load+['withSummary'=>true];
    $save=['op'=>'save','sealed'=>$sealed,'revision'=>''];
    $forget=['op'=>'forget'];
    $empty=['revision'=>''];
    $probe=fn($who)=>DocumentIntake::probe($who,$year,['hash'=>$slot])['hasReview'];
    $state=fn()=>[$s->year($year),$s->all('SELECT * FROM audit'),$s->all('SELECT * FROM events'),$s->all('SELECT * FROM files')];
    $before=$state();
    ok(!$probe($cs)&&$run($load)===$empty&&!$s->hasTable('review_drafts'),'une lecture avant migration 017 ne crée rien');
    ok($list()===$noList&&!$s->hasTable('review_drafts')&&!file_exists($dir.'/.review-index.key'),
        'liste vide avant migration sans création de table ou de clé');
    foreach (['copro_finance_coproprietaire','copro_finance_syndic'] as $role) {
        $public=new Portal($s,new Identity(3,[$role]));
        foreach ([$load,$save,$withSummary] as $payload) rejects(403,fn()=>$run($payload,$public),'relecture privée interdite au profil '.$role);
        rejects(403,fn()=>$list($public),'liste privée interdite au profil '.$role);
    }
    rejects(422,fn()=>$run(['op'=>'list']),'aucune empreinte ou sélection personnalisée pour la liste');
    rejects(422,fn()=>$s->tx(fn()=>ReviewDraft::manage($admin,$year,['op'=>'list','actor'=>2])),'aucun choix du compte par le client');
    rejects(422,fn()=>$run($load+['withSummary'=>'true']),'option de catalogue strictement booléenne');
    rejects(422,fn()=>$run($save+['file'=>'FICTIF.pdf']),'nom de fichier interdit dans une relecture');
    rejects(422,fn()=>$run(['slot'=>'incorrect']+$save),'empreinte de relecture non valide');
    rejects(422,fn()=>$run(['sealed'=>'texte libre']+$save),'refus des données en clair');
    rejects(422,fn()=>$run(['sealed'=>str_repeat('a',524292)]+$save),'taille de la relecture bornée');
    foreach (['FICTIF.pdf',[],true,base64_encode(random_bytes(28)),str_repeat('a',4100)] as $bad) {
        rejects(422,fn()=>$run($save+['summary'=>$bad]),'résumé en clair, incomplet ou trop grand refusé');
    }
    $initial=$run($withSummary);
    $key=$initial['summaryKey'];
    ok($initial===($empty+['summaryKey'=>$key,'hasSummary'=>false])&&strlen(base64_decode($key,true))===32&&
       base64_decode($key,true)!==file_get_contents($dir.'/.review-index.key')&&!$s->hasTable('review_drafts'),
        'avant la première sauvegarde, clé dédiée de 32 octets distincte du secret privé');
    ok($key===$run($withSummary,new Portal($s,new Identity(2,['copro_finance_conseil_syndical'])))['summaryKey']
       &&$key!==$run($withSummary,$admin)['summaryKey']&&$key!==$run($withSummary,null,$next)['summaryKey'],
        'clé stable après reconnexion et différente pour un autre compte ou exercice');
    $first=$run($save);
    ok($s->hasTable('review_drafts')&&$probe($cs)&&$run($load)===($first+['sealed'=>$sealed]),'migration et reprise après le premier enregistrement');
    ok($run($withSummary)['hasSummary']===false&&$list()['entries'][0]['summary']===null,
        'ancien brouillon sans titre conservé et proposé à la reprise');
    ok(!$probe($admin)&&$run($load,$admin)===$empty&&$run($load,null,$next)===$empty&&
       $run(['slot'=>hash('sha256','document différent')]+$load)===$empty,'isolation par compte, exercice et document');
    $summary=base64_encode(random_bytes(3072));
    $second=$run($first+$save+['summary'=>$summary]);
    $updated=$s->one('SELECT expires FROM review_drafts')['expires']-30*86400;
    ok($run($load)===($second+['sealed'=>$sealed])&&$run($withSummary)===($second+[
        'sealed'=>$sealed,'summaryKey'=>$key,'hasSummary'=>true]),'reprise intacte avec ou sans lecture de la clé de liste');
    $indexed=$list();
    ok($indexed===['entries'=>[['slot'=>$slot,'revision'=>$second['revision'],'updated'=>$updated,'summary'=>$summary]],'summaryKey'=>$key]
        &&abs($updated-time())<10&&!str_contains(encode($indexed),$sealed),
        'liste datée, résumé maximal de 4096 caractères, aucun masque transmis');
    ok($list($admin)===$noList&&$list(null,$next)===$noList,'aucune ligne de liste visible dans un autre compte ou exercice');
    $other=hash('sha256','autre document');
    $old=$run(['slot'=>$other]+$save);
    $s->run('UPDATE review_drafts SET expires=expires-3600 WHERE slot=?',[$other]);
    $sorted=$list()['entries'];
    ok(array_column($sorted,'slot')===[$slot,$other]&&$sorted[1]['updated']<$sorted[0]['updated'],
        'relectures actives classées de la plus récente à la plus ancienne');
    $run(['slot'=>$other]+$old+$forget);
    rejects(409,fn()=>$run($first+$save),'une version périmée ne peut pas écraser le travail');
    rejects(409,fn()=>$run($first+$forget),'une autre fenêtre ne peut pas effacer la dernière version');
    rejects(409,fn()=>$run($second+$forget,$admin),'le compte administrateur ne peut pas effacer le travail du Conseil');
    ok($second!==$first&&$run($load)['revision']===$second['revision']&&$state()===$before&&$list()===$indexed,
        'conflit sans écrasement du résumé ni modification des fichiers, de la comptabilité ou du journal');
    $restored=Backups::restore($s,Backups::create($s)['file']);
    $db=new Store($dir.'/'.$restored['directory']);
    $restoredBytes=file_get_contents($db->root.'/finance.sqlite');
    ok(!$db->one('SELECT 1 FROM review_drafts')&&!str_contains($restoredBytes,$sealed)
        &&!str_contains($restoredBytes,$summary)&&!file_exists($db->root.'/.review-index.key'),'aucune relecture, résumé ou clé dans la sauvegarde complète');
    $keys=sodium_crypto_box_keypair();
    $archive=Backups::create($s,base64_encode(sodium_crypto_box_publickey($keys)),[$year]);
    mkdir($dir.'/export',0700);
    Backups::extractTransfer($dir.'/backups/'.$archive['file'],$keys,$dir.'/export');
    $export=file_get_contents($dir.'/export/finance.sqlite');
    ok(!str_contains($export,$sealed)&&!str_contains($export,$summary)&&!file_exists($dir.'/export/.review-index.key')
        &&$probe($cs)&&$list()===$indexed,'aucune relecture exportée et copie de travail intacte');
    file_put_contents($dir.'/.review-index.key','invalide');
    ok($run($withSummary)===($second+['sealed'=>$sealed,'summaryKey'=>null,'hasSummary'=>true])&&$list()['summaryKey']===null,
        'clé de liste inaccessible sans effet sur la reprise du PDF');
    $run($second+$forget);
    ok(!$probe($cs)&&$run($load)===$empty&&$list()===$noList,'le bouton Recommencer supprime le brouillon et le résumé');
    $run($save);
    $lifetime=$s->one('SELECT expires FROM review_drafts')['expires']-time();
    ok(abs($lifetime-30*86400)<10,'la dernière sauvegarde fixe la durée à trente jours');
    $s->run('UPDATE review_drafts SET expires=?',[time()]);
    ok(!$probe($cs)&&$list()===$noList&&$run($load)===$empty&&!$s->one('SELECT 1 FROM review_drafts'),'relecture expirée ignorée puis purgée');
    // L'ancienne relecture d'un PDF interne peut être identifiée sans son nom.
    $file=identifier();
    $hash=hash('sha256','pièce interne');
    $internal=['slot'=>hash('sha256',encode([$hash,$file]))];
    $s->run('INSERT INTO files VALUES(?,?,?,?,?,?)',[$file,$year,'doc',$hash,128,now()]);
    $s->run("INSERT INTO records (exercise,kind,id,data,rev,author,changed) VALUES(?,'document','doc',?,1,2,?)",
        [$year,encode(['file'=>$file,'restrictedFiles'=>[$file]]),now()]);
    $saved=$run($internal+$save);
    $result=$list();
    ok($result['entries'][0]['source']===$file&&!str_contains(encode($result),$hash)&&$list($admin)===$noList,
        'version encore réservée identifiée dans la liste du seul compte sans transmettre son empreinte');
    $s->run("UPDATE records SET deleted=1 WHERE exercise=? AND kind='document' AND id='doc'",[$year]);
    ok(!isset($list()['entries'][0]['source']),'version interne en corbeille non proposée en reprise directe');
    $run($internal+$saved+$forget);
    $s->run("UPDATE exercises SET state='Archivé' WHERE id=?",[$year]);
    rejects(403,fn()=>$run($save),'aucune nouvelle relecture sur une archive');
    rejects(403,fn()=>$list(),'aucune liste visible sur une archive');
    for ($i=0;$i<50;$i++) $run(['slot'=>hash('sha256','doc-'.$i)]+$save,null,$next);
    rejects(409,fn()=>$run($save,null,$next),'quota individuel sans suppression silencieuse des autres copies');
    $run($save,$admin,$next);
    ok(count($list(null,$next)['entries'])===50&&count($list($admin,$next)['entries'])===1,
        'les 50 relectures sont visibles uniquement sur le compte concerné');
    $s->run('DELETE FROM exercises WHERE id=?',[$next]);
    ok(!$s->one('SELECT 1 FROM review_drafts'),'la suppression de l’exercice efface ses relectures');
})($root.'/review-draft');
