<?php
declare(strict_types=1);
namespace CoproFinance;

/** Report d’actions entre exercices. L’API ouvre la transaction avant cet appel. */
final class ActionCarry {
    private const COPY=['title','owner','priority','status','description','labels','checklist','pinned'];

    private static function destinations(Portal $portal,array $source): array {
        $end=$source['end']??null;
        ensure(is_string($end) && $end!=='','Précisez la date de clôture de cet exercice avant le report.');
        $first=(new \DateTimeImmutable(dateISO($end)))->modify('+1 day');
        $start=$first->format('Y-m-d');
        $last=$first->modify('+1 year -1 day')->format('Y-m-d');
        $id=substr($start,0,4).'-'.substr($last,0,4);
        $options=[];
        $available=true;
        foreach ($portal->years() as $year) {
            if ($year['id']===$id || ($year['start'] && $year['end'] && $year['start']<=$last && $year['end']>=$start)) {
                $available=false;
            }
            if ($year['state']!=='Brouillon' || !$year['start'] || $year['start']<=$end || $year['end']<=$year['start']) continue;
            $options[$year['id']]=array_intersect_key($year,array_flip(['id','start','end','rev']))+['create'=>false];
        }
        if ($available) {
            // Une suppression suivie d’une recréation ne doit pas valider un ancien aperçu.
            $lastDeleted=$portal->s->one("SELECT max(rev) rev FROM audit WHERE exercise=? AND action='suppression' AND target='exercice'",[$id]);
            $options[$id]=['id'=>$id,'start'=>$start,'end'=>$last,'create'=>true,'rev'=>(int)($lastDeleted['rev']??0)];
        }
        uasort($options,static fn($a,$b)=>strcmp($a['start'],$b['start']));
        return $options;
    }

    private static function due(string $date,array $source,array $target): string {
        $years=max(1,(int)substr($target['end'],0,4)-(int)substr($source['end'],0,4));
        $next=(new \DateTimeImmutable(dateISO($date)))->modify("+$years years");
        if (substr($date,5)==='02-29' && $next->format('m-d')==='03-01') $next=$next->modify('-1 day');
        return max($target['start'],min($target['end'],$next->format('Y-m-d')));
    }

    /** La même action peut revenir plusieurs années de suite, même après renommage. */
    private static function origin(string $year,string $id,array $data): string {
        return $data['carryOrigin']??hash('sha256',$year.':'.$id);
    }

    public static function apply(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        Modules::check($s,'action');
        $source=$s->year($year);
        ensure(($p['source']??null)===$year && ($p['sourceRev']??null)===$source['rev'],
            'L’exercice de départ a changé. Actualisez le tableau avant de reprendre le report.',409);
        $confirm=($p['confirm']??null)===true;
        $destinations=self::destinations($portal,$source);
        if (!$confirm && !$destinations) return ['destinations'=>[],'items'=>[]];
        $choice=$p['destination']??($confirm?null:array_key_first($destinations));
        ensure(is_string($choice) && isset($destinations[$choice]),'Le brouillon choisi n’est plus disponible. Rouvrez le report.',409);
        $target=$destinations[$choice];
        if ($confirm) {
            ensure(($p['destinationRev']??null)===$target['rev'] && ($p['create']??null)===$target['create'],
                'La destination a changé. Rouvrez le report pour vérifier le brouillon.',409);
        }
        $existing=[];
        if (!$target['create']) {
            foreach ($s->all("SELECT id,data,deleted FROM records WHERE exercise=? AND kind='action'",[$choice]) as $item) {
                $origin=self::origin($choice,$item['id'],decode($item['data']));
                $existing[$origin]=$item['deleted']?'Corbeille du brouillon':'Déjà reportée';
            }
        }
        $actions=[];
        foreach ($s->all("SELECT id,data,rev FROM records WHERE exercise=? AND kind='action' AND deleted=0 ORDER BY id",[$year]) as $item) {
            $d=decode($item['data']);
            $origin=self::origin($year,$item['id'],$d);
            $data=array_intersect_key($d,array_flip(self::COPY));
            $actions[$item['id']]=['id'=>$item['id'],'rev'=>$item['rev'],'data'=>$data,'origin'=>$origin,
                'due'=>$d['due']??'','suggested'=>isset($d['due'])?self::due($d['due'],$source,$target):'','duplicate'=>$existing[$origin]??null];
        }
        if (!$confirm) {
            $rows=array_values($actions);
            foreach ($rows as &$row) unset($row['origin']);
            unset($row);
            usort($rows,static fn($a,$b)=>[$a['data']['status']==='Terminé',$a['due'],$a['id']]<=>
                [$b['data']['status']==='Terminé',$b['due'],$b['id']]);
            return ['destinations'=>array_values($destinations),'target'=>$target,'items'=>$rows];
        }
        $items=$p['items']??null;
        ensure(is_array($items) && array_is_list($items) && $items,'Sélectionnez au moins une action.');
        $copies=[];
        foreach ($items as $selection) {
            $id=plain($selection['id']??null,64);
            $item=$actions[$id]??null;
            ensure($item && $item['rev']===($selection['rev']??null),'Une action a changé. Rouvrez le report.',409);
            ensure(!$item['duplicate'] && !isset($copies[$item['origin']]),'Une action de cette sélection est déjà reportée ou figure deux fois.',409);
            $data=$item['data'];
            if ($item['due']!=='' || ($selection['due']??'')!=='') {
                $due=dateISO($selection['due']??null);
                ensure($due>=$target['start'] && $due<=$target['end'],'Chaque échéance doit être comprise dans le nouvel exercice.');
                $data['due']=$due;
            }
            $copies[$item['origin']]=$data;
        }
        if ($target['create']) {
            $portal->create(['id'=>$choice,'title'=>'Exercice '.$choice,'start'=>$target['start'],'end'=>$target['end']]);
        }
        ActionLabels::carry($s,$year,$choice,$copies);
        foreach ($copies as $origin=>$data) {
            Records::save($portal,$choice,['kind'=>'action','rev'=>0,'data'=>$data],carryOrigin:$origin);
        }
        $rev=$s->year($choice)['rev'];
        $s->audit($choice,$portal->user,'report des actions',$year,$rev);
        return ['id'=>$choice,'rev'=>$rev,'created'=>$target['create'],'count'=>count($copies)];
    }
}
