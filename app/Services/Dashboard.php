<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une seule année, après contrôle d'accès et sélection de sa publication. */
final class Dashboard {
    /** Seuls les libellés de graphiques des exercices et versions accessibles sont communs. */
    public static function chartKeys(Portal $portal,array $years): array {
        $keys=[];
        foreach ($years as $year) {
            $charts=$portal->user->edit
                ?$portal->s->one("SELECT json_extract(initial,'$.charts') AS charts FROM exercises WHERE id=?",[$year['id']])
                :$portal->s->one("SELECT json_extract(body,'$.initial.charts') AS charts FROM publications WHERE exercise=? AND rev=?",[$year['id'],$year['rev']]);
            foreach (decode($charts['charts']??'[]') as $id=>$series) {
                if ($series) $keys[]=(string)$id;
            }
        }
        sort($keys,SORT_STRING);
        return array_values(array_unique($keys));
    }

    public static function forYear(Portal $portal,string $year): array {
        $view=$portal->view($year);
        $initial=$view['initial'];
        $records=$fields=$items=[];
        $question=['id','category','title','priority','references','document','page'];
        foreach ($initial['items'] as $item) {
            $items[]=array_intersect_key($item,array_flip($question));
        }
        foreach ($view['fields'] as $id=>$row) {
            if (str_ends_with($id,':status')) $fields[$id]=['value'=>$row['value']];
        }
        $columns=[
            'budget'=>['category','version','references','document'],
            'work'=>['title','status','amount','references','document'],
            'expense'=>['category','supplier','accountCode','garageShare','nature','type','date','work','amount','references','document'],
            'document'=>['title','version','file','filename'],
            'question'=>$question
        ];
        if ($portal->user->edit) {
            $columns['action']=['title','due','status'];
            $columns['contract']=['title','due'];
        }
        foreach ($columns as $kind=>$keys) {
            foreach ($view['records'][$kind]??[] as $row) {
                $records[$kind][]=['id'=>$row['id'],'data'=>array_intersect_key($row['data'],array_flip($keys))];
            }
        }
        return [
            'exercise'=>$view['exercise'],'totals'=>Finance::totals($view),
            'initial'=>['items'=>$items,'charts'=>$initial['charts']??[]],
            'fields'=>$fields,'records'=>$records
        ];
    }
}
