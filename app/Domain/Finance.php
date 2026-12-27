<?php
declare(strict_types=1);
namespace CoproFinance;

final class Finance {
    public const VERSIONS=['Initial','Réalisé','Révisé','Proposé','Voté'];
    /** Les exercices visibles arrivent du plus récent au plus ancien. */
    public static function activePeriod(array $years,string $today): string {
        foreach ($years as $period) {
            if (!empty($period['start']) && !empty($period['end']) && $period['start']<=$today && $period['end']>=$today) {
                return $period['id'];
            }
        }
        return $years[0]['id']??'';
    }
    public static function referenceIndex(array $budgets): ?int {
        // Une seule version pour l'exercice entier. Zéro est un montant renseigné.
        foreach ([2,4,0] as $i) if (isset($budgets[$i])) return $i;
        return null;
    }
    public static function cents(mixed $value): int {
        ensure(is_string($value)||is_int($value)||is_float($value),'Montant attendu en euros');
        $value=str_replace(["\u{202f}","\u{a0}",' ',','],['','','','.'],trim((string)$value));
        ensure((bool)preg_match('/^([+-]?)(\d{1,10})(?:\.(\d{1,2}))?$/D',$value,$m),'Montant invalide, deux décimales maximum');
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
    }
    public static function variance(?int $actual,?int $budget): array {
        $delta=($actual===null||$budget===null)?null:$actual-$budget;
        $percent=($delta===null||!$budget)?null:number_format($delta/$budget*100,2,',','');
        return compact('delta','percent');
    }
    // Pour chaque rapprochement, version réellement saisie puis colonne supplémentaire justifiée.
    private const LINKS=[
        'initialVote'=>[0,4], 'revisionVote'=>[2,4], 'revisionProposal'=>[2,3],
        'voteInitial'=>[4,0], 'voteProposal'=>[4,3],
        'proposalVote'=>[3,4], 'proposalInitial'=>[3,0],
    ];

    public static function initialDigest(array $records): string {
        return self::budgetDigest($records,0);
    }

    /** L'attestation est liée à une ventilation précise, indépendante du tri. */
    public static function budgetDigest(array $records,int $index): string {
        ensure(in_array($index,[0,2,3,4],true),'Version source non prise en charge');
        $rows=[];
        foreach ($records['budget']??[] as $r) {
            $d=$r['data'];
            if ($d['version']===self::VERSIONS[$index]) $rows[]=[$d['category'],$d['amount']];
        }
        sort($rows);
        return hash('sha256',encode($index===0?$rows:[$index,$rows]));
    }

    /** Ne retenir que les constats étayés par les versions accessibles des PDF. */
    public static function evidence(array $initial,array $records): array {
        $facts=$initial['evidence']??[];
        if (!$facts || !is_array($facts)) return [];
        $visible=$result=[];
        foreach ($records['document']??[] as $r) $visible[$r['id']]=$r['data']['file']??null;
        $versions=array_map(static fn($r)=>$r['data']['version'],$records['budget']??[]);
        $targets=[];
        foreach ([...array_keys(self::LINKS),'noRevision','proposalOptions','noWorks','accountsApproval','originalBudget'] as $name) {
            $refs=$facts[$name]['references']??null;
            if (!is_array($refs) || !$refs) continue;
            $proof=[];
            foreach ($refs as $ref) {
                if (!is_string($ref['document']??null) || !is_string($ref['file']??null)
                    || ($visible[$ref['document']]??null)!==$ref['file']
                    || !is_int($ref['page']??null) || $ref['page']<1) continue 2;
                $proof[]=array_intersect_key($ref,['document'=>1,'file'=>1,'page'=>1]);
            }
            if (isset(self::LINKS[$name])) {
                [$from,$to]=self::LINKS[$name];
                if (!in_array(self::VERSIONS[$from],$versions,true) || in_array(self::VERSIONS[$to],$versions,true)
                    || isset($initial['budgets'][$to]) || isset($targets[$to])) continue;
                $digest=self::budgetDigest($records,$from);
                if (($facts[$name]['digest']??null)!==$digest) continue;
                $targets[$to]=true;
                $result[$name]['digest']=$digest;
            }
            if ($name==='originalBudget') {
                $amount=$facts[$name]['amount']??null;
                if (!is_int($amount)||$amount<=0||$amount>999999999999||isset($targets[0])||isset($initial['budgets'][0])
                    ||in_array('Initial',$versions,true)||!in_array('Révisé',$versions,true)) continue;
                $result[$name]['amount']=$amount;
            }
            if ($name==='noRevision' && (in_array('Révisé',$versions,true) || isset($initial['budgets'][2]))) continue;
            if ($name==='proposalOptions' && (in_array('Proposé',$versions,true) || isset($initial['budgets'][3]) || isset($targets[3]))) continue;
            if ($name==='noWorks' && (!empty($records['work']) || array_filter($records['expense']??[],static fn($r)=>!empty($r['data']['work'])))) continue;
            $result[$name]['references']=$proof;
        }
        return $result;
    }

