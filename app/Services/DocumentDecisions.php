<?php
declare(strict_types=1);
namespace CoproFinance;

/** Relecture de pièces déjà classées. Toutes les corrections cochées forment une seule transaction. */
final class DocumentDecisions {
    public static function apply(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $s=$portal->s;
        $e=$s->year($year);
        ensure($e['state']==='Brouillon','Les corrections sont réservées aux brouillons.',403);
        ensure(($p['destination']??null)===$year && ($p['rev']??null)===$e['rev'],'Relancez la vérification de cet exercice.',409);
        $items=$p['changes']??null;
        ensure(($p['confirmed']??false)===true && is_array($items) && array_is_list($items) && count($items)>=1 && count($items)<=24,
            'Confirmez entre une et 24 corrections.');
        $seen=[];
        $batch=identifier();
        foreach ($items as $item) {
            $kind=$item['kind']??null;
            ensure(in_array($kind,['initial','approval','date','work'],true),'Correction inconnue.');
            if ($kind==='approval') $portal->user->administrator();
            $id=plain($item['id']??null,64);
            $key=$kind==='date'?'date:'.$id:$kind;
            ensure(!isset($seen[$key]),'Plusieurs corrections pour la même décision.');
            $seen[$key]=true;
            $from=plain($item['sourceYear']??null,9);
            $source=$portal->view($from);
            $period=$source['exercise'];
            ensure($period['state']!=='Archivé','Exercice source archivé.',403);
            if ($from!==$year) {
                ensure(($kind==='initial' && $period['end']<$e['start']) || ($kind==='approval' && $period['start']>$e['end']),
                    'La pièce ne correspond pas à cet exercice.');
                $neighbour=$kind==='initial'
                    ? $s->one("SELECT id FROM exercises WHERE end<? AND state<>'Archivé' ORDER BY end DESC LIMIT 1",[$e['start']])
                    : $s->one("SELECT id FROM exercises WHERE start>? AND state<>'Archivé' ORDER BY start LIMIT 1",[$e['end']]);
                ensure(($neighbour['id']??null)===$from,'Les exercices ne se suivent pas.',409);
            }
            $row=array_column($source['records']['document']??[],null,'id')[$id]??null;
            $d=$row['data']??[];
            $file=plain($item['file']??null,64);
            ensure(($d['file']??null)===$file && !DocumentLibrary::isRestricted($s,$from,$file),'Cette version est indisponible.',409);
            $path=Vault::resolve($s,$from,$source,$id,$file);
            $hash=hash_file('sha256',$path);
            ensure(($item['hash']??null)===$hash,'La pièce a changé.',409);
            $date=dateISO($item['date']??null);
            if ($kind==='date') {
                ensure(in_array($d['category'],['Relevé de dépenses','Budget'],true) && ($item['before']??null)===($d['date']??''),
                    'Date ou catégorie modifiée.',409);
                $d['date']=$date;
                Records::save($portal,$year,['kind'=>'document','id'=>$id,'rev'=>$row['rev'],'data'=>$d],null,$batch);
                continue;
            }
            $pages=$item['pages']??null;
            ensure($d['category']==='Réunion' && is_int($pages) && $pages>0 && $pages<=100000 &&
                (!isset($d['originalPages'])||count($d['originalPages'])===$pages),'Vérifiez le procès-verbal et ses pages.');
            $meeting=self::linkedMeeting($source,$id,$file,$date);
            ensure($meeting!==null,'Reliez ce PV à la réunion datée correspondante.',409);
            if ($kind==='work') {
                self::confirmWork($portal,$year,$source,$item,compact('id','file'),$pages,$batch);
                continue;
            }
            ensure(($item['start']??null)===$e['start'] && ($item['end']??null)===$e['end'],'Période du vote différente.');
            $page=$item['page']??null;
            $result=$item['decisionPage']??null;
            ensure(is_int($page)&&$page>0&&in_array($result,[$page,$page+1],true)&&$result<=$pages,'Vérifiez les pages du vote.');
            CollectiveCopy::checkDecision($d,$page,$result);
            if ($from!==$year) {
                // Ne jamais référencer un fichier d’un autre exercice dans les KPI ni reprendre son droit de diffusion.
                $copy=array_intersect_key($d,['originalPages'=>1,'originalCount'=>1]);
                $saved=Records::save($portal,$year,['kind'=>'document','rev'=>0,'data'=>[
                    'title'=>$d['title'],'category'=>'Réunion','date'=>$date,'source'=>'Rapprochement des votes','share'=>false
                ]],$path,$batch,copy:$copy?:null);
                $id=$saved['id'];
                $file=$s->one('SELECT id FROM files WHERE exercise=? AND document=?',[$year,$id])['id'];
                $meeting=null;
            }
            $refs=[];
            foreach (array_unique([$page,$result]) as $n) $refs[]=['document'=>$id,'file'=>$file,'page'=>$n];
            if ($kind==='initial') {
                $view=$portal->view($year);
                $totals=Finance::totals($view);
                $amount=$item['amount']??null;
                ensure(($item['revision']??null)===false && is_int($amount) && $amount>0 && $amount<=999999999999,'Montant du premier vote attendu.');
                ensure($totals['budgets'][0]===null && $totals['budgets'][2]!==null,'Budget initial déjà présent ou révision manquante.',409);
                $initial=$view['initial'];
                $initial['evidence']['originalBudget']=['references'=>$refs,'amount'=>$amount];
                ensure(isset(Finance::evidence($initial,$view['records'])['originalBudget']),'Le budget révisé doit être détaillé.');
                $s->run('UPDATE exercises SET initial=?,rev=rev+1 WHERE id=?',[encode($initial),$year]);
                $s->audit($year,$portal->user,'budget initial du PV','document:'.$id,$view['exercise']['rev']+1);
                continue;
            }
            $data=$meeting['data']??['date'=>$date,'title'=>$d['title'],'agenda'=>'Approbation des comptes de l’exercice '.$year];
            foreach ($refs as $ref) if (!in_array($ref,$data['references']??[],true)) $data['references'][]=$ref;
            if ($data!==($meeting['data']??null)) {
                $meeting=Records::save($portal,$year,['kind'=>'meeting','data'=>$data,'rev'=>$meeting['rev']??0]+
                    ($meeting?['id'=>$meeting['id']]:[]),null,$batch);
            }
            DocumentIntake::confirmApproval($portal,$year,compact('id','file','hash')+[
                'meeting'=>$meeting['id'],'destination'=>$year,'rev'=>$s->year($year)['rev'],'confirmed'=>true
            ]+$item);
        }
        return ['rev'=>$s->year($year)['rev'],'count'=>count($items)];
    }

    private static function linkedMeeting(array $source,string $id,string $file,string $date): ?array {
        foreach ($source['records']['meeting']??[] as $meeting) {
            if ($meeting['data']['date']!==$date) continue;
            foreach ($meeting['data']['references']??[] as $ref) {
                if ($ref['document']===$id && $ref['file']===$file) return $meeting;
            }
        }
        return null;
    }

    private static function confirmWork(Portal $portal,string $year,array $view,array $item,array $doc,int $pages,string $batch): void {
        Modules::check($portal->s,'work');
        $id=plain($item['project']??null,64);
        $project=array_column($view['records']['work']??[],null,'id')[$id]??null;
        ensure($project && $project['data']['title']===($item['title']??null) && $project['rev']===1,'Chantier déjà modifié.',409);
        foreach (['cost','fee','amount'] as $name) {
            $value=$item[$name]??null;
            ensure(is_int($value)&&$value>=0&&$value<=999999999999,'Montant de travaux invalide.');
            $item[$name]=number_format($value/100,2,'.','');
        }
        DocumentIntake::work($portal,$year,$item,$item['date'],$doc,$pages,$batch);
    }
}
