<?php
declare(strict_types=1);
namespace CoproFinance;

// Installation 008 isolée et PDF fictifs. L'apprentissage doit partager la transaction du dépôt.
(static function(string $dir): void {
    $installation=static function(string $folder,int $last): Store {
        mkdir($folder,0700);
        $store=new Store($folder,true);
        $store->tx(function() use ($store,$last) {
            $store->db->exec('CREATE TABLE schema_migrations(version TEXT PRIMARY KEY, changed TEXT NOT NULL)');
            foreach (range(1,$last) as $n) {
                $version=sprintf('%03d.sql',$n);
                $store->db->exec(file_get_contents(dirname(__DIR__).'/migrations/'.$version));
                $store->run('INSERT INTO schema_migrations VALUES(?,?)',[$version,now()]);
            }
        });
        return $store;
    };
    $s=$installation($dir,8);
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test modèles','start'=>'2040-10-01','end'=>'2041-09-30']));
    $apply=static function(string $name,string $type,array $items,array $learn,array $options=[]) use ($dir,$s,$cs,$year): array {
        $pdf=$dir.'/test.pdf';
        file_put_contents($pdf,"%PDF-1.4\n% Fictif ".$name."\n%%EOF");
        $p=$options+compact('type','items','learn')+['title'=>'PDF fictif '.$name,'hash'=>hash_file('sha256',$pdf),
            'pages'=>2,'destination'=>$year,'rev'=>$s->year($year)['rev'],'confirm'=>true];
        return $s->tx(fn()=>DocumentIntake::apply($cs,$year,$p,$pdf));
    };
    $request=static fn(string $name,string $scope='type',int $index=0,int $rev=0)=>['key'=>hash('sha256',$name)]+compact('scope','index','rev');
    $models=fn()=>array_column(DocumentModels::list($cs),null,'key');
    $manage=fn($op,$key,$rev)=>$s->tx(fn()=>DocumentModels::manage($cs,$year,['op'=>$op,'key'=>$key,'rev'=>$rev]));
    $snapshot=fn()=>[$s->year($year)['rev'],$s->all('SELECT id,rev FROM records'),$s->all('SELECT id FROM files'),
        $s->one('SELECT count(*) n FROM audit'),glob($dir.'/vault/*'),$models()];
    $beforeMigration=fn()=>!$s->one("SELECT 1 FROM sqlite_master WHERE name='document_models'") &&
        !$s->one("SELECT 1 FROM schema_migrations WHERE version='009.sql'");
    $class=$request('forme de facture');
    $supplier=$request('signature fictive','supplier');
    $key=$supplier['key'];
    $invoice=['date'=>'2040-10-22','page'=>1,'amount'=>'123,45','supplier'=>'SECRET_FOURNISSEUR',
        'reference'=>'SECRET_REFERENCE','category'=>'Eau','accountCode'=>'60100000','type'=>'Facture'];
    foreach (['copro_finance_coproprietaire','copro_finance_syndic'] as $role) {
        $other=new Portal($s,new Identity(3,[$role]));
        rejects(403,fn()=>DocumentModels::list($other),'modèles invisibles pour '.$role);
        rejects(403,fn()=>DocumentModels::manage($other,$year,[]),'gestion des modèles refusée pour '.$role);
        rejects(403,fn()=>DocumentModels::learn($other,$year,'document',[],[$class]),'mémorisation refusée pour '.$role);
    }
    $apply('sans règle','document',[],[]);
    ok($models()===[] && $beforeMigration(),'lecture et dépôt sans mémorisation sur un schéma 008 inchangé');
    $keys=sodium_crypto_box_keypair();
    $export=fn()=>$dir.'/backups/'.Backups::create($s,base64_encode(sodium_crypto_box_publickey($keys)),[$year])['file'];
    $oldArchive=$export();
    $before=$snapshot();
    rejects(422,fn()=>$apply('facture','expense',[$invoice],[$class,$supplier+['category'=>'Poste injecté']]),'données hors contrat refusées');
    ok($before===$snapshot() && $beforeMigration(),'échec après création des lignes, annulation du PDF, du journal et de la migration');
    $saved=$apply('facture','expense',[$invoice],[$class,$supplier]);
    $list=$models();
    ok(count($list)===2 && $s->one("SELECT 1 FROM schema_migrations WHERE version='009.sql'") &&
        $list[$key]===['key'=>$key,'scope'=>'supplier','type'=>'expense','category'=>'Eau','account'=>'',
            'enabled'=>true,'rev'=>1,'year'=>$year,'changed'=>$list[$key]['changed']] &&
        $list[$class['key']]['category']==='' && $list[$class['key']]['account']==='',
        'migration 009 pendant le dépôt, classement et poste de la facture confirmée');
    $audit=$s->all("SELECT action,target,rev FROM audit WHERE target='modèle de lecture'");
    ok(count($audit)===2 && $audit[0]===['action'=>'mémorisation','target'=>'modèle de lecture','rev'=>1]
        && !str_contains(encode([$audit,$s->all('SELECT * FROM document_models')]),'SECRET_'),
        'aucun fournisseur, référence ou contenu de pièce dans les modèles et leurs traces');
    $preview=ExerciseTransfer::import($installation($dir.'/cible-009',9),$oldArchive,$keys);
    ok(!$preview['imported'] && !$preview['conflicts'] && array_column($preview['exercises'],'id')===[$year],
        'aperçu d’une archive 008 sur une installation 009');
    $current=ExerciseTransfer::import($s,$oldArchive,$keys);
    ok(!$current['imported'] && $current['conflicts']===[$year],'archive 008 compatible avec le schéma courant après mémorisation');
    mkdir($dir.'/copie',0700);
    Backups::extractTransfer($export(),$keys,$dir.'/copie');
    $copy=new Store($dir.'/copie');
    ok(!$copy->all('SELECT * FROM document_models') && $models()===$list,'modèles exclus de la copie sélective et conservés à la source');
    $before=$snapshot();
    rejects(422,fn()=>$apply('rattachement','expense',[['attach'=>$saved['ids'][0]]+$invoice],[$request('copie')]),'rattachement sans mémorisation');
    rejects(422,fn()=>$apply('document','document',[],[$request('x')],['confirm'=>false]),'aucune règle sans confirmation');
    rejects(422,fn()=>$apply('document','document',[],[['key'=>str_repeat('A',64)]+$class]),'empreinte de modèle non canonique');
    $pdfKey=$s->one('SELECT sha256 FROM files LIMIT 1')['sha256'];
    rejects(422,fn()=>$apply('document','document',[],[['key'=>$pdfKey]+$class]),'empreinte de PDF refusée comme clé de modèle');
    rejects(422,fn()=>$apply('document','document',[],[$request('x'),$request('x')]),'clé de modèle répétée');
    rejects(422,fn()=>$apply('document','document',[],array_fill(0,51,$class)),'plafond par dépôt');
    rejects(422,fn()=>$apply('document','document',[],[$request('x','type',1)]),'index sans ligne confirmée');
    rejects(409,fn()=>$apply('document','document',[],[$class]),'création concurrente du même modèle');
    rejects(409,fn()=>$apply('document','document',[],[['key'=>$key,'rev'=>1]+$class]),'changement de portée refusé');
    ok($before===$snapshot(),'aucun dépôt ni changement de règle après refus');

    $credit=['reference'=>'AV-01','amount'=>'-3,00','type'=>'Avoir','category'=>'Chauffage']+$invoice;
    rejects(422,fn()=>$apply('avoir','expense',[['type'=>'Régularisation']+$credit],[['rev'=>1]+$supplier]),
        'règle fournisseur réservée aux factures et avoirs');
    $disabled=array_column($manage('disable',$key,1),null,'key')[$key];
    rejects(409,fn()=>$apply('avoir','expense',[$credit],[],['suggestions'=>[['key'=>$key,'rev'=>1]]]),
        'suggestion suspendue par un autre membre pendant la relecture');
    ok(!$disabled['enabled'] && $disabled['rev']===2 && $s->year($year)['rev']===$saved['rev'],'suspension sans changement des comptes');
    rejects(409,fn()=>$manage('delete',$key,1),'gestion avec une révision périmée');
    rejects(409,fn()=>$apply('avoir','expense',[$credit],[['rev'=>2]+$supplier]),'aucune réactivation par mémorisation');
    $manage('enable',$key,2);
    $apply('avoir','expense',[$credit],[['rev'=>3]+$supplier]);
    ok($models()[$key]['category']==='Chauffage' && $models()[$key]['rev']===4,'poste corrigé sur un avoir après réactivation explicite');
    $manage('delete',$key,4);
    ok(!isset($models()[$key]),'effacement de la règle et de son empreinte');
    rejects(409,fn()=>$apply('document','document',[],[['key'=>$key,'rev'=>4]+$class]),'révision supprimée non réutilisable');
    $apply('document','document',[],[['key'=>$key]+$class]);
    rejects(409,fn()=>$manage('disable',$key,1),'une ancienne commande ne modifie pas une règle recréée');

    $account=$request('structure et compte','account',1);
    $line=['page'=>2,'supplier'=>'Tiers fictif','type'=>'Facture','date'=>'2041-05-01','accountCode'=>'61100000','category'=>'Nettoyage'];
    $a=['reference'=>'R1','amount'=>'1','category'=>'Eau','accountCode'=>'60100000']+$line;
    $b=['reference'=>'R2','amount'=>'2']+$line;
    $c=['reference'=>'R3','amount'=>'3']+$line;
    $ledger=fn($lines,$learn,$options=[])=>$apply('relevé','statement',$lines,[$learn],$options+['total'=>'6']);
    rejects(422,fn()=>$ledger([$a,$b,['category'=>'Autre']+$c],$account),'postes contradictoires pour un même compte');
    rejects(422,fn()=>$ledger([$a,['type'=>'Provision']+$b,$c],$account),'provision exclue des modèles de compte');
    rejects(422,fn()=>$ledger([$a,['accountCode'=>'']+$b,$c],$account),'compte absent du relevé');
    rejects(422,fn()=>$ledger([$a,['accountCode'=>'67100000','workTitle'=>'Travaux fictifs']+$b,$c],$account,
        ['confirmWorks'=>true]),'travaux exclus des modèles de compte');
    $pair=['type'=>'Régularisation','nature'=>'Ventilation interne','transferGroup'=>'Groupe 1'];
    $out=$pair+['amount'=>'-3','accountCode'=>'60201500','garageShare'=>true]+$b;
    $in=$pair+['accountCode'=>'60203000']+$c;
    rejects(422,fn()=>$ledger([$a,$out,$in],$account,['total'=>'1']),'ventilation équilibrée exclue des modèles de compte');
    rejects(422,fn()=>$ledger([$a,$b,$c],$request('tiers','supplier')),'aucune règle fournisseur à partir d’un relevé');
    $ledger([$a,$b,$c],$account);
    $model=$models()[$account['key']];
    ok($model['account']==='61100000' && $model['category']==='Nettoyage' && $model['type']==='statement',
        'compte et poste tirés de la ligne désignée dans le lot confirmé');
    $swap=['index'=>0,'rev'=>$model['rev']]+$account;
    rejects(409,fn()=>$apply('autre relevé','statement',[['reference'=>'R4','amount'=>'4']+$a],[$swap],['total'=>'4']),
        'substitution du numéro de compte interdite');
    $log=fn()=>$s->all("SELECT action,target,rev,author FROM audit WHERE exercise=? AND target='modèle de lecture' ORDER BY id",[$year]);
    $journal=$log();
    ok(array_column($journal,'action')===['mémorisation','mémorisation','désactivation','activation','correction','suppression','mémorisation','mémorisation']
        && array_slice(array_column($journal,'rev'),0,6)===[1,1,2,3,4,5] && array_unique(array_column($journal,'author'))===[2],
        'journal des opérations validées et de leurs révisions sans trace des tentatives refusées');
    $state=$cs->view($year);
    $active=$models();
    foreach ($active as $last) $rest=$manage('delete',$last['key'],$last['rev']);
    $journal=$log();
    ok($rest===[] && $models()===[] && !$s->one('SELECT 1 FROM document_models') && $state===$cs->view($year),
        'suppression du dernier modèle, liste vide et exercice intégralement inchangé');
    $auditText=encode($s->all('SELECT * FROM audit'));
    ok(end($journal)===['action'=>'suppression','target'=>'modèle de lecture','rev'=>$last['rev']+1,'author'=>2]
        && !array_filter(array_keys($active),fn($id)=>str_contains($auditText,$id)),
        'dernière suppression tracée sans empreinte dans le journal');
    $s->tx(function() use ($s,$year,$models) {
        for ($i=count($models());$i<500;$i++) {
            $s->run("INSERT INTO document_models VALUES(?,'type','document','','',1,1,?,?)",[hash('sha256','test-'.$i),$year,now()]);
        }
    });
    rejects(409,fn()=>$apply('surnombre','document',[],[$request('modèle en trop')]),'plafond global de 500 règles sans éviction');
})($root.'/document-models');
