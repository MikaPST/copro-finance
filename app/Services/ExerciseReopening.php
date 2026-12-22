<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une délégation porte uniquement sur la réouverture de la publication courante. */
final class ExerciseReopening {
    public static function allowed(Store $s,string $year,Identity $user): bool {
        return $user->admin || ($user->edit && $s->hasTable('exercise_reopen_access')
            && (bool)$s->one('SELECT 1 FROM exercise_reopen_access WHERE exercise=? AND member=?',[$year,$user->id]));
    }

    public static function clear(Store $s,string $year): void {
        if ($s->hasTable('exercise_reopen_access')) $s->run('DELETE FROM exercise_reopen_access WHERE exercise=?',[$year]);
    }

    public static function invalidateAccount(Store $s,int $id): void {
        if ($s->hasTable('exercise_reopen_access')) $s->run('DELETE FROM exercise_reopen_access WHERE member=?',[$id]);
    }

    public static function settings(Portal $portal,string $year,array $cfg): array {
        $portal->user->administrator();
        $s=$portal->s;
        $row=$s->year($year);
        ensure($row['state']==='Publié','Seul un exercice publié peut être rouvert.',409);
        $selected=$s->hasTable('exercise_reopen_access')?array_column($s->all(
            'SELECT member FROM exercise_reopen_access WHERE exercise=? ORDER BY member',[$year]),'member'):[];
        return ['rev'=>$row['rev'],'selected'=>$selected,'members'=>CouncilDirectory::members($s,$cfg)];
    }

    public static function save(Portal $portal,string $year,array $cfg,array $p): array {
        $current=self::settings($portal,$year,$cfg);
        ensure(($p['confirm']??null)===true,'Confirmez ces autorisations.');
        ensure(($p['rev']??null)===$current['rev'] && ($p['before']??null)===$current['selected'],
            'L’exercice ou les autorisations ont changé. Rouvrez les droits du conseil.',409);
        $members=$p['members']??null;
        $eligible=array_column($current['members'],'id');
        ensure(is_array($members) && array_is_list($members) && count($members)<=count($eligible),'Sélection incorrecte.');
        foreach ($members as $id) {
            ensure(is_int($id) && in_array($id,$eligible,true),'Ce compte ne fait pas partie du conseil.',403);
        }
        ensure(count(array_unique($members))===count($members),'Sélection en double.');
        $s=$portal->s;
        if (!$s->isMaria() && !$s->hasTable('exercise_reopen_access')) $s->schema();
        foreach (array_diff($current['selected'],$members) as $id) {
            $s->run('DELETE FROM exercise_reopen_access WHERE exercise=? AND member=?',[$year,$id]);
            $s->audit($year,$portal->user,'retrait du droit de retour en brouillon','compte:'.$id,$current['rev']);
        }
        foreach (array_diff($members,$current['selected']) as $id) {
            $s->run('INSERT INTO exercise_reopen_access(exercise,member) VALUES(?,?)',[$year,$id]);
            $s->audit($year,$portal->user,'autorisation de retour en brouillon','compte:'.$id,$current['rev']);
        }
        return ['count'=>count($members)];
    }
}
