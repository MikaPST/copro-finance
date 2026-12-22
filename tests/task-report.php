<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require_once dirname(__DIR__).'/app/bootstrap.php';

// Jeu de données fictif et base vierge distincte par exécution.
(static function(): void {
    $assert=static function(bool $pass,string $message): void {
        if (!$pass) throw new \RuntimeException('Échec · '.$message);
    };
    $denied=static function(callable $fn) use ($assert): void {
        try {$fn();} catch (Problem $e) {$assert($e->getCode()===403,$e->getMessage()); return;}
        throw new \RuntimeException('Refus absent');
    };
    $dir=dirname(__DIR__).'/.tools/tasks-'.identifier();
    $assert(mkdir($dir,0700),'dossier de test');
    $year='2040-2041';
    try {
        $db=new Store($dir,true);
        $db->installSchema();
        $admin=new Portal($db,new Identity(1,['administrator']));
        $cs=new Portal($db,new Identity(2,['copro_finance_conseil_syndical']));
        $reader=new Portal($db,new Identity(3,['copro_finance_coproprietaire']));
        $syndic=new Portal($db,new Identity(4,['copro_finance_syndic']));
        $db->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Bilan fictif','start'=>'2040-10-28','end'=>'2041-09-10']));
        $formats=['tasksPdf'=>'pdf','tasksCsv'=>'csv','tasksXlsx'=>'xlsx'];
        $export=fn(Portal $portal,string $format)=>$db->tx(fn()=>Exports::generate($portal,$year,$format));
        $assert(str_contains($export($admin,'tasksPdf')[1],'Aucune action'),'bilan vide');
        $owner='Anaïs « Groupe 2 »';
        $a=static fn($title,$due,$status='À faire',$owner='Anaïs « Groupe 2 »',$priority='Normale',$labels='',$done=0,$total=0)=>
            compact('title','due','status','owner','priority','labels')+['description'=>'SECRET_DESCRIPTION',
                'checklist'=>str_repeat("[x] SECRET_ETAPE\n",$done).str_repeat("[ ] SECRET_ETAPE\n",$total-$done)];
        $items=[
            $a('Relancer le chauffagiste','2041-03-20','En cours',$owner,'Haute','Chauffage,Chauffage,Résidence',1,3),
            $a('Préparer la réunion','2041-03-26','À faire','Conseil','Normale','Réunion',2,4),
            $a('Contrôler la fuite du bâtiment A','2041-04-02','En cours','Atelier 1','Haute','Résidence',0,2),
            $a('Relire le devis','2041-04-03','À faire',$owner,'Basse','résidence'),
            $a('État des lieux','2040-10-28','Terminé',$owner,'Haute','Résidence',1,1),
            $a('Contrat de maintenance','2040-10-27','Terminé','Atelier 1'),
            $a('Tester la porte','2041-09-10','À faire','Atelier 1'),
            $a('Réserver la salle','2041-09-11','À faire','Conseil')
        ];
        $save=fn(string $kind,array $data)=>$db->tx(fn()=>Records::save($cs,$year,['rev'=>0,'kind'=>$kind,'data'=>$data]));
        foreach ($items as $item) $row=$save('action',$item);
        $save('comment',['title'=>'SECRET_COMMENTAIRE','action'=>$row['id']]);
        $delete=$save('action',$a('SECRET_CORBEILLE','2041-04-15'));
        $db->run('UPDATE records SET deleted=1 WHERE id=?',[$delete['id']]);
        $clock=new \DateTimeImmutable('2041-03-25T23:30:00Z');
        $v=$cs->view($year);
        $s=TaskReport::summary($v,$clock);
        $assert($s['today']==='2041-03-26' && $s['weekEnd']==='2041-04-02','minuit à Paris, changement d’heure et J+7');
        $assert([$s['total'],$s['open'],$s['done'],$s['todo'],$s['doing'],$s['high'],$s['late'],$s['dueToday'],$s['week']]===
            [8,6,2,4,2,2,1,1,2],'état et fenêtres');
        $assert($s['steps']===['done'=>4,'total'=>10] && $s['outside']['before']===1 && $s['outside']['after']===1,'étapes et hors période');
        $assert(array_column($s['months'],'total')===[1,0,0,0,0,2,2,0,0,0,0,1],'mois réels');
        $public=TaskReport::publicIndicators($items,$clock);
        foreach (['today','late','dueToday','week','high'] as $key) {
            $assert($public[$key]===$s[$key],'indicateur public identique au rapport du Conseil · '.$key);
        }
        $shared=$db->tx(fn()=>ActionShare::manage($admin,$year,[
            'mode'=>'preview','previous'=>'','exerciseRev'=>$db->year($year)['rev'],'scope'=>'board','hours'=>1
        ]))['snapshot'];
        $assert($shared['stats']['calendar']===['first'=>'2040-10','last'=>'2041-09','before'=>1,'after'=>1],
            'mêmes bornes et mêmes totaux hors période pour le calendrier public');
        foreach ($s['months'] as $m) {
            $assert(($shared['months'][$m['month']]??[0,0,0])===[$m['todo'],$m['doing'],$m['done']],
                'statuts par mois y compris les mois partiels · '.$m['month']);
        }
        $assert(array_column($s['owners'],'open')===[2,2,2] && array_column($s['labels'],'total')===[4,1,1],'responsables et étiquettes');
        $assert(array_slice(array_column($s['priorities'],'title'),0,3)===array_slice(array_column($items,'title'),0,3),'ordre de priorité');
        $assert(!str_contains(encode($s),'SECRET_'),'projection minimale');
        $logo=(new \ReflectionMethod(Exports::class,'logo'))->invoke(null,true);
        $sample=TaskReport::generate($s,$logo);
        $assert(substr_count($sample,'/MediaBox [0 0 595 842]')>=2 && str_contains($sample,'Bilan des actions') &&
            str_contains($sample,'26/03/2041') && str_contains($sample,'Contrat de maintenance') && !str_contains($sample,'SECRET_'),'bilan A4, y compris les actions clôturées');
        $v['records']['action'][0]['data']['title']=str_repeat('Dossier très long ',25);
        $v['records']['action']=array_fill(0,30,$v['records']['action'][0]);
        $long=TaskReport::generate(TaskReport::summary($v,$clock),$logo);
        $assert(substr_count($long,'/MediaBox [0 0 595 842]')>3,'sauts de page et longs titres');
        $save('action',$a('=1+2','2041-04-21'));
        $initial=$cs->view($year);
        foreach ($formats as $format=>$ext) {
            $denied(fn()=>$export($reader,$format));
            $denied(fn()=>$export($syndic,$format));
            [$type,$file]=$export($cs,$format);
            $assert($type===$ext && $export($admin,$format)[0]===$ext,'formats CS et admin');
            if ($format==='tasksPdf') {
                $assert(!str_contains($file,'SECRET_'),'confidentialité PDF');
                continue;
            }
            $path=$dir.'/test.'.$ext;
            file_put_contents($path,$file);
            $rows=Sheets::read($path,$ext);
            $assert(!str_contains(encode($rows),'SECRET_'),'confidentialité '.$ext);
            $assert(count($rows[0])===26 && count(array_filter($rows,fn($r)=>$r[0]==='Action'))===9,'détail '.$ext);
            $assert(in_array("'=1+2",array_column($rows,1),true),'formules inertes '.$ext);
            $assert($rows[1][8]==='9' && $rows[1][17]==='4' && $rows[1][18]==='10','total et étapes '.$ext);
            if ($ext==='xlsx') {
                $z=new \ZipArchive();
                $z->open($path);
                $xml=$z->getFromName('xl/worksheets/sheet1.xml');
                $assert($z->locateName('xl/styles.xml')!==false && str_contains($xml,'r="A1" s="1"'),'en-tête contrasté');
                $z->close();
                $assert(str_contains($xml,'<autoFilter') && str_contains($xml,'r="I2" t="n"') && str_contains($xml,'state="frozen"'),'classeur filtrable et numérique');
            }
        }
        $assert($initial===$cs->view($year),'aucun changement de l’exercice');
        $modules=Modules::settings($db);
        $modules['enabled']['action']=false;
        $db->tx(fn()=>Modules::save($admin,$modules+['confirm'=>true]));
        foreach ($formats as $format=>$ext) $denied(fn()=>$export($admin,$format));
        if (in_array('--sample',$GLOBALS['argv'],true)) echo base64_encode($sample);
        elseif (in_array('--long',$GLOBALS['argv'],true)) echo base64_encode($long);
        elseif (in_array('--xlsx',$GLOBALS['argv'],true)) echo base64_encode($file);
        else echo "Bilan Actions · calculs Paris, export PDF/CSV/XLSX, droits, module et confidentialité OK.\n";
    } finally {
        unset($db->db,$save,$export,$reader,$syndic,$cs,$admin,$db);
        foreach (['finance.sqlite','test.csv','test.xlsx'] as $name) if (is_file($dir.'/'.$name)) unlink($dir.'/'.$name);
        rmdir($dir);
    }
})();
