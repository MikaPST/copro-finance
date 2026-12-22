<?php
declare(strict_types=1);
namespace CoproFinance;

/** Les cartes gardent leurs noms lisibles, y compris les cartes d'avant le nuancier. */
final class ActionLabels {
    private static function clean(string $name): string {
        return trim(preg_replace('/\s+/u',' ',$name));
    }

    public static function names(array $data): array {
        $names=[];
        foreach (preg_split('/[,;\r\n]+/',$data['labels']??'') as $part) {
            $name=self::clean($part);
            if ($name!=='') $names[mb_strtolower($name)]??=$name;
        }
        return $names;
    }

    private static function saved(Store $s,string $year): array {
        if (!$s->hasTable('action_labels')) return [];
        return $s->all('SELECT name,color FROM action_labels WHERE exercise=?',[$year]);
    }

    /** Palette interne. Le partage ne reprend que les couleurs portées par des cartes visibles. */
    public static function colors(Store $s,string $year): array {
        $colors=[];
        foreach (self::saved($s,$year) as $entry) {
            if (preg_match('/^#[a-f0-9]{6}$/iD',$entry['color'])) $colors[mb_strtolower($entry['name'])]=$entry['color'];
        }
        return $colors;
    }

    /** La corbeille seule ne doit pas créer de suggestion. Elle compte dans la confirmation de retrait. */
    public static function catalog(Store $s,string $year): array {
        $entries=[];
        $counts=['count'=>0,'trashed'=>0];
        foreach (self::saved($s,$year) as $row) $entries[mb_strtolower($row['name'])]=$row+$counts;
        $tasks=$s->all("SELECT data,deleted FROM records WHERE exercise=? AND kind='action' ORDER BY deleted,rowid",[$year]);
        foreach ($tasks as $task) {
            foreach (self::names(decode($task['data'])) as $key=>$name) {
                if ($task['deleted'] && !isset($entries[$key])) continue;
                $entries[$key]??=['name'=>$name,'color'=>'']+$counts;
                ++$entries[$key]['count'];
                if ($task['deleted']) ++$entries[$key]['trashed'];
            }
        }
        return array_values($entries);
    }

    private static function put(Store $s,string $year,string $name,string $color): void {
        $s->run('INSERT INTO action_labels(exercise,label_key,name,color) VALUES(?,?,?,?)
            ON CONFLICT(exercise,label_key) DO UPDATE SET color=excluded.color',
            [$year,mb_strtolower($name),$name,$color]);
    }

    /** Un report conserve les couleurs utiles sans remplacer les choix du nouvel exercice. */
    public static function carry(Store $s,string $source,string $target,array $cards): void {
        $used=[];
        foreach ($cards as $card) $used+=self::names($card);
        $existing=[];
        foreach (self::catalog($s,$target) as $entry) $existing[mb_strtolower($entry['name'])]=true;
        foreach (self::saved($s,$source) as $entry) {
            $key=mb_strtolower($entry['name']);
            if (isset($used[$key]) && !isset($existing[$key])) self::put($s,$target,$entry['name'],$entry['color']);
        }
    }

    /** L'API ouvre une transaction. Ne modifier que le champ concerné, jamais les liens ni l'état de la corbeille. */
    private static function detach(Portal $portal,string $year,string $key): int {
        $s=$portal->s;
        $items=$s->all("SELECT id,rev,data,deleted FROM records WHERE exercise=? AND kind='action'",[$year]);
        $changed=0;
        foreach ($items as $item) {
            $old=decode($item['data']);
            $names=self::names($old);
            if (!isset($names[$key])) continue;
            unset($names[$key]);
            $data=$old;
            if ($names) $data['labels']=implode("\n",$names);
            else unset($data['labels']);
            $user=$portal->user;
            $id=$item['id'];
            $rev=$item['rev']+1;
            if ($item['deleted']) {
                // La date et l'auteur du déplacement à la corbeille restent exacts.
                $s->run("UPDATE records SET data=?,rev=? WHERE exercise=? AND kind='action' AND id=?",
                    [encode($data),$rev,$year,$id]);
                $s->audit($year,$user,'retrait d’une étiquette en corbeille','action:'.$id,$rev);
            } else {
                $s->run("UPDATE records SET data=?,rev=?,author=?,changed=? WHERE exercise=? AND kind='action' AND id=?",
                    [encode($data),$rev,$user->id,now(),$year,$id]);
                $s->change($year,$user,'action:'.$id,$old,$data,$rev);
            }
            ++$changed;
        }
        return $changed;
    }

    public static function manage(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $s=$portal->s;
        Modules::check($s,'action');
        $exercise=$s->year($year);
        ensure($exercise['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$exercise['rev'],
            'Le tableau a changé. Actualisez les actions et vérifiez les étiquettes.',409);
        ensure(($p['confirm']??null)===true,'Confirmez votre choix.',400);
        $mode=$p['mode']??null;
        $operations=['create'=>'création d’une étiquette','color'=>'couleur d’une étiquette','delete'=>'suppression d’une étiquette'];
        ensure(is_string($mode) && isset($operations[$mode]),'Opération inconnue');
        $raw=plain($p['name']??null,500);
        $name=self::clean($raw);
        ensure($name!=='' && mb_strlen($name)<=40 && !preg_match('/[,;\r\n]/',$raw),'Indiquez une seule étiquette de 1 à 40 caractères.');
        $color=$p['color']??'';
        ensure(is_string($color) && ($color==='' || preg_match('/^#[0-9a-f]{6}$/iD',$color)),'Utilisez une couleur au format #rrggbb.');
        $key=mb_strtolower($name);
        $entry=null;
        foreach (self::catalog($s,$year) as $row) if (mb_strtolower($row['name'])===$key) $entry=$row;
        if ($mode==='create') ensure(!$entry,'Cette étiquette existe déjà.',409);
        else ensure($entry!==null,'Cette étiquette n’existe plus.',409);
        $count=$entry['count']??0;
        ensure(($p['count']??null)===$count,'Le nombre de cartes concernées a changé.',409);
        ensure($s->hasTable('action_labels'),'Mettez à jour le schéma de l’installation.',409);
        if ($mode==='delete') {
            ensure(self::detach($portal,$year,$key)===$count,'Le tableau a changé, vérifiez les étiquettes.',409);
            $s->run('DELETE FROM action_labels WHERE exercise=? AND label_key=?',[$year,$key]);
        } else self::put($s,$year,$entry['name']??$name,strtolower($color));
        $s->run('UPDATE exercises SET rev=rev+1 WHERE id=?',[$year]);
        $rev=$s->year($year)['rev'];
        $s->audit($year,$portal->user,$operations[$mode],'étiquette:'.($entry['name']??$name),$rev);
        return compact('rev','count');
    }
}
