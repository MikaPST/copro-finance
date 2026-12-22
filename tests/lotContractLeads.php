<?php
declare(strict_types=1);
namespace CoproFinance;

(static function(string $root): void {
    $dir=$root.'/references';
    mkdir($dir,0700);
    $s=new Store($dir,true);
    $s->tx(fn()=>$s->schema());
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $year='2040-2041';
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Test rapprochement','start'=>'2040-10-01','end'=>'2041-09-30','scope'=>'Test']));
    $upload=static function(string $kind,array $items,array $options=[]) use ($dir,$cs,$s,$year): array {
        $file=$dir.'/'.$kind.'.pdf';
        file_put_contents($file,"%PDF-1.4\n% Fictif $kind\n%%EOF");
        $payload=['type'=>$kind,'title'=>'Test '.$kind,'destination'=>$year,'rev'=>$s->year($year)['rev'],
            'confirm'=>true,'items'=>$items,'pages'=>5,'hash'=>hash_file('sha256',$file)]+$options;
        return $s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,$file));
    };
    $base=['type'=>'Facture','supplier'=>'Services test','date'=>'2041-02-13','accountCode'=>'61100000','category'=>'Nettoyage'];
    $entries=[$base+['reference'=>'L1','page'=>1,'amount'=>'40'],$base+['reference'=>'L2','page'=>2,'amount'=>'80']];
    $statement=$upload('statement',$entries,['total'=>'120']);
    $v=$cs->view($year);
    $doc=array_column($v['records']['document'],'data','id')[$statement['document']];
    $items=array_map(static fn($r)=>['id'=>$r['id'],'rev'=>$r['rev'],'page'=>$r['data']['references'][0]['page'],
        'ledgerReference'=>'FA145','reference'=>$r['data']['reference'],'amount'=>$r['data']['amount']]+$base,$v['records']['expense']);
    $complete=static function(array $items) use ($year,$s,$cs,$dir,$statement,$doc): array {
        $payload=['type'=>'statement','id'=>$statement['document'],'file'=>$doc['file'],'destination'=>$year,
            'rev'=>$s->year($year)['rev'],'pages'=>5,'confirm'=>true,'completeReferences'=>true,
            'items'=>$items,'hash'=>hash_file('sha256',$dir.'/statement.pdf')];
        return $s->tx(fn()=>DocumentIntake::apply($cs,$year,$payload,null));
    };
    $wrong=$items;
    ++$wrong[1]['amount'];
    rejects(409,fn()=>$complete($wrong),'relecture interrompue au centime près');
    ok($cs->view($year)['records']['expense']===$v['records']['expense'],'annulation complète des références partielles');
    ok($complete($items)['completed']===2,'relecture contrôlée des références du relevé');
    rejects(409,fn()=>$complete($items),'relecture obsolète refusée');
    $new=$cs->view($year)['records']['expense'];
    foreach ($new as $row) {
        $original=array_column($v['records']['expense'],'data','id')[$row['id']];
        ok($row['data']==$original+['ledgerReference'=>'FA145'],'mêmes comptes, montants, pages, date et identifiant');
    }
    $invoice=['page'=>1,'reference'=>'FA145','amount'=>'120','date'=>'2041-02-01']+$base;
    rejects(409,fn()=>$upload('expense',[$invoice]),'la facture complète ne double pas les deux ventilations du relevé');
    ok(count($cs->view($year)['records']['document'])===1,'aucun PDF ajouté en cas de doublon');
    $meeting=['title'=>'Assemblée','agenda'=>'Mandat','date'=>'2041-02-01','page'=>1,'pages'=>[2,3],
        'mandateSupplier'=>'Gestion test','mandateStart'=>'2041-05-01','mandateEnd'=>'2042-03-31','mandatePages'=>'2, 3'];
    rejects(422,fn()=>$upload('meeting',[['mandatePages'=>'2, 4']+$meeting]),'page du mandat absente des pages relues');
    rejects(422,fn()=>$upload('meeting',[['mandateEnd'=>'2040-11-30']+$meeting]),'mandat avec dates inversées');
    $upload('meeting',[$meeting]);
    $saved=$cs->view($year);
    ok(empty($saved['records']['contract'])&&$saved['records']['meeting'][0]['data']['mandatePages']==='2, 3',
        'une piste seule ne vaut pas création de contrat');
    $published=encode(Publication::filter($saved));
    ok(!str_contains($published,'Gestion test')&&!str_contains($published,'FA145'),'références internes et pistes de contrats privées');
})($root);
