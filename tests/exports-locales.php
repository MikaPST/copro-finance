<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require_once dirname(__DIR__).'/app/bootstrap.php';

// Une base SQLite et des pièces fictives, sans dépendance au portail installé.
(static function(): void {
    $assert=static function(bool $ok,string $why): void {
        if (!$ok) throw new \RuntimeException('Export '.I18n::code().' · '.$why);
    };
    $dir=sys_get_temp_dir().'/cf-exports-'.identifier();
    $assert(mkdir($dir,0700),'répertoire temporaire');
    $original=I18n::code();
    $contents=static function(string $body,string $file) use ($assert,$dir): string {
        $path=$dir.'/archive.zip';
        file_put_contents($path,$body);
        $zip=new \ZipArchive();
        $assert($zip->open($path,\ZipArchive::RDONLY)===true,'ZIP illisible');
        try {
            $entry=$zip->getFromName($file);
            $assert(is_string($entry),'fichier manquant · '.$file);
            return $entry;
        } finally {$zip->close();}
    };
    try {
        $db=new Store($dir,true);
        $db->installSchema();
        $admin=new Portal($db,new Identity(1,['administrator']));
        $reader=new Portal($db,new Identity(2,['copro_finance_coproprietaire']));
        $year='2040-2041';
        $db->tx(fn()=>$admin->create(['id'=>$year,'title'=>'Résidence fictive','start'=>'2040-10-01','end'=>'2041-09-30']));
        $save=fn(string $kind,array $data)=>$db->tx(fn()=>Records::save($admin,$year,['rev'=>0,'kind'=>$kind,'data'=>$data]));
        // Des données libres volontairement identiques à des clés du catalogue.
        $base=['category'=>'Dépenses','source'=>'À compléter','share'=>true,'date'=>'2040-11-16'];
        $save('budget',$base+['amount'=>'1200','version'=>'Initial']);
        $save('expense',$base+['amount'=>'1234.56','type'=>'Facture','supplier'=>'Réunion','reference'=>'F-1','accountCode'=>'60201500']);
        $save('expense',$base+['amount'=>'-23.45','type'=>'Avoir','supplier'=>'Réunion','reference'=>'A-2','accountCode'=>'60201500']);
        $task=$save('action',['title'=>'Budget proposé','owner'=>'Haute','labels'=>'Dépenses','status'=>'En cours',
            'priority'=>'Haute','due'=>'2040-11-16','checklist'=>'[x] SECRET_ETAPE']);
        $save('action',['title'=>'=1+2','status'=>'À faire','priority'=>'Normale']);
        $save('comment',['title'=>'SECRET_INTERNE','action'=>$task['id']]);
        $save('meeting',['title'=>'SECRET_REUNION','date'=>'2040-12-10','agenda'=>'Budget initial']);
        $question=$save('question',['title'=>'Avis fictif','category'=>'Finances','priority'=>'Haute','source'=>'Comptes',
            'finding'=>'Observation fictive','question'=>'Avis à recevoir','share'=>true]);
        $db->tx(fn()=>Fields::save($db,$admin->user,$year,['field'=>$question['id'].':answer','value'=>'Facture','rev'=>0]));
        foreach (['En validation','Publié'] as $state) {
            $db->tx(fn()=>$admin->transition($year,['state'=>$state,'rev'=>$db->year($year)['rev'],'confirm'=>true]));
        }
        $before=$admin->view($year);
        $export=fn(Portal $portal,string $format)=>$db->tx(fn()=>Exports::generate($portal,$year,$format));
        $catalogue=decode(file_get_contents(dirname(__DIR__).'/app/Locales/exports.json'));
        $dates=['fr'=>'16/11/2040','en'=>'16 Nov 2040','it'=>'16/11/2040','es'=>'16/11/2040','de'=>'16.11.2040','pt'=>'16/11/2040'];
        $amounts=['fr'=>'1 211,11 €','en'=>'€1,211.11','it'=>'1.211,11 €','es'=>'1.211,11 €','de'=>'1.211,11 €','pt'=>'1 211,11 €'];
        $languages=['fr'=>'fr-FR','en'=>'en-GB','it'=>'it-IT','es'=>'es-ES','de'=>'de-DE','pt'=>'pt-PT'];
        $reports=['annual'=>'Bilan d’exercice','annualPublic'=>'Bilan d’exercice','report'=>'Rapport d’analyse',
            'summary'=>'Synthèse copropriétaires','minutes'=>'Compte rendu de revue','tasksPdf'=>'Bilan des actions'];
        $json=$summary=null;
        foreach ($languages as $code=>$tag) {
            I18n::use($code);
            $actions=$before;
            $actions['records']['action'][]=['data'=>['owner'=>'Non attribuée','title'=>'Nouvelle tâche']];
            $computed=TaskReport::summary($actions);
            $summary??=$computed;
            $assert($summary===$computed && count($computed['owners'])===3,'responsable homonyme et agrégats invariants');
            foreach ($catalogue as $label=>$row) {
                $assert(is_string($label) && count($row)===5 && array_is_list($row),'catalogue');
                $word=I18n::export($label);
                $assert($word!=='' && strip_tags($word)===$word && $word===($code==='fr'?$label:$row[array_search($code,array_keys($languages),true)-1]),$label);
                preg_match_all('/\{[a-z]+\}/',$label,$expected);
                preg_match_all('/\{[a-z]+\}/',$word,$actual);
                sort($expected[0]);
                sort($actual[0]);
                $assert($actual===$expected,'variables du modèle · '.$label);
            }
            foreach ($reports as $format=>$heading) {
                $public=in_array($format,['annualPublic','summary'],true);
                [$ext,$body]=$export($public?$reader:$admin,$format);
                $assert($ext==='pdf' && str_starts_with($body,'%PDF-1.4') && str_contains($body,'/Lang ('.$tag.')'),$format);
                $has=static fn(string $text)=>str_contains($body,iconv('UTF-8','Windows-1252',$text));
                $assert($has(I18n::export($heading)),'titre · '.$format);
                $assert($has('SECRET_INTERNE')===($format==='minutes') && $has('SECRET_REUNION')===($format==='minutes'),
                    'filtre des notes et réunions · '.$format);
                if (str_starts_with($format,'annual')) {
                    $assert($has($amounts[$code]) && $has('Dépenses') && $has(I18n::export('Électricité par mois')),'bilan annuel');
                } elseif ($format==='tasksPdf') {
                    $assert($has($dates[$code]) && $has('Budget proposé') && $has(I18n::export('Priorité haute')) && !$has('SECRET_ETAPE'),'bilan actions');
                } else {
                    $assert($has(I18n::export('Réponse').' · Facture') && $has(I18n::export('Budget initial')),'données de revue');
                    if ($code!=='fr') $assert(!$has('Réalisé calculé sur les seules') && !$has('Versions recalculées'),'origine des totaux');
                }
            }
            foreach (['tasksCsv','tasksXlsx','csv','xlsx'] as $format) {
                [$ext,$body]=$export($admin,$format);
                $tasks=str_starts_with($format,'tasks');
                $assert($ext===strtolower(substr($format,$tasks?5:0)),'extension');
                if ($ext==='csv') $assert(str_starts_with($body,"\xEF\xBB\xBF") && mb_check_encoding($body,'UTF-8'),'CSV UTF-8');
                $path=$dir.'/export.'.$ext;
                file_put_contents($path,$body);
                $rows=Sheets::read($path,$ext);
                $assert($rows[$tasks?0:1][0]===I18n::export($tasks?'Type de ligne':'Module'),'en-tête du tableau');
                if ($tasks) {
                    $items=array_values(array_filter($rows,fn($r)=>$r[0]===I18n::export('Action')));
                    $assert(count($items)===2 && in_array("'=1+2",array_column($items,1),true),'formule inerte');
                    $assert(in_array(I18n::export('Non attribuée'),array_column($items,2),true),'action sans responsable');
                    $task=$items[array_search('Budget proposé',array_column($items,1),true)];
                    $assert(array_slice($task,1,6)===['Budget proposé','Haute',$dates[$code],I18n::export('En cours'),I18n::export('Haute'),'Dépenses'],'tâche et textes libres');
                    $assert(!str_contains(encode($rows),'SECRET_') && $rows[1][8]==='2','confidentialité et totaux');
                } else {
                    $expenses=array_values(array_filter($rows,fn($r)=>$r[0]===I18n::export('Dépense')));
                    $assert(count($expenses)===2 && $expenses[0][1]==='Réunion' && $expenses[0][2]==='Dépenses'
                        && $expenses[0][4]===$dates[$code] && $expenses[0][5]==='À compléter','dépenses et textes libres');
                    $values=array_column($expenses,3);
                    $decimal=$ext==='xlsx'||$code==='en'?'.':',';
                    $assert(in_array('1234'.$decimal.'56',$values,true) && in_array('-23'.$decimal.'45',$values,true),'centimes signés');
                    $assert(str_contains(encode($expenses),I18n::export('Avoir')) && str_contains(encode($expenses),I18n::export('Facture')),'natures');
                    if ($ext==='xlsx') {
                        $sheet=$contents($body,'xl/worksheets/sheet1.xml');
                        $assert(str_contains($sheet,'t="n"><v>-23.45</v>') && !str_contains($sheet,'<f>'),'montants numériques XLSX');
                    } else $csv=$body;
                }
            }
            [, $data]=$export($admin,'json');
            [, $archive]=$export($admin,'zip');
            $json??=$data;
            $assert($json===$data && $contents($archive,'dossier.json')===$json && $contents($archive,'tableau.csv')===$csv,'JSON portable et tableau ZIP');
            $assert($admin->view($year)===$before,'aucune modification de l’exercice');
        }
        echo "Exports · 6 langues, 72 exports réels sur données fictives, confidentialité, dates, montants et JSON invariant OK\n";
    } finally {
        I18n::use($original);
        unset($save,$export,$reader,$admin,$db);
        $items=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        unset($items);
        rmdir($dir);
    }
})();
