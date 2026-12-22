<?php
declare(strict_types=1);
namespace CoproFinance;

// Ancienne publication, partage de quelques fiches et retrait ultérieur d'une pièce.
(static function(string $root): void {
    $dir=$root.'/public-indicators';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $reader=new Portal($s,new Identity(3,['copro_finance_coproprietaire']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test des agrégats','start'=>'2040-10-01','end'=>'2041-09-30']));
    $add=fn($kind,$data)=>$s->tx(fn()=>Records::save($cs,$year,['kind'=>$kind,'rev'=>0,'data'=>$data]));
    $leg=['category'=>'602 · Électricité','date'=>'2040-10-01','source'=>'Collectif','amount'=>'100'];
    $add('budget',$leg+['version'=>'Initial']);
    $expense=['supplier'=>'SECRET_ENTREPRISE','type'=>'Facture','accountCode'=>'60201500']+$leg;
    $add('expense',['reference'=>'SECRET_1']+$expense);
    $add('expense',['reference'=>'SECRET_2','type'=>'Avoir','amount'=>'-100']+$expense);
    $add('expense',['reference'=>'SECRET_3','type'=>'Régularisation','amount'=>'-5','garageShare'=>true,'date'=>'2040-12-01']+$expense);
    $add('expense',['reference'=>'SECRET_4','category'=>'SECRET_NOM','amount'=>'10','accountCode'=>'60100000']+$expense);
    $add('expense',['share'=>true,'category'=>'Eau','reference'=>'F-5','supplier'=>'Visible','amount'=>'20','accountCode'=>'60100000']+$expense);
    $rev=fn()=>$s->year($year)['rev'];
    $publish=fn($who,$state,$opts=[])=>$s->tx(fn()=>$who->transition($year,$opts+['state'=>$state,'rev'=>$rev(),'confirm'=>true]));
    $publish($admin,'En validation');
    $publish($admin,'Publié');
    $view=$reader->view($year);
    $t=Finance::totals($view);
    ok($t['budgets']===[10000,2500,null,null,null] && $t['delta']===-7500 && $t['collective']['entries']===5 &&
        count($view['records']['expense'])===1 && !str_contains(encode([$t,$view]),'SECRET'),
        'publication automatique de toutes les sommes sans doubler une dépense partagée ni publier un poste nominatif');
    $m=$t['collective']['months'];
    ok($m['2040-10']['before']===0 && !isset($m['2040-11']) && !isset($m['2040-12']['before']) &&
        $m['2040-12']['net']===-500 && $m['2040-12']['garages']===-500,
        'le zéro, le mois absent et les réaffectations signées sont distincts');
    $refresh=['refresh'=>true];
    rejects(409,fn()=>$publish($admin,'Publié',$refresh),'pas de réédition inutile');
    $s->run("UPDATE publications SET body=json_remove(body,'$.financialSummary') WHERE exercise=?",[$year]);
    $old=$reader->view($year);
    $warning=fn(Portal $user)=>ExerciseLifecycle::publicationStatus($user,$user->view($year))['publicationWithoutFigures'];
    ok(!$warning($admin) && !$warning($cs),'une ancienne publication avec une dépense visible contient bien un montant');
    rejects(403,fn()=>$warning($reader),'comparaison du brouillon avec la publication réservée au Conseil');
    ok(ExerciseLifecycle::state($admin,$year)['needsIndicators'] && Finance::totals($old)['budgets'][1]===2000,
        'ancienne publication inchangée avant confirmation');
    rejects(403,fn()=>$publish($cs,'Publié',$refresh),'actualisation réservée à l’administrateur');
    rejects(422,fn()=>$publish($admin,'Publié',$refresh+['confirm'=>false]),'confirmation obligatoire');
    rejects(409,fn()=>$publish($admin,'Publié',$refresh+['rev'=>$rev()-1]),'révision périmée');
    $publish($admin,'Publié',$refresh);
    $updated=$reader->view($year);
    ok(!ExerciseLifecycle::state($admin,$year)['needsIndicators'] && $updated['records']===$old['records'] &&
        $updated['financialSummary']===$view['financialSummary'] && $updated['exercise']['rev']===$old['exercise']['rev']+1,
        'mise à niveau administrative unique sans changement de droits');
    $publish($admin,'Brouillon');
    $add('expense',['reference'=>'SECRET_6']+$expense);
    rejects(409,fn()=>$publish($admin,'Publié',$refresh),'impossible de contourner la validation d’un brouillon');
    ok($reader->view($year)===$updated && Dashboard::forYear($reader,$year)['totals']['budgets'][1]===2500,
        'les modifications ultérieures ne changent aucun montant publié');
    ok(!$warning($admin),'un nouveau brouillon seul ne déclenche pas l’aide');
    // Deux instantanés, seul le plus récent est vide. Le brouillon conserve toutes ses lignes.
    $empty=$updated;
    unset($empty['financialSummary']);
    $empty['records']=[];
    $s->run('UPDATE publications SET body=? WHERE exercise=? AND rev=?',[encode($empty),$year,$updated['exercise']['rev']]);
    ok($warning($admin) && $warning($cs) && $reader->view($year)===$empty,
        'l’aide vérifie la dernière publication effective et ne la modifie pas');
    $publish($admin,'En validation');
    ok($warning($cs) && $reader->view($year)===$empty,'la validation ne met aucun chiffre du brouillon en ligne');
    $publish($admin,'Publié');
    ok(!$warning($cs) && !$warning($admin),'la nouvelle publication chiffrée retire automatiquement l’aide');
    $publish($admin,'Archivé');
    ok(!$warning($admin),'aucune aide sur une archive');
})($root);
