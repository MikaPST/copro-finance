<?php
declare(strict_types=1);
namespace CoproFinance;

// Compter les balayages de dépenses, sans imposer de durée dépendante du poste.
final class ExpenseScanStatement extends \PDOStatement {
    public static int $scans=0;
    protected function __construct() {}
    public function execute(?array $params=null): bool {
        if (str_starts_with($this->queryString,'SELECT data FROM records WHERE exercise=? AND kind=')
            && (str_contains($this->queryString,"kind='expense'") || ($params[1]??null)==='expense')) self::$scans++;
        return parent::execute($params);
    }
}

(static function(string $root): void {
    $dir=$root.'/doublons';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->installSchema();
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $next='2041-2042';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Lot A','start'=>'2040-10-01','end'=>'2041-09-30']));
    $s->tx(fn()=>$admin->create(['id'=>$next,'title'=>'Lot B','start'=>'2041-10-01','end'=>'2042-09-30']));
    $line=['supplier'=>'Énergie test','category'=>'Eau','amount'=>'1,25','date'=>'2041-01-03',
        'type'=>'Facture','source'=>'Exemple'];
    $save=static fn(string $ref,array $fields=[],array $edit=[])=>Records::save($cs,$year,
        $edit+['kind'=>'expense','rev'=>0,'data'=>['reference'=>$ref]+$fields+$line]);
    $first=$s->tx(fn()=>$save('A-1'));
    $s->tx(function() use ($s,$save,$admin,$year,$next,$line,$first): void {
        $save('A-2');
        rejects(409,fn()=>Records::save($admin,$year,['kind'=>'expense','rev'=>0,
            'data'=>['reference'=>' a-1 ','supplier'=>' ÉNERGIE TEST ','amount'=>'2','type'=>'Provision']+$line]),
            'doublon préexistant entre auteurs malgré casse, espaces, nature et montant');
        rejects(409,fn()=>$save('a-2'),'doublon créé plus tôt dans la transaction');
        $save('A-1',['supplier'=>'Autre fournisseur']);
        $save('A1'); // La saisie ordinaire conserve la ponctuation, contrairement au rapprochement OCR.
        Records::save($admin,$next,['kind'=>'expense','rev'=>0,
            'data'=>['reference'=>'A-1','date'=>'2041-11-03']+$line]);
        rejects(409,fn()=>$save('A-2'),'séparation entre exercices dans une même transaction');
        $change=$save('A-1',['amount'=>'3,00'],$first);
        rejects(409,fn()=>$save('A-2',[],$change),'édition vers la clé d’une autre ligne refusée');
        $save('A-3',[],$change);
        $save('A-1');
        rejects(409,fn()=>$save('A-3'),'la modification libère seulement l’ancienne référence');
    });
    $avant=fn()=>[$s->year($year)['rev'],$s->one('SELECT COUNT(*) AS n FROM records'),
        $s->one('SELECT COUNT(*) AS n FROM events'),$s->one('SELECT COUNT(*) AS n FROM audit')];
    $etat=$avant();
    rejects(409,fn()=>$s->tx(function() use ($save): void {
        $save('Annulée');
        $save('A-3');
    }),'conflit de fin de lot');
    ok($avant()===$etat,'conflit sans écriture partielle ni événement, audit ou révision indue');
    $s->tx(fn()=>$save('Annulée'));
    rejects(409,fn()=>$s->tx(fn()=>$save('annulée')),'relecture après annulation puis nouvelle insertion');

    $matrix=[array_keys($line+['reference'=>''])];
    for ($i=0;$i<32;$i++) $matrix[]=array_values($line+['reference'=>'Lot-'.$i]);
    $path=$dir.'/lot.csv';
    file_put_contents($path,Sheets::csv($matrix));
    $p=['format'=>'csv','kind'=>'expense'];
    $pre=Imports::prepare($admin,$year,$path,$p);
    ok(!$pre['errors'] && count($pre['changes'])===32,'aperçu du lot de dépenses CSV');
    $s->db->setAttribute(\PDO::ATTR_STATEMENT_CLASS,[ExpenseScanStatement::class]);
    $lot=$s->tx(fn()=>Imports::prepare($admin,$year,$path,$p+['token'=>$pre['token'],'confirm'=>true],true));
    $scans=ExpenseScanStatement::$scans;
    ok($lot['count']===32,'toutes les dépenses CSV intégrées');
    $s->tx(function() use ($s,$save,$admin,$year,$lot): void {
        rejects(409,fn()=>$save('LOT-0'),'ligne du lot déjà présent');
        Imports::undo($admin,$year,$lot['batch']);
        $save('LOT-0');
        rejects(409,fn()=>$save('Lot-0'),'référence réutilisable exactement une fois après annulation');
    });
    $xlsx=$dir.'/dépenses.xlsx';
    file_put_contents($xlsx,Sheets::xlsx($matrix));
    $pre=Imports::prepare($admin,$year,$xlsx,['format'=>'xlsx','kind'=>'expense']);
    ok(count($pre['errors'])===1 && count($pre['changes'])===31,'XLSX distingue référence réutilisée et lignes annulées');
    ok($scans===1,"un seul balayage des références pour 32 dépenses CSV ($scans observé)");
})($root);
