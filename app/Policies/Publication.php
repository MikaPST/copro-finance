<?php
declare(strict_types=1);
namespace CoproFinance;

final class Publication {
    private const SHARED=[
        'budget'=>['category','version','amount','date','source'],
        'expense'=>['category','supplier','accountCode','garageShare','nature','amount','date','reference','source','type','matched','work'],
        'work'=>['title','amount','decision','date','plannedDate','source','status'],
        'saving'=>['title','amount','period','baseline','method','status','source'],
        'assembly'=>['title','date','proposal','decision','source'],
        'document'=>['title','category','file','filename','version','date','source'],
        'question'=>['title','category','priority','finding','question','method','hypothesis','source','page'],
    ];
    public static function filter(array $view): array {
        return self::select($view,[],false);
    }

    /** Seule une publication validée fige les agrégats. La lecture ne consulte jamais le brouillon. */
    public static function snapshot(array $view,?array $previous=null): array {
        $public=$previous??self::filter($view);
        if (isset($view['exercise']['rev'])) $public['exercise']['rev']=$view['exercise']['rev'];
        $public['exercise']['actual_status']=$view['exercise']['actual_status'];
        $t=Finance::totals($view);
        $summary=array_intersect_key($t,array_flip(['budgets','aliases','referenceIndex','referenceVersion',
            'referenceAmount','delta','percent','works']));
        $summary['origin']='Synthèse collective à la date de publication. Les charges courantes excluent les travaux et les provisions.';
        // La conclusion comptable est distincte des empreintes, identifiants et pages des pièces.
        $summary['evidence']=array_fill_keys(array_keys($t['evidence']),true);
        $activity=Finance::activity($view['records']);
        $counts=$activity['counts'];
        $activity['counts']=$summary['categories']=$summary['byCategory']=[];
        $known=[];
        foreach (['expense','budget'] as $kind) {
            foreach ($public['records'][$kind]??[] as $r) $known[$r['data']['category']]=true;
        }
        foreach ($public['initial']['budgetRows']??[] as $row) $known[$row[0]]=true;
        $used=[];
        foreach ($t['byCategory'] as $row) {
            $name=$row['category'];
            $base=isset($known[$name])?$name:self::collectiveLabel($name);
            $label=$base;
            for ($i=2;isset($used[$label]);$i++) $label=$base.' ('.$i.')';
            $used[$label]=true;
            $summary['byCategory'][]=['category'=>$label]+array_intersect_key($row,['values'=>1,'delta'=>1,'percent'=>1]);
            if (isset($t['categories'][$name])) $summary['categories'][$label]=$t['categories'][$name];
            if (isset($counts[$name])) $activity['counts'][$label]=$counts[$name];
        }
        $summary['collective']=$activity;
        $public['financialSummary']=$summary;
        return $public;
    }

    // Un poste libre peut reprendre le nom d'un résident ou une référence de facture.
    public static function collectiveLabel(string $name): string {
        $safe=['Eau','Électricité','Électricité du parking','Électricité parking','Énergie de chauffage et ECS',
            'Chauffage','Chauffage et eau chaude','Fournitures et équipements','Nettoyage','Locations et téléphonie',
            'Contrats de maintenance','Entretien et réparations','Assurances','Banque','Forfait du syndic',
            'Convocations et PV','Envois électroniques','Honoraires d’AG','Location de salle','Arrondi de répartition',
            'Honoraires sur travaux','Travaux'];
        preg_match('/^(?:(\d{3,8})[\s·-]+)?(.*)$/uD',trim($name),$parts);
        $code=$parts[1]??'';
        foreach ($safe as $label) {
            if (mb_strtolower($parts[2]??'')===mb_strtolower($label)) return ($code!==''?$code.' · ':'').$label;
        }
        return $code!==''?'Poste '.$code:'Autre poste';
    }

    /** Refaire uniquement le filtrage sur l'instantané déjà publié. Aucun changement de brouillon
     *  ne doit apparaître chez les lecteurs à l'occasion d'un retrait de PDF. */
    public static function visible(array $snapshot,array $restricted): array {
        if (!$restricted) return $snapshot;
        $public=self::select($snapshot,$restricted,true);
        if (isset($snapshot['financialSummary'])) $public['financialSummary']=$snapshot['financialSummary'];
        return $public;
    }