    public static function power(array $d): ?string {
        $code=$d['accountCode']??'';
        if ($code!=='') return $code==='60201500'?'parking':(str_starts_with($code,'602')?'residence':null);
        $name=trim($d['category']);
        if (preg_match('/^électricité (du )?parking$/iu',$name)) return 'parking';
        return preg_match('/^(602[\s·-]|électricité$)/iu',$name)?'residence':null;
    }

    public static function workBudget(array $work): ?int {
        return in_array($work['status']??null,['Voté','En cours','Terminé'],true)?($work['amount']??null):null;
    }

    /** Séries de la publication et du bilan. Un mois absent est distinct d'un solde nul. */
    public static function activity(array $records): array {
        $months=$counts=[];
        $entries=$workEntries=$workCount=0;
        $workBudget=null;
        foreach ($records['work']??[] as $r) {
            $amount=self::workBudget($r['data']);
            if ($amount===null) continue;
            $workCount++;
            $workBudget=($workBudget??0)+$amount;
        }
        foreach ($records['expense']??[] as $r) {
            $d=$r['data'];
            if ($d['type']==='Provision') continue;
            if (!empty($d['work'])) {
                $workEntries++;
                continue;
            }
            $entries++;
            $counts[$d['category']]=($counts[$d['category']]??0)+1;
            $month=substr($d['date']??'',0,7);
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month)) $month='sans date';
            $months[$month]['entries']=($months[$month]['entries']??0)+1;
            $keys=['all'];
            $power=self::power($d);
            if ($power) $keys[]='residence';
            if ($power==='parking') {
                $keys[]='net';
                $keys[]=empty($d['garageShare'])?'before':'garages';
            }
            foreach ($keys as $key) $months[$month][$key]=($months[$month][$key]??0)+$d['amount'];
        }
        ksort($months);
        return compact('entries','workEntries','workBudget','workCount','months','counts');
    }

    public static function totals(array $view): array {
        $initial=$view['initial'];
        $budgets=array_map(fn($v)=>$v===null?null:self::cents($v),$initial['budgets']);
        $records=$view['records'];
        $evidence=self::evidence($initial,$records);
        if (($view['exercise']['actual_status']??null)!=='Approuvé') unset($evidence['accountsApproval']);
        $budgets[4]=null;
        $categories=$suppliers=$projects=$lines=$versions=[];
        $works=$real=null;
        foreach ($records['budget']??[] as $r) {
            $d=$r['data'];
            $i=array_search($d['version'],self::VERSIONS,true);
            ensure($i!==false && $i!==1,'Version budgétaire inconnue');
            if (!isset($versions[$i])) {$versions[$i]=true;$budgets[$i]=0;}
            $budgets[$i]+=$d['amount'];
            $lines[$d['category']][$i]=$d['amount'];
        }
        // Réutiliser uniquement les lignes réellement saisies. Aucun enchaînement entre preuves.
        $aliases=[];
        foreach (self::LINKS as $name=>[$from,$to]) {
            if (!isset($evidence[$name])) continue;
            $aliases[$to]=$from;
            $budgets[$to]=$budgets[$from];
            foreach ($lines as $category=>$line) if (isset($line[$from])) $lines[$category][$to]=$line[$from];
        }
        // Une résolution peut fixer un total sans donner de ventilation par poste.
        if (isset($evidence['originalBudget'])) $budgets[0]??=$evidence['originalBudget']['amount'];
        foreach ($initial['budgetRows']??[] as $row) {
            $lines[$row[0]]??=[];
            foreach ([1=>0,2=>2,3=>3] as $col=>$i) {
                if (!isset($versions[$i]) && !isset($aliases[$i]) && is_numeric($row[$col]??null)) $lines[$row[0]][$i]=self::cents($row[$col]);
            }
        }
        foreach ($records['expense']??[] as $r) {
            $d=$r['data'];
            if ($d['type']==='Provision') continue;
            $n=$d['amount'];
            if (!empty($d['work'])) {
                $works=($works??0)+$n;
                $projects[$d['work']]=($projects[$d['work']]??0)+$n;
                continue;
            }
            $real=($real??0)+$n;
            $categories[$d['category']]=($categories[$d['category']]??0)+$n;
            $suppliers[$d['supplier']]=($suppliers[$d['supplier']]??0)+$n;
        }
        // Les fiches diffusées individuellement ne sont qu'un sous-ensemble du réalisé.
        // Les sommes figées lors de la publication les incluent déjà.
        if (isset($view['financialSummary'])) {
            $summary=$view['financialSummary'];
            foreach ($summary['evidence'] as $name=>$_) {
                $summary['evidence'][$name]=['references'=>$evidence[$name]['references']??[]];
            }
            return $summary+compact('projects','suppliers');
        }
        if ($real!==null) $budgets[1]=$real;
        foreach ($categories as $name=>$value) $lines[$name][1]=$value;
        $referenceIndex=self::referenceIndex($budgets);
        $referenceVersion=$referenceIndex===null?null:self::VERSIONS[$referenceIndex];
        $referenceAmount=$referenceIndex===null?null:$budgets[$referenceIndex];
        $byCategory=[];
        foreach ($lines as $name=>$line) {
            $target=$referenceIndex===null?null:($line[$referenceIndex]??null);
            $byCategory[]=['category'=>(string)$name,'values'=>array_replace([null,null,null,null,null],$line)]+self::variance($line[1]??null,$target);
        }
        $origin='Réalisé '.($real===null?'issu de la synthèse initiale si disponible':'calculé sur les seules écritures visibles, hors provisions et travaux');
        if ($versions) $origin.='. Versions recalculées sur les lignes visibles uniquement : '.implode(', ',array_intersect_key([0=>'initiale',2=>'révisée',3=>'proposée',4=>'votée'],$versions));
        if (isset($evidence['initialVote'])) $origin.='. Le budget initial a été voté en assemblée. Les deux colonnes reprennent les mêmes montants.';
        if (isset($evidence['revisionVote'])) $origin.='. Le dernier vote adopte le budget révisé. Le montant initial reste visible pour calculer la révision.';
        if (isset($evidence['voteInitial'])) $origin.='. Le premier vote fixe le budget initial de cet exercice.';
        if (isset($evidence['originalBudget'])) $origin.='. Le premier vote justifie uniquement le total du budget initial.';
        if (isset($evidence['proposalVote'])) $origin.='. Le procès-verbal confirme l’adoption du projet sans modification.';
        if (isset($aliases[3])) $origin.='. La proposition a été adoptée sans changement de montant.';
        return compact('budgets','works','projects','categories','suppliers','byCategory','origin','evidence','aliases',
            'referenceIndex','referenceVersion','referenceAmount')+self::variance($budgets[1],$referenceAmount);
    }
}
