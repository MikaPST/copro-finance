<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un lot de nouvelles écritures, une version de PDF et une seule transaction. */
final class McpEntries {
    public const EXPENSE_TYPES=['Facture','Avoir','Provision','Régularisation'];
    public const NATURES=['Charge','Charge estimée','Estimation créditrice','Régularisation créditrice','Ventilation interne'];

    public static function amount(mixed $value,bool $credit=false): int {
        ensure(is_int($value) && abs($value)<=999999999999 && ($credit?$value<0:$value>=0),
            'Vérifiez le montant en centimes et le signe de cette écriture.');
        return $value;
    }

    public static function checkDate(array $exercise,string $date): void {
        if ($exercise['start']) ensure($date>=$exercise['start'] && $date<=$exercise['end'],'Date hors exercice.');
    }

    // Un appel de fonds ne contribue pas au réalisé. Une estimation de charge du relevé y contribue.
    private static function expense(array $row,string $category,?string $work): array {
        $type=$row['type']??null;
        ensure(in_array($type,self::EXPENSE_TYPES,true),'Type de dépense inconnu.');
        $regular=$type==='Régularisation';
        $nature=$row['nature']??null;
        ensure($regular ? in_array($nature,self::NATURES,true) : !array_key_exists('nature',$row),
            'Indiquez le traitement comptable uniquement pour une régularisation.');
        $transfer=$nature==='Ventilation interne';
        ensure($transfer===array_key_exists('groupeTransfert',$row),'Précisez le groupe uniquement pour une ventilation interne.');
        $amount=$row['montantCentimes']??null;
        $credit=$type==='Avoir' || in_array($nature,['Estimation créditrice','Régularisation créditrice'],true)
            || ($transfer && is_int($amount) && $amount<0);
        $data=['amount'=>self::amount($amount,$credit),'type'=>$type,'supplier'=>trim(plain($row['fournisseur']??null,500)),
            'reference'=>trim(plain($row['reference']??null,500))];
        if (array_key_exists('compte',$row)) $data['accountCode']=plain($row['compte'],8);
        if ($regular || $type==='Provision') {
            ensure($amount!==0 && preg_match('/^[0-9]{8}$/D',$data['accountCode']??'')===1,
                'Une provision ou régularisation exige un compte à huit chiffres et un montant non nul.');
        }
        if ($work!==null) {
            ensure(in_array($type,['Facture','Avoir'],true) && $amount!==0,
                'Seules les factures et les avoirs de travaux de montant non nul sont acceptés.');
            ensure(preg_match('/^(671[0-9]{5})(?=\s|·|$)/u',$category,$post)===1 && ($data['accountCode']??null)===$post[1],
                'Le poste et le compte doivent indiquer le même compte de travaux à huit chiffres commençant par 671.');
            $data['work']=$work;
        } else ensure(!str_starts_with($data['accountCode']??'','671'),
            'Les travaux hors budget courant ne sont pas des charges courantes.');
        if ($regular) $data['nature']=$nature;
        if ($transfer) {
            $group=trim(plain($row['groupeTransfert'],80));
            ensure($group!=='' && !preg_match('/[\x00-\x1f\x7f]/',$group),'Groupe de transfert incorrect.');
            $data['transferGroup']=$group;
        }
        return $data;
    }

    /** Les deux mouvements sont indissociables, même si leurs pages sont différentes. */
    private static function balance(array &$lines): void {
        $pairs=[];
        foreach ($lines as $i=>$entry) {
            if (isset($entry['transferGroup'])) $pairs[$entry['transferGroup']][]=$i;
        }
        foreach ($pairs as $indices) {
            ensure(count($indices)===2,'Une ventilation interne doit réunir exactement deux lignes dans le même lot.');
            [$i,$j]=$indices;
            $a=$lines[$i]; $b=$lines[$j];
            ensure($a['date']===$b['date'] && $a['accountCode']!==$b['accountCode'] && $a['amount']===-$b['amount'],
                'La ventilation exige la même date, deux comptes distincts et des montants opposés.');
            [$from,$to]=$a['amount']<0?[$i,$j]:[$j,$i];
            if ($lines[$from]['accountCode']==='60201500' && $lines[$to]['accountCode']==='60203000') {
                $lines[$from]['garageShare']=true;
            }
        }
    }

    public static function impact(array $lines): array {
        $provisions=$transfers=$charges=0;
        $works=null;
        foreach ($lines as $entry) {
            if ($entry['type']==='Provision') $provisions+=$entry['amount'];
            elseif (!empty($entry['work'])) $works=($works??0)+$entry['amount'];
            else $charges+=$entry['amount'];
            if (isset($entry['transferGroup'])) ++$transfers;
        }
        return ['impactChargesCentimes'=>$charges,'provisionsCentimes'=>$provisions,'pairesTransfert'=>intdiv($transfers,2)]
            +($works===null?[]:['impactTravauxCentimes'=>$works]);
    }

    public static function prepare(Store $s,array $ctx,string $year,string $kind,array $args,bool $preview=false,?string $work=null): array {
        $rows=$args['lignes']??null;
        ensure(!array_diff(array_keys($args),['exercice','requete','document','lignes']) && is_array($rows)
            && array_is_list($rows) && count($rows)>0 && count($rows)<=25,'Un lot comprend de 1 à 25 lignes.');
        $source=McpDocuments::source($s,$ctx,$year,$args['document']??null);
        $exercise=$s->year($year);
        $budget=$kind==='budget';
        $keys=$budget?['version']:['type','fournisseur','reference','compte'];
        if (!$budget && $work===null) $keys=[...$keys,'nature','groupeTransfert'];
        $lines=$seen=[];
        foreach ($rows as $item) {
            ensure($item instanceof \stdClass || is_array($item),'Ligne incorrecte.');
            $row=(array)$item;
            ensure(!array_diff(array_keys($row),['page','poste','date','montantCentimes',...$keys]),'Champ de ligne non pris en charge.');
            $data=McpDocuments::link($source,$row['page']??null);
            $date=dateISO(plain($row['date']??null,10));
            self::checkDate($exercise,$date);
            $data+=['category'=>trim(plain($row['poste']??null,500)),'date'=>$date,'share'=>false,
                'source'=>'Assistant MCP · PDF p. '.$row['page']];
            if ($work===null) ensure(!preg_match('/^\s*671/u',$data['category']),
                'Les travaux ne font partie ni du budget ni des charges courantes.');
            if ($budget) $data+=['amount'=>self::amount($row['montantCentimes']??null),'version'=>plain($row['version']??null,16)];
            else $data+=self::expense($row,$data['category'],$work);
            $data=Records::validate($s,$year,$kind,$data,true);
            $key=Records::uniqueKey($kind,$data);
            ensure($preview || !isset($seen[$key]),'Le lot comporte un doublon.',409);
            $seen[$key]=true;
            $lines[]=$data;
        }
        if (!$budget) self::balance($lines);
        $title=($budget?'Budget':'Dépenses').' · '.count($lines).' ligne'.(count($lines)>1?'s':'');
        return compact('title','lines');
    }
}