    private static function select(array $view,array $restricted,bool $published): array {
        $src=$view['initial'];
        $base=['version'=>1,'title'=>$view['exercise']['title'],'items'=>[],'sources'=>[]];
        foreach (['budgets','budgetRows','charts','summary'] as $key) $base[$key]=$src[$key]??($key==='summary'?'':[]);
        $records=$fields=$allowedFiles=$allowedIds=$works=$versions=[];
        foreach ($view['records']['document']??[] as $r) {
            foreach ($r['data']['restrictedFiles']??[] as $file) $restricted[$file]=true;
            if (($r['data']['share']??$published)!==true || isset($restricted[$r['data']['file']])) continue;
            $allowedIds[]=$r['id'];
            $versions[$r['id']]=$r['data']['file'];
            // Un nom hérité de l'ancien dossier peut désigner la version signalée.
            if (isset($r['data']['filename']) && empty($r['data']['restrictedFiles'])) {
                $allowedFiles[]=$r['data']['filename'];
                $base['sources'][$r['data']['title']]=$r['data']['filename'];
            }
        }
        foreach ($view['records']['work']??[] as $r) if (($r['data']['share']??$published)===true) $works[]=$r['id'];
        $include=function(string $id) use (&$fields,$view) {
            foreach (['answer','status'] as $key) {
                $name=$id.':'.$key;
                $fields[$name]=array_intersect_key($view['fields'][$name],['value'=>1,'rev'=>1]);
            }
        };
        foreach ($src['items'] as $q) {
            $clean=array_intersect_key($q,array_flip(['id','category','priority','title','finding','question']));
            $clean['references']=[];
            foreach ($q['references']??[] as $r) {
                if (in_array($r['file'],$allowedFiles,true)) $clean['references'][]=array_intersect_key($r,['file'=>1,'page'=>1,'label'=>1]);
            }
            if ($clean['references']) $clean['source']=implode(', ',array_column($clean['references'],'label'));
            $include($q['id']);
            $base['items'][]=$clean;
        }
        foreach (self::SHARED as $kind=>$keys) {
            foreach ($view['records'][$kind]??[] as $row) {
                $d=$row['data'];
                if (($d['share']??$published)!==true || (!empty($d['work']) && !in_array($d['work'],$works,true))) continue;
                if ($kind==='document' && !isset($versions[$row['id']])) continue;
                $clean=array_intersect_key($d,array_flip($keys));
                if ($kind==='document' && !empty($d['restrictedFiles'])) unset($clean['filename']);
                foreach ($d['references']??[] as $ref) {
                    if (($versions[$ref['document']]??null)===$ref['file'] && !isset($restricted[$ref['file']])) {
                        $clean['references'][]=array_intersect_key($ref,['document'=>1,'file'=>1,'page'=>1]);
                    } else unset($clean['source'],$clean['page']);
                }
                if (!empty($d['document'])) {
                    if (in_array($d['document'],$allowedIds,true)) $clean['document']=$d['document'];
                    else unset($clean['page'],$clean['source']);
                }
                if ($kind==='question') $include($row['id']);
                $records[$kind][]=['kind'=>$kind,'id'=>$row['id'],'data'=>$clean];
            }
        }
        // La copie publique ne reçoit aucune preuve interne ou portant sur une version non publiée.
        $proof=Finance::evidence($src,$records);
        if ($proof) $base['evidence']=$proof;
        $exercise=$view['exercise'];
        // Une vue partielle ne peut pas reprendre l'approbation d'un total différent.
        if (!isset($view['financialSummary']) && $exercise['actual_status']==='Approuvé' && Finance::totals($view)['budgets'][1]!==Finance::totals(['records'=>$records,'initial'=>$base])['budgets'][1]) {
            $exercise['actual_status']='À vérifier';
        }
        if ($exercise['actual_status']!=='Approuvé') unset($base['evidence']['accountsApproval']);
        $exercise['state']='Publié';
        return ['exercise'=>$exercise,'initial'=>$base,'fields'=>$fields,'records'=>$records];
    }
}
