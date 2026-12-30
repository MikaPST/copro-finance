<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une liste fermée de lectures. Aucun argument n'est un chemin, une URL, du SQL ou un identifiant de document. */
final class McpReadTools {
    private const LISTING='lister_exercices';
    private const NAMES=[
        self::LISTING=>'Liste les exercices autorisés avec dates, état de publication, révision et statut du réalisé.',
        'lire_indicateurs'=>'Lit les KPI financiers et les versions du budget. Les travaux et provisions sont exclus des charges courantes.',
        'diagnostiquer_exercice'=>'En une lecture, recalcule les KPI, rapproche les totaux des mois et des postes et signale les dépassements et les références PDF manquantes. Ne valide pas les comptes.',
        'lire_postes'=>'Compare les dépenses au budget de référence par poste collectif. Les libellés libres sont masqués.',
        'lire_mois'=>'Lit les charges par mois d’écriture et l’électricité du parking avant et après réaffectation, ainsi que celle de la résidence.',
        'verifier_justificatifs'=>'Compte les écritures avec ou sans référence à une page de PDF de la version courante. Ne lit ni les fichiers ni leur contenu.',
    ];

    public static function catalog(): array {
        $tools=[];
        foreach (self::NAMES as $name=>$label) {
            $description=I18n::t($label);
            $props=$name===self::LISTING?[]:['exercice'=>['type'=>'string','pattern'=>'^[0-9]{4}-[0-9]{4}$',
                'description'=>I18n::t('Identifiant renvoyé par lister_exercices, au format AAAA-AAAA.')]];
            $tools[]=compact('name','description')+[
                'inputSchema'=>['type'=>'object','properties'=>(object)$props,'required'=>array_keys($props),'additionalProperties'=>false],
                'annotations'=>['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false]
            ];
        }
        return $tools;
    }

    /** Seuls les compteurs issus d'états prédéfinis sortent du portail. */
    public static function summary(Store $s,array $ctx,array $args): array {
        $kind=$args['fonctionnalite']??null;
        $year=$args['exercice']??null;
        ensure(count($args)===2 && is_string($year) && in_array($kind,McpDrafts::KINDS,true),'Fonctionnalité et exercice attendus.');
        $exercise=array_column($ctx['scope'],null,'id')[$year]??null;
        $granted=$ctx['featureModes'][$kind]??null;
        ensure($exercise && in_array($granted,['read','propose','direct'],true),'Synthèse indisponible.',403);
        $financial=in_array($kind,McpDrafts::FINANCE,true);
        if (!$financial) Modules::check($s,$kind);
        $mode=$granted;
        if ($exercise['state']!=='Brouillon'
            || (($financial || $kind==='work') && $exercise['actual_status']==='Approuvé')
            || ($kind==='action' && ActionShare::indicator($s,$year,true))
            || ($financial && $mode!=='read' && (!$ctx['kpi'] || !in_array($year,array_column(McpDocuments::available($s,$ctx['documents']),'exercise'),true)))) {
            $mode='read';
        }
        $rows=$s->all('SELECT id,data FROM records WHERE exercise=? AND kind=? AND deleted=0',[$year,$kind]);
        $counts=[];
        $today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $key=match ($kind) {'budget'=>'version','expense'=>'type',default=>'status'};
        $allowed=Records::schema()[$kind][$key][1]??[];
        if ($kind==='question') {
            $initial=decode($s->year($year)['initial']);
            $fields=Fields::read($s,$year,$initial);
            foreach ($initial['items'] as $item) $rows[]=['id'=>$item['id'],'data'=>'{}'];
            $allowed=Fields::STATES;
        }
        foreach ($rows as $row) {
            $d=decode($row['data']);
            $value=$kind==='question'?($fields[$row['id'].':status']['value']??null):($d[$key]??null);
            $label=match ($kind) {
                'contract'=>($d['end']??'')<$today?'Terminé':(($d['start']??'')>$today?'À venir':'En cours'),
                'assembly'=>trim($d['decision']??'')===''?'À préparer':'Décision préparatoire renseignée',
                default=>in_array($value,$allowed,true)?$value:'Non renseigné',
            };
            $counts[$label]=($counts[$label]??0)+1;
        }
        return ['exercice'=>$exercise,'fonctionnalite'=>$kind,'mode'=>$mode,'modeAutorise'=>$granted,
            'nombre'=>count($rows),'repartition'=>(object)$counts,'vue'=>I18n::t('Fiches courantes du conseil, hors corbeille et propositions en attente.')];
    }

    public static function call(Store $s,array $scope,string $name,array $args,array $ctx=[]): array {
        $explain=$name==='expliquer_poste';
        ensure(isset(self::NAMES[$name]) || ($explain && !empty($ctx['kpi'])),'Outil inconnu.');
        if ($name===self::LISTING) {
            ensure(!$args,'Aucun paramètre attendu.');
            return ['exercices'=>$scope];
        }
        if ($explain) {
            ensure(!array_diff(array_keys($args),['exercice','poste','revision','page']) && is_string($args['poste']??null)
                && is_int($args['revision']??null) && (!array_key_exists('page',$args) || (is_int($args['page']) && $args['page']>0)),
                'Poste, révision ou page incorrects.');
        } else ensure(array_keys($args)===['exercice'],'Un identifiant d’exercice est requis.');
        ensure(is_string($args['exercice']??null),'Un identifiant d’exercice est requis.');
        $year=$args['exercice'];
        $exercise=array_column($scope,null,'id')[$year]??null;
        ensure($exercise!==null,'Exercice indisponible pour cet accès.',403);
        if ($explain) ensure($exercise['rev']===$args['revision'],'Les chiffres ont changé. Relisez le diagnostic ou les postes.',409);
        $records=[];
        foreach ($s->all("SELECT kind,id,data FROM records WHERE exercise=? AND deleted=0
            AND kind IN ('expense','work','budget','document') ORDER BY changed DESC,rowid DESC",[$year]) as $r) {
            $records[$r['kind']][]=['id'=>$r['id'],'data'=>decode($r['data'])];
        }
        $result=['exercice'=>$exercise,'vue'=>I18n::t('Conseil · données courantes, y compris les corrections en brouillon')];
        if ($name==='verifier_justificatifs') return $result+self::coverage($records);
        $result+=['unite'=>I18n::t('centimes EUR signés, sauf pourcentages et compteurs'),'absence'=>I18n::t('null = non disponible')];
        $activity=Finance::activity($records);
        if ($name==='lire_mois') return $result+['mois'=>self::months($activity['months'],$exercise)];
        $initial=decode($s->year($year)['initial']);
        $t=Finance::totals(compact('records','initial','exercise'));
        if ($name==='lire_postes' || $name==='diagnostiquer_exercice' || $explain) {
            $posts=[];
            $used=[];
            foreach ($t['byCategory'] as $row) {
                $base=Publication::collectiveLabel($row['category']);
                $n=$used[$base]=($used[$base]??0)+1;
                $post=['poste'=>$base.($n>1?' ('.$n.')':''),
                    'budget'=>$t['referenceIndex']===null?null:$row['values'][$t['referenceIndex']],'depenses'=>$row['values'][1],
                    'ecart'=>$row['delta'],'ecritures'=>$activity['counts'][$row['category']]??0];
                if ($explain && $args['poste']===$post['poste']) {
                    return $result+['reference'=>$t['referenceVersion'],'poste'=>$post]+McpChecks::explain(
                        $s,$ctx,$year,$records['expense']??[],$row['category'],$args['page']??1);
                }
                $posts[]=$post;
            }
            ensure(!$explain,'Utilisez le libellé exact renvoyé par lire_postes.');
            if ($name==='diagnostiquer_exercice') return $result+self::diagnostic(self::indicators($t,$activity),
                self::months($activity['months'],$exercise),$posts,self::coverage($records),$exercise);
            return $result+['reference'=>$t['referenceVersion'],'postes'=>$posts];
        }
        return $result+self::indicators($t,$activity);
    }

    private static function diagnostic(array $indicateurs,array $months,array $posts,array $coverage,array $exercise): array {
        $alertes=$controles=$postesEnDepassement=[];
        $total=$indicateurs['depenses'];
        if ($total===null) $alertes[]=['code'=>'charges_absentes','message'=>I18n::t('Renseigner les charges courantes.')];
        if ($indicateurs['budget']===null) $alertes[]=['code'=>'budget_absent','message'=>I18n::t('Renseigner le budget de référence.')];
        if ($indicateurs['ecartDepensesMoinsBudget']>0) $alertes[]=['code'=>'depassement_budget','montant'=>$indicateurs['ecartDepensesMoinsBudget']];
        if ($exercise['actual_status']!=='Approuvé') $alertes[]=['code'=>'realise_a_revoir','statut'=>$exercise['actual_status']];
        foreach (['mois'=>$months,'postes'=>$posts] as $key=>$rows) {
            $values=array_filter(array_column($rows,'depenses'),fn($v)=>$v!==null);
            $somme=$values?array_sum($values):null;
            $ecritures=array_sum(array_column($rows,'ecritures'));
            $concordant=$total===null && $somme===null?null:($somme===$total && $ecritures===$indicateurs['ecritures']);
            $controles[$key]=compact('somme','ecritures','concordant');
            if ($concordant===false) $alertes[]=['code'=>'ecart_'.$key,'message'=>I18n::t('Vérifier la répartition des charges.')];
        }
        foreach ($posts as $row) {
            if ($row['ecart']>0) $postesEnDepassement[]=$row;
            if ($row['budget']===null && $row['ecritures']>0 && $indicateurs['budget']!==null)
                $alertes[]=['code'=>'poste_sans_budget','poste'=>$row['poste'],'depenses'=>$row['depenses']];
        }
        usort($postesEnDepassement,fn($a,$b)=>$b['ecart']<=>$a['ecart']);
        if ($postesEnDepassement) $alertes[]=['code'=>'depassement_postes','nombre'=>count($postesEnDepassement)];
        foreach ($coverage['lignes'] as $group=>$row) {
            if ($row['sansPage']) $alertes[]=['code'=>'page_manquante','groupe'=>$group,'nombre'=>$row['sansPage']];
        }
        return compact('indicateurs','controles','alertes','postesEnDepassement')+['justificatifs'=>$coverage,
            'limite'=>I18n::t('Contrôle interne des données saisies. Comparer les pièces autorisées avec le relevé du syndic avant revue humaine.')];
    }

    private static function indicators(array $t,array $a): array {
        $budget=$t['referenceAmount'];
        $actual=$t['budgets'][1];
        $planned=$diffs=[];
        foreach ($t['byCategory'] as $row) {
            $plan=$t['referenceIndex']===null?null:$row['values'][$t['referenceIndex']];
            if ($plan!==null) $planned[]=$plan;
            if ($row['delta']!==null) $diffs[]=$row['delta'];
        }
        rsort($planned,SORT_NUMERIC);
        $over=array_filter($diffs,fn($n)=>$n>0);
        $sum=static function(string $key) use ($a): ?int {
            $values=array_column($a['months'],$key);
            return $values?array_sum($values):null;
        };
        return [
            'budgetParVersion'=>array_combine(Finance::VERSIONS,$t['budgets']),
            'versionReference'=>$t['referenceVersion'],'budget'=>$budget,'depenses'=>$actual,'ecritures'=>$a['entries'],
            'ecartDepensesMoinsBudget'=>$t['delta'],'consommePourcent'=>$budget && $actual!==null?round(100*$actual/$budget,2):null,
            'revisionBudget'=>Finance::variance($t['budgets'][2],$t['budgets'][0])['delta'],
            'postesBudgetes'=>$planned?count(array_filter($planned,fn($n)=>$n>0)):null,
            'partTroisPremiersPourcent'=>$planned && $budget>0?round(100*array_sum(array_slice($planned,0,3))/$budget,2):null,
            'postesEnDepassement'=>$diffs?count($over):null,'depassementsCumules'=>$diffs?array_sum($over):null,
            'travauxBudgetVote'=>$a['workBudget'],'travauxDepenses'=>$t['works'],
            'parkingAvant'=>$sum('before'),'partGarages'=>$sum('garages'),'parkingNet'=>$sum('net'),'electriciteResidence'=>$sum('residence'),
            'constats'=>array_keys($t['evidence'])
        ];
    }

    private static function months(array $months,array $e): array {
        if (!empty($e['start']) && !empty($e['end'])) {
            $start=new \DateTimeImmutable(substr($e['start'],0,7).'-01');
            $last=substr($e['end'],0,7);
            for ($i=0;$i<24 && $start->format('Y-m')<=$last;$i++,$start=$start->modify('+1 month')) {
                $months[$start->format('Y-m')]??=[];
            }
        }
        ksort($months);
        $rows=[];
        foreach ($months as $month=>$data) {
            $rows[]=['mois'=>$month,'ecritures'=>$data['entries']??0,'depenses'=>$data['all']??null,
                'parkingAvant'=>$data['before']??null,'partGarages'=>$data['garages']??null,
                'parkingNet'=>$data['net']??null,'electriciteResidence'=>$data['residence']??null];
        }
        return $rows;
    }

    private static function coverage(array $records): array {
        $versions=[];
        foreach ($records['document']??[] as $r) {
            $d=$r['data'];
            if (!empty($d['file']) && !in_array($d['file'],$d['restrictedFiles']??[],true)) $versions[$r['id']]=$d['file'];
        }
        $groups=array_fill_keys(['budget','charges','travaux','provisions'],['total'=>0,'avecPage'=>0,'sansPage'=>0]);
        foreach (['budget','expense'] as $kind) {
            foreach ($records[$kind]??[] as $r) {
                $d=$r['data'];
                $group=match(true) {
                    $kind==='budget'=>'budget',
                    ($d['type']??'')==='Provision'=>'provisions',
                    !empty($d['work'])=>'travaux',
                    default=>'charges',
                };
                $groups[$group]['total']++;
                $linked=false;
                foreach ($d['references']??[] as $ref) {
                    if (isset($versions[$ref['document']]) && $versions[$ref['document']]===($ref['file']??null)
                        && is_int($ref['page']??null) && $ref['page']>0) {$linked=true;break;}
                }
                $groups[$group][$linked?'avecPage':'sansPage']++;
            }
        }
        return ['pdfNonSignales'=>count($versions),'lignes'=>$groups,'limite'=>I18n::t('Le lien à une page ne confirme pas le contenu du justificatif.')];
    }
}
