<?php
declare(strict_types=1);
namespace CoproFinance;

/** Contrôles en lecture. Les textes et les identifiants internes des fiches restent dans le portail. */
final class McpChecks {
    private const SIZE=25;

    public static function explain(Store $s,array $ctx,string $year,array $expenses,string $category,int $page): array {
        $files=$months=$details=[];
        $granted=!empty($ctx['detail']) && in_array($year,array_column($ctx['documents'],'exercise'),true);
        if ($granted) {
            foreach (McpDocuments::available($s,$ctx['documents']) as $row) {
                if ($row['exercise']===$year) $files[$row['file']]=$row;
            }
        }
        $total=0;
        foreach ($expenses as $item) {
            $d=$item['data'];
            if ($d['category']!==$category || !empty($d['work']) || $d['type']==='Provision') continue;
            ++$total;
            $month=substr($d['date']??'',0,7);
            if (!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D',$month)) $month='sans date';
            $months[$month]??=['mois'=>$month,'depenses'=>0,'ecritures'=>0];
            $months[$month]['depenses']+=$d['amount'];
            $months[$month]['ecritures']++;
            $refs=[];
            foreach ($d['references']??[] as $ref) {
                $row=$files[$ref['file']??'']??null;
                if (!$row || $row['id']!==($ref['document']??null) || !is_int($ref['page']??null) || $ref['page']<1) continue;
                $refs[$row['file'].':'.$ref['page']]=['document'=>McpDocuments::code($ctx,$row),'version'=>$row['version'],'page'=>$ref['page']];
            }
            if ($refs) $details[]=['date'=>$d['date'],'type'=>$d['type'],'montant'=>$d['amount'],'sources'=>array_values($refs)];
        }
        ksort($months);
        $out=['mois'=>array_values($months),'detailAutorise'=>(bool)$granted];
        if (!$granted) {
            ensure($page===1,'Le détail par ligne n’est pas autorisé.',403);
            return $out+['limite'=>I18n::t('Rapprochement par mois. Le détail nécessite un accord spécifique et les PDF du poste.')];
        }
        usort($details,fn($a,$b)=>abs($b['montant'])<=>abs($a['montant']) ?: strcmp($b['date'],$a['date']));
        $pages=max(1,(int)ceil(count($details)/self::SIZE));
        ensure($page<=$pages,'Page de résultats indisponible.');
        return $out+['page'=>$page,'pages'=>$pages,'lignesDetaillees'=>count($details),'lignesNonDetaillees'=>$total-count($details),
            'lignes'=>array_slice($details,($page-1)*self::SIZE,self::SIZE),
            'limite'=>I18n::t('Seules les écritures liées à une page des PDF autorisés sont détaillées. Un montant important ne prouve pas une anomalie. Vérifier la pièce.')];
    }

    public static function availableTransfers(Store $s,string $year,array $lines): void {
        $groups=array_fill_keys(array_column($lines,'transferGroup'),true);
        foreach ($s->all("SELECT data FROM records WHERE exercise=? AND kind='expense' AND deleted=0",[$year]) as $record) {
            $group=decode($record['data'])['transferGroup']??null;
            ensure($group===null || !isset($groups[$group]),'Ce groupe de transfert existe déjà dans l’exercice.',409);
        }
    }

    /** Les doublons certains utilisent les mêmes critères que la saisie manuelle. */
    public static function compare(Store $s,array $ctx,string $year,string $kind,array $data): array {
        $known=$similar=$seen=$blocked=$review=$pending=$waiting=$groups=$pendingGroups=[];
        $lines=$data['lines']??[$data];
        $import=$kind==='action' && isset($data['lines']);
        $keyOf=static fn(array $entry)=>$import
            ? trim(preg_replace('/\s+/u',' ',mb_strtolower($entry['title'])))
            : Records::uniqueKey($kind,$entry);
        if ($import || (McpDrafts::modes($ctx)[$kind]??null)==='propose') {
            // Une ligne peut déjà être proposée dans un lot différent, même si les deux empreintes diffèrent.
            foreach ($s->all("SELECT payload FROM mcp_draft_requests WHERE admin=? AND exercise=? AND kind=? AND state='pending'",
                [$ctx['user']->id,$year,$kind]) as $row) {
                $proposal=decode($row['payload']);
                foreach ($proposal['lines']??[$proposal] as $entry) {
                    $key=$keyOf($entry);
                    if ($key!==null) $pending[$key]=true;
                    if (isset($entry['transferGroup'])) $pendingGroups[$entry['transferGroup']]=true;
                    $similar[self::similarity($kind,$entry)]=true;
                }
            }
        }
        // Une autre personne ne peut être rapprochée que sur le même justificatif autorisé et contrôlé par McpEntries.
        $source=$kind==='expense' && !empty($ctx['detail']) ? $lines[0]['references'][0] : null;
        foreach ($s->all('SELECT author,data FROM records WHERE exercise=? AND kind=? AND deleted=0',[$year,$kind]) as $record) {
            // Une simulation ne doit pas permettre de deviner les titres des autres membres.
            if ($import && (int)$record['author']!==$ctx['user']->id) continue;
            $d=decode($record['data']);
            $key=$keyOf($d);
            if ($key!==null) $known[$key]=true;
            if (isset($d['transferGroup'])) $groups[$d['transferGroup']]=true;
            $visible=(int)$record['author']===$ctx['user']->id;
            if (!$visible && $source && empty($d['work']) && $d['type']!=='Provision') {
                foreach ($d['references']??[] as $ref) {
                    if (($ref['file']??null)===$source['file'] && ($ref['document']??null)===$source['document']
                        && is_int($ref['page']??null) && $ref['page']>0) { $visible=true; break; }
                }
            }
            if ($visible) $similar[self::similarity($kind,$d)]=true;
        }
        foreach ($lines as $i=>$entry) {
            $key=$keyOf($entry);
            $near=self::similarity($kind,$entry);
            $group=$entry['transferGroup']??null;
            if (($key!==null && isset($pending[$key])) || ($group!==null && isset($pendingGroups[$group]))) {
                $waiting[]=$i+1;
                $blocked[]=$i+1;
            } elseif (($key!==null && (isset($known[$key]) || isset($seen[$key]))) || ($group!==null && isset($groups[$group]))) $blocked[]=$i+1;
            elseif (isset($similar[$near])) $review[]=$i+1;
            if ($key!==null) $seen[$key]=true;
            $similar[$near]=true;
        }
        $amounts=array_column($lines,'amount');
        return ['nombre'=>count($lines),'totalCentimes'=>$amounts?array_sum($amounts):null,
            'doublonsBloquants'=>$blocked,'lignesDejaProposees'=>$waiting,'ressemblancesAVerifier'=>$review]
            +($import?['parStatut'=>array_count_values(array_column($lines,'status'))]:[])
            +($kind==='expense'?McpEntries::impact($lines):[]);
    }

    private static function similarity(string $kind,array $d): string {
        $fields=match($kind) {
            'expense'=>['supplier','date','amount'],
            'budget'=>['category','version'],
            'contract'=>['supplier','start','end'],
            'saving'=>['title','period'],
            default=>['title']
        };
        return encode(array_map(fn($key)=>mb_strtolower(trim((string)($d[$key]??''))),$fields));
    }
}
