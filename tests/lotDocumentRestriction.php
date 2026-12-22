<?php
declare(strict_types=1);
namespace CoproFinance;

// Le document a déjà été diffusé à deux publics au moment du signalement.
(static function(string $root): void {
    $dir=$root.'/retrait-pdf';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(Identity::LOCAL_MIN+2,['copro_finance_conseil_syndical'],local:true));
    $reader=new Portal($s,new Identity(Identity::LOCAL_MIN+3,['copro_finance_coproprietaire'],local:true));
    $syndic=new Portal($s,new Identity(4,['copro_finance_syndic']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test de retrait','start'=>'2040-10-01','end'=>'2041-09-30']));
    $revision=fn()=>$s->year($year)['rev'];
    $doc=fn(string $id)=>array_column($cs->view($year)['records']['document'],null,'id')[$id];
    $deposit=static function(string $title,bool $share,?string $id=null,?array $copy=null) use($s,$year,$cs,$dir,$doc): array {
        $path=$dir.'/test.pdf';
        file_put_contents($path,"%PDF-1.4\n% $title\n%%EOF");
        $data=compact('title','share')+['category'=>'Test'];
        $entry=$id?['id'=>$id,'rev'=>$doc($id)['rev']]:['rev'=>0];
        $saved=$s->tx(fn()=>Records::save($cs,$year,['kind'=>'document','data'=>$data]+$entry,$path,copy:$copy));
        return $doc($saved['id']);
    };
    $confirm=fn($item)=>['id'=>$item['id'],'file'=>$item['data']['file'],'rev'=>$item['rev'],
        'exerciseRev'=>$revision(),'destination'=>$year,'confirm'=>true];
    $restrict=fn($portal,$p)=>$s->tx(fn()=>DocumentLibrary::restrict($portal,$year,$p));
    $publish=static function()use($s,$year,$admin,$revision): void {
        foreach (['En validation','Publié'] as $state) {
            $s->tx(fn()=>$admin->transition($year,['state'=>$state,'rev'=>$revision(),'confirm'=>true]));
        }
    };
    $sensitive=$deposit('DOCUMENT_SIGNALÉ',true);
    $id=$sensitive['id'];
    $file=$sensitive['data']['file'];
    $s->run("UPDATE records SET data=json_set(data,'$.filename','LEGACY_INDIVIDUEL.pdf') WHERE id=?",[$id]);
    $safe=$deposit('Autre document autorisé',true);
    $ref=['document'=>$id,'file'=>$file,'page'=>2];
    $topic=$s->tx(fn()=>Records::save($cs,$year,['kind'=>'question','rev'=>0,'data'=>[
        'title'=>'Question publique','category'=>'Contrôle','priority'=>'Haute','finding'=>'Constat',
        'question'=>'Demande de précision','source'=>'DOCUMENT_SIGNALÉ','share'=>true]+$ref]))['id'];
    $s->tx(fn()=>Records::save($cs,$year,['kind'=>'budget','rev'=>0,'data'=>['category'=>'Eau','version'=>'Initial',
        'date'=>'2040-10-01','amount'=>'120,00','share'=>true,'references'=>[$ref],'source'=>'DOCUMENT_SIGNALÉ']]));
    $s->tx(fn()=>DocumentIntake::finding($cs,$year,['destination'=>$year,'rev'=>$revision(),'confirmed'=>true,
        'finding'=>'noRevision','references'=>[['id'=>$id,'file'=>$file,'page'=>2,'hash'=>hash_file('sha256',$dir.'/vault/'.$file)]]]));
    $manage=fn($p)=>$s->tx(fn()=>Syndic::manage($cs,$year,$p+['topic'=>$topic,'attachments'=>[$ref]]));
    $manage(['op'=>'open','title'=>'Demande','question'=>'Vérification','rev'=>0]);
    $link=Syndic::inbox($syndic)[0]['attachments'][0]['id'];
    $publish();
    $snapshot=$reader->view($year);
    ok(is_file(Syndic::pdf($syndic,$link)) && is_file(Vault::resolve($s,$year,$snapshot,$id,$file))
        && isset($snapshot['initial']['evidence']['noRevision']),'liens syndic et lecteur actifs avant retrait');
    $reopen=fn()=>$s->tx(fn()=>$admin->transition($year,['state'=>'Brouillon','rev'=>$revision(),'confirm'=>true]));
    $reopen();
    $deposit('ÉLÉMENT_NON_PUBLIÉ',true);
    $p=$confirm($sensitive);
    rejects(403,fn()=>$restrict($reader,$p),'retrait interdit au lecteur');
    rejects(403,fn()=>$restrict($syndic,$p),'retrait interdit au syndic');
    rejects(400,fn()=>$restrict($cs,['confirm'=>false]+$p),'retrait à confirmer');
    rejects(409,fn()=>$restrict($cs,['exerciseRev'=>1]+$p),'retrait à exercice constant');
    rejects(409,fn()=>$restrict($cs,['rev'=>0]+$p),'retrait à version constante');
    rejects(404,fn()=>$restrict($cs,['file'=>$safe['data']['file']]+$p),'version d’un autre document refusée');
    $result=$restrict($cs,$p);
    $current=$doc($id);
    $view=$cs->view($year);
    $lib=DocumentLibrary::state($cs,$view);
    ok($result['exerciseRev']===$revision() && $current['rev']===$result['rev'] && !$current['data']['share']
        && isset($lib['restricted']->$file,$lib['protected'][$id]) && DocumentLibrary::isRestricted($s,$year,$file)
        && is_file(Vault::resolve($s,$year,$view,$id,$file,true)) && isset(Finance::totals($view)['evidence']['noRevision'])
        && $s->one("SELECT id FROM audit WHERE target=? AND author=?",['fichier:'.$file,$cs->user->id])!==null,
        'version réservée au Conseil, preuve interne, contrôle des liens et audit conservés');
    rejects(409,fn()=>$s->tx(fn()=>DocumentIntake::apply($cs,$year,[
        'destination'=>$year,'rev'=>$revision(),'type'=>'meeting','confirm'=>true,'id'=>$id,'file'=>$file,
        'pages'=>2,'hash'=>hash_file('sha256',$dir.'/vault/'.$file),
        'items'=>[['title'=>'Réunion fictive','date'=>'2041-01-02','agenda'=>'Test','page'=>1]]
    ],null)),'reprise refusée pour une version signalée');
    rejects(404,fn()=>Vault::resolve($s,$year,$snapshot,$id,$file),'lien lecteur bloqué même avec un ancien instantané');
    rejects(404,fn()=>Syndic::pdf($syndic,$link),'lien syndic existant bloqué');
    ok(Syndic::inbox($syndic)[0]['attachments']===[],'pièce retirée de la boîte du syndic');
    rejects(409,fn()=>$manage(['op'=>'attachments','rev'=>1]),'ancien lien interdit lors de la mise à jour des pièces');
    $public=$reader->view($year);
    $serialized=encode($public);
    ok(!str_contains($serialized,$file) && !str_contains($serialized,$id) && !str_contains($serialized,'LEGACY_INDIVIDUEL')
        && !str_contains($serialized,'DOCUMENT_SIGNALÉ') && !str_contains($serialized,'ÉLÉMENT_NON_PUBLIÉ')
        && !isset($public['initial']['evidence']['noRevision']) && Finance::totals($public)['referenceAmount']===12000
        && is_file(Vault::resolve($s,$year,$public,$safe['id'])) && isset($public['fields'][$topic.':answer']),
        'retrait ciblé dans la publication, sans diffusion du brouillon ni perte des autres pièces et chiffres');
    [, $json]=$s->tx(fn()=>Exports::generate($reader,$year,'json'));
    ok(!str_contains($json,'DOCUMENT_SIGNALÉ') && !str_contains($json,$file),'retrait effectif dans les exports du lecteur');
    rejects(409,fn()=>$s->tx(fn()=>Records::save($cs,$year,['kind'=>'document','id'=>$id,'rev'=>$current['rev'],
        'data'=>['restrictedFiles'=>[]]+$sensitive['data']])),'impossible de réactiver le partage par modification');
    rejects(409,fn()=>$deposit('Remplacement manuel',true,$id),'remplacement manuel d’une version signalée refusé');
    $replacement=$deposit('Version diffusable',true,$id,['originalPages'=>[2],'originalCount'=>2]);
    $publish();
    ok(!DocumentLibrary::isRestricted($s,$year,$replacement['data']['file'])
        && is_file(Vault::resolve($s,$year,$reader->view($year),$id,$replacement['data']['file']))
        && !str_contains(encode($reader->view($year)),'LEGACY_INDIVIDUEL')
        && !str_contains(encode($reader->view($year)),$file),'retrait limité à la version signalée, ancien nom masqué');
    $first=$s->one('SELECT id FROM events WHERE exercise=? AND target=? ORDER BY id LIMIT 1',[$year,'document:'.$id]);
    $s->tx(fn()=>Collaboration::restore($admin,$year,['seq'=>$first['id'],'rev'=>$replacement['rev'],'confirm'=>true]));
    $restored=$doc($id);
    ok($restored['data']['file']===$file && !$restored['data']['share'] && DocumentLibrary::isRestricted($s,$year,$file),
        'restauration de l’original par l’historique sans rétablir les accès');
    $urgent=$deposit('Document partagé par erreur',true);
    $publish();
    rejects(404,fn()=>Vault::resolve($s,$year,$reader->view($year),$id),'version signalée toujours inaccessible après republication');
    $restrict($cs,$confirm($urgent));
    ok($s->year($year)['state']==='Publié' && DocumentLibrary::isRestricted($s,$year,$urgent['data']['file']),
        'le conseil peut retirer un PDF sans réouverture de la publication');
    rejects(404,fn()=>Vault::resolve($s,$year,$reader->view($year),$urgent['id']),'diffusion bloquée immédiatement');
    $reopen();
    $draft=$deposit('PDF inutilisé',false);
    $blocked=$restrict($admin,$confirm($draft));
    $trash=$s->tx(fn()=>DocumentLibrary::move($cs,$year,$confirm($doc($draft['id'])),false));
    $s->tx(fn()=>DocumentLibrary::move($admin,$year,['rev'=>$trash['rev']]+$confirm($draft),true));
    ok(DocumentLibrary::isRestricted($s,$year,$blocked['file']) && !$doc($draft['id'])['data']['share'],
        'restriction maintenue après passage par la corbeille');

    // Une ancienne version peut encore être celle du dernier instantané malgré un remplacement récent.
    $updated=$deposit('Annexe collective suivante',true,$safe['id']);
    $oldFile=$safe['data']['file'];
    ok(is_file(Vault::resolve($s,$year,$reader->view($year),$safe['id'],$oldFile)),
        'lien vers l’ancienne publication actif tant que la version est autorisée');
    $restrict($admin,['file'=>$oldFile]+$confirm($updated));
    rejects(404,fn()=>Vault::resolve($s,$year,$reader->view($year),$safe['id'],$oldFile),
        'retrait ciblé de l’ancienne version encore publiée');
    ok($doc($safe['id'])['data']['share'] && !DocumentLibrary::isRestricted($s,$year,$updated['data']['file']),
        'aucune modification de l’autorisation donnée indépendamment à la nouvelle pièce');
    $oldRequest=$_SERVER['REQUEST_METHOD']??null;
    $oldGet=$_GET;
    try {
        $_SERVER['REQUEST_METHOD']='GET';
        $_GET=['exercise'=>$year];
        rejects(403,fn()=>(new Api($reader,['auth_mode'=>'local']))->dispatch('documentRestrict'),'route de retrait réservée au Conseil et à l’administration');
        rejects(405,fn()=>(new Api($cs,['auth_mode'=>'local']))->dispatch('documentRestrict'),'retrait par GET interdit');
        $catalog=(new Api($cs,['auth_mode'=>'local']))->dispatch('documentCatalog');
        ok(!str_contains(encode($catalog),$file) && str_contains(encode($catalog),$updated['data']['file']),
            'catalogue de réutilisation limité aux versions non signalées');
    } finally {
        if ($oldRequest===null) unset($_SERVER['REQUEST_METHOD']);
        else $_SERVER['REQUEST_METHOD']=$oldRequest;
        $_GET=$oldGet;
    }
})($root);
