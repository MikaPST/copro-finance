<?php
declare(strict_types=1);
namespace CoproFinance;

// L’ordre des alertes doit rester celui des tickets déjà visibles, puis des lignes du PDF.
(static function(string $root): void {
    $dir=$root.'/doublons-releve';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test des doublons','start'=>'2040-10-01','end'=>'2041-09-30']));
    $apply=static function(array $items,string $type='statement') use ($dir,$cs,$s,$year): array {
        $file=$dir.'/piece.pdf';
        file_put_contents($file,"%PDF-1.4\n% Pièce fictive ".identifier()."\n%%EOF");
        $p=['type'=>$type,'title'=>'Pièce de test','rev'=>$s->year($year)['rev'],'pages'=>1,
            'confirm'=>true,'items'=>$items,'hash'=>hash_file('sha256',$file),
            'total'=>(string)array_sum(array_column($items,'amount'))];
        return $s->tx(fn()=>DocumentIntake::apply($cs,$year,$p,$file));
    };
    $state=fn()=>[$s->year($year)['rev'],$s->one('SELECT (SELECT COUNT(*) FROM records) AS lignes,
        (SELECT COUNT(*) FROM events) AS historique, (SELECT COUNT(*) FROM files) AS pieces')];
    $refus=static function(array $items,bool $similar,string $label) use ($apply,$state): void {
        $before=$state();
        $motif=$similar?'Même fournisseur, même date et même montant.':'Fournisseur et référence déjà enregistrés.';
        try {
            $apply($items);
        } catch (Problem $e) {
            ok($e->getCode()===409 && $e->details===($similar?['similar'=>true]:[])
                && str_starts_with($e->getMessage(),'Ligne '.count($items).' · '.$motif) && $before===$state(),$label);
            return;
        }
        throw new \RuntimeException('Refus absent · '.$label);
    };
    $a=['supplier'=>'Énergie S.A.','reference'=>'F-001','type'=>'Facture','date'=>'2041-02-01',
        'amount'=>'10','category'=>'Énergie','page'=>1];
    $b=['reference'=>'F-002','amount'=>'12','date'=>'2041-02-02']+$a;
    $mix=['supplier'=>'energie sa','reference'=>'f 002']+$a;
    $confirme=['distinct'=>true]+$mix;
    $refus([$a,$mix],true,'relevé · ressemblance malgré les accents et la ponctuation');
    $refus([$a,$b,$mix],true,'relevé · première ressemblance avant un doublon certain');
    $refus([$a,$b,$confirme],false,'relevé · confirmation sans effet sur le doublon certain suivant');
    $refus([$b,$a,$mix],false,'relevé · premier doublon certain avant une ressemblance');
    $refus([$a,$confirme,$mix],true,'relevé · une confirmation ne remplace pas la première ressemblance');
    $refus([$a,['reference'=>'f 001']+$mix],false,'relevé · même ligne, priorité au doublon certain');

    $result=$apply([$a,$b]);
    $refus([$mix],false,'relevé · ordre des tickets précédents, plus récent en premier');
    $autre=['reference'=>'F-003']+$mix;
    $refus([$autre],true,'relevé · alerte sur un ticket déjà enregistré');
    $applique=$apply([['distinct'=>true]+$autre,['supplier'=>'Autre entreprise']+$a]);
    ok($applique['count']===2 && Finance::totals($cs->view($year))['budgets'][1]===4200,
        'relevé · référence distincte confirmée et même référence pour un autre fournisseur');
    $facture=$apply([['attach'=>$result['ids'][0]]+$a],'expense');
    ok($facture['linked'] && $facture['ids']===[$result['ids'][0]] && count($cs->view($year)['records']['expense'])===4,
        'relevé · rattachement d’une facture au ticket existant sans création de doublon');
})($root);
