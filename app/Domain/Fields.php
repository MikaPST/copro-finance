<?php
declare(strict_types=1);
namespace CoproFinance;

final class Fields {
    public const STATES=['À traiter','En cours','Traité'];

    public static function initial(array $data): array {
        $out=['general'=>$data['generalNotes']??''];
        foreach ($data['items'] as $item) {
            $id=$item['id']??null;
            ensure(is_string($id) && preg_match('/^[\pL\pN._-]{1,120}$/uD',$id) && !isset($out[$id.':answer']),'Identifiant de question invalide ou dupliqué');
            foreach (['answer','notes','status'] as $key) $out[$id.':'.$key]=$item[$key]??($key==='status'?'À traiter':'');
        }
        foreach ($data['documents'] as $i=>$label) $out['doc:'.$i]=$data['documentChecks'][$i]??false;
        return $out;
    }
    public static function valid(string $field,mixed $value): void {
        if (str_starts_with($field,'doc:')) ensure(is_bool($value),'Case non valide');
        elseif (str_ends_with($field,':status')) ensure(in_array($value,self::STATES,true),'Statut inconnu');
        else plain($value,30000,false);
    }
    public static function read(Store $s,string $year,array $initial): array {
        $values=[];
        foreach (self::initial($initial) as $f=>$v) $values[$f]=['value'=>$v,'rev'=>0];
        foreach ($s->all('SELECT id FROM records WHERE exercise=? AND kind=? AND deleted=0',[$year,'question']) as $row) {
            foreach (['answer'=>'','notes'=>'','status'=>'À traiter'] as $k=>$v) $values[$row['id'].':'.$k]=['value'=>$v,'rev'=>0];
        }
        foreach ($s->all('SELECT f.field,f.value,f.rev,h.author,h.changed FROM fields f LEFT JOIN history h ON h.rowid=(SELECT rowid FROM history WHERE exercise=f.exercise AND field=f.field AND rev=f.rev ORDER BY rowid DESC LIMIT 1) WHERE f.exercise=?',[$year]) as $r) {
            if (isset($values[$r['field']])) $values[$r['field']]=['value'=>decode($r['value']),'rev'=>(int)$r['rev'],'author'=>$r['author'],'changed'=>$r['changed']];
        }
        return $values;
    }
    // À appeler dans une transaction BEGIN IMMEDIATE.
    public static function save(Store $s,Identity $user,string $year,array $p,?string $batch=null): array {
        $user->editor();
        $row=$s->year($year);
        ensure($row['state']!=='Archivé','Exercice archivé',403);
        $field=plain($p['field']??null,512);
        $value=$p['value']??null;
        $rev=$p['rev']??null;
        $old=self::read($s,$year,decode($row['initial']))[$field]??null;
        ensure($old!==null && is_int($rev) && $rev>=0,'Champ ou révision invalide',400);
        self::valid($field,$value);
        ensure($old['rev']===$rev,'Modification concurrente',409,['current'=>$old]);
        $json=encode($value);
        $time=now();
        ++$rev;
        $s->run('INSERT INTO fields(exercise,field,value,rev) VALUES(?,?,?,?) ON CONFLICT(exercise,field) DO UPDATE SET value=excluded.value,rev=excluded.rev',[$year,$field,$json,$rev]);
        $s->run('INSERT INTO history(exercise,field,value,author,changed,rev,author_name,author_role) VALUES(?,?,?,?,?,?,?,?)',
            [$year,$field,$json,$user->id,$time,$rev,...$user->historicalProfile()]);
        $s->change($year,$user,'field:'.$field,$old['value'],$value,$rev,$batch);
        return ['value'=>$value,'rev'=>$rev,'changed'=>$time,'author'=>$user->id];
    }
}
