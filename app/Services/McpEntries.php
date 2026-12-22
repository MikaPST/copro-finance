<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un lot de nouvelles écritures, une version de PDF et une seule transaction. */
final class McpEntries {
    public static function amount(mixed $value,bool $credit=false): int {
        ensure(is_int($value) && abs($value)<=999999999999 && ($credit?$value<0:$value>=0),
            'Montant en centimes attendu, négatif uniquement pour un avoir.');
        return $value;
    }

    public static function checkDate(array $exercise,string $date): void {
        if ($exercise['start']) ensure($date>=$exercise['start'] && $date<=$exercise['end'],'Date hors exercice.');
    }

    public static function prepare(Store $s,array $ctx,string $year,string $kind,array $args,bool $preview=false): array {
        $rows=$args['lignes']??null;
        ensure(!array_diff(array_keys($args),['exercice','requete','document','lignes']) && is_array($rows)
            && array_is_list($rows) && count($rows)>0 && count($rows)<=25,'Un lot comprend de 1 à 25 lignes.');
        $source=McpDocuments::source($s,$ctx,$year,$args['document']??null);
        $exercise=$s->year($year);
        $budget=$kind==='budget';
        $keys=$budget?['version']:['type','fournisseur','reference','compte'];
        $lines=$seen=[];
        foreach ($rows as $item) {
            ensure($item instanceof \stdClass || is_array($item),'Ligne incorrecte.');
            $row=(array)$item;
            ensure(!array_diff(array_keys($row),['page','poste','date','montantCentimes',...$keys]),'Champ de ligne non pris en charge.');
            $data=McpDocuments::link($source,$row['page']??null);
            $date=dateISO(plain($row['date']??null,10));
            self::checkDate($exercise,$date);
            $data+=['category'=>trim(plain($row['poste']??null,500)),'date'=>$date,'share'=>false,
                'source'=>'Assistant MCP · PDF p. '.$row['page'],
                'amount'=>self::amount($row['montantCentimes']??null,($row['type']??null)==='Avoir')];
            if ($budget) $data['version']=plain($row['version']??null,16);
            else {
                ensure(in_array($row['type']??null,['Facture','Avoir'],true),'Facture ou avoir attendu.');
                $data+=['type'=>$row['type'],'supplier'=>trim(plain($row['fournisseur']??null,500)),
                    'reference'=>trim(plain($row['reference']??null,500))];
                if (array_key_exists('compte',$row)) $data['accountCode']=plain($row['compte'],8);
            }
            $data=Records::validate($s,$year,$kind,$data,true);
            $key=Records::uniqueKey($kind,$data);
            ensure($preview || !isset($seen[$key]),'Le lot comporte un doublon.',409);
            $seen[$key]=true;
            $lines[]=$data;
        }
        $title=($budget?'Budget':'Dépenses').' · '.count($lines).' ligne'.(count($lines)>1?'s':'');
        return compact('title','lines');
    }
}
