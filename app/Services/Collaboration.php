<?php
declare(strict_types=1);
namespace CoproFinance;

final class Collaboration {
    /** Aucun montant, nom de fournisseur ou détail de la tâche dans le courriel. */
    public static function reminder(string $portal,?string $locale=null): array {
        return MailTemplate::render(
            topic:'Rappel',section:null,title:'Un rappel vous attend',
            copy:'Connectez-vous au portail pour consulter vos notifications et les échéances à venir.',
            note:'Pour choisir les rappels que vous recevez, ouvrez vos préférences de notification dans le portail.',
            link:rtrim($portal,'/').'/',action:'Ouvrir le portail',illustration:'reminder',locale:$locale
        );
    }

    /** Seuls ces trois types prédéfinis peuvent déclencher une alerte. */
    private static function reminderKinds(Store $s): array {
        $active=Modules::settings($s)['enabled'];
        if (!$active['notifications']) return [];
        return array_keys(array_filter(['action'=>$active['action'],'contract'=>$active['contract'],'check'=>$active['review']]));
    }

    private static function notificationFilter(Store $s): string {
        $kinds=self::reminderKinds($s);
        if (!$kinds) return ' AND 1=0';
        $allowed=implode("','",$kinds);
        return " AND EXISTS (SELECT 1 FROM records r WHERE r.exercise=n.exercise AND r.id=n.target AND r.deleted=0 AND r.kind IN ('$allowed'))";
    }
    public static function history(Portal $portal,string $year,string $mode,int $page,string $group=''): array {
        $portal->user->administrator();
        $portal->s->year($year);
        ensure($page>0 && $page<100000,'Page incorrecte');
        $journals=['events'=>'events','audit'=>'audit','legacy'=>'history'];
        $table=$journals[$mode]??throw new Problem(400,'Journal inconnu');
        // Le filtre couvre l’exercice complet. Aucun identifiant de fiche ne sert de libellé.
        $family=match ($mode) {
            'events'=>"substr(target,1,instr(target,':')-1)",
            'legacy'=>"CASE WHEN field LIKE 'doc:%' THEN 'doc' WHEN field='general' THEN 'general' ELSE substr(field,instr(field,':')+1) END",
            'audit'=>'action'
        };
        $groups=$portal->s->all("SELECT $family AS label,count(*) AS n FROM $table WHERE exercise=? GROUP BY $family",[$year]);
        $counts=array_column($groups,'n','label');
        $total=$group===''?array_sum($counts):($counts[$group]??0);
        // Ces journaux peuvent décrire la même opération. Les compteurs restent indépendants.
        $totals=[];
        foreach ($journals as $key=>$name) {
            $totals[$key]=$key===$mode?array_sum($counts):
                (int)$portal->s->one("SELECT count(*) AS n FROM $name WHERE exercise=?",[$year])['n'];
        }
        $filter=$group===''?'':" AND ($family)=?";
        $offset=($page-1)*30;
        $seq=$table==='history'?'rowid':'id';
        $rows=$portal->s->all("SELECT $table.*,$seq AS seq FROM $table WHERE exercise=?$filter ORDER BY $seq DESC LIMIT 30 OFFSET $offset",$group===''?[$year]:[$year,$group]);
        foreach ($rows as &$row) {
            if ($table==='history') {
                unset($row['rowid']);
                $row['target']='field:'.$row['field'];
                $row['after_value']=$row['value'];
            }
            if ($table==='audit') continue;
            [$kind,$id]=explode(':',$row['target'],2);
            $current=$kind==='field'?
                $portal->s->one('SELECT rev FROM fields WHERE exercise=? AND field=?',[$year,$id]):
                $portal->s->one('SELECT rev FROM records WHERE exercise=? AND kind=? AND id=?',[$year,$kind,$id]);
            $row['current']=$current['rev']??0;
        }
        return ['rows'=>$rows,'more'=>$offset+count($rows)<$total,'groups'=>$groups,'total'=>$total,'journalTotals'=>$totals];
    }
    public static function restore(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        $legacy=($p['mode']??'')==='legacy';
        $table=$legacy?'history':'events';
        $seq=$legacy?'rowid':'id';
        $row=$s->one("SELECT * FROM $table WHERE exercise=? AND $seq=?",[$year,$p['seq']??0]);
        ensure($row!==null && ($p['confirm']??false)===true,'Restauration à confirmer',400);
        [$kind,$id]=$legacy?['field',$row['field']]:explode(':',$row['target'],2);
        $data=decode($legacy?$row['value']:$row[($p['side']??'')==='before'?'before_value':'after_value']);
        ensure($data!==null,'Version vide non restaurable');
        $rev=$p['rev']??null;
        $res=$kind==='field'?
            Fields::save($s,$portal->user,$year,['field'=>$id,'value'=>$data,'rev'=>$rev]):
            Records::save($portal,$year,compact('kind','id','data','rev'),null,null,true);
        $s->audit($year,$portal->user,'restauration',$kind.':'.$id,$res['rev']);
        return $res;
    }
    public static function notices(Portal $p,string $year,string $action,array $data): array {
        $p->user->editor();
        $id=$p->user->id;
        $s=$p->s;
        Modules::check($s,'notifications');
        $s->year($year);
        $filter=self::notificationFilter($s);
        if ($action==='preferences') {
            $s->run('INSERT INTO preferences VALUES(?,?,?) ON CONFLICT(user) DO UPDATE SET notifications=excluded.notifications,mail=excluded.mail',
                [$id,(int)(($data['notifications']??false)===true),(int)(($data['mail']??false)===true)]);
            $s->audit($year,$p->user,'préférences');
        } elseif ($action==='seen') {
            $s->run("UPDATE notifications AS n SET seen=1 WHERE user=? AND exercise=? $filter",[$id,$year]);
        }
        $prefs=$s->one('SELECT notifications,mail FROM preferences WHERE user=?',[$id])??['notifications'=>1,'mail'=>0];
        $items=$prefs['notifications']?$s->all("SELECT target,due,seen FROM notifications n WHERE exercise=? AND user=? $filter ORDER BY seen,due LIMIT 50",[$year,$id]):[];
        return compact('prefs','items');
    }
    public static function cron(Store $s,array $cfg,callable $recipients,callable $send): array {
        $today=new \DateTimeImmutable('today',new \DateTimeZone('Europe/Paris'));
        $limit=$today->modify('+30 days')->format('Y-m-d');
        $count=$mailed=0;
        if (!self::reminderKinds($s)) return compact('count','mailed');
        $users=$recipients();
        $s->tx(function()use($s,$users,$limit,&$count){
            $kinds=self::reminderKinds($s);
            if (!$kinds) return;
            $s->run("DELETE FROM notifications WHERE NOT EXISTS (SELECT 1 FROM records r JOIN exercises e ON e.id=r.exercise WHERE r.exercise=notifications.exercise AND r.id=notifications.target AND r.deleted=0 AND e.state<>'Archivé' AND json_extract(r.data,'$.due')=notifications.due AND coalesce(json_extract(r.data,'$.status'),'')<>'Terminé')");
            foreach ($s->all("SELECT r.exercise,r.id,r.kind,r.data FROM records r JOIN exercises e ON e.id=r.exercise WHERE e.state<>'Archivé' AND r.deleted=0 AND kind IN ('action','contract','check')") as $row) {
                if (!in_array($row['kind'],$kinds,true)) continue;
                $d=decode($row['data']);
                if (empty($d['due']) || $d['due']>$limit || ($d['status']??'')==='Terminé') continue;
                foreach ($users as $uid) {
                    $sql='INSERT INTO notifications(user,exercise,target,due) VALUES(?,?,?,?)'.
                        ($s->isMaria()?' ON DUPLICATE KEY UPDATE seen=seen':' ON CONFLICT(user,exercise,target,due) DO NOTHING');
                    $count+=$s->run($sql,[$uid,$row['exercise'],$row['id'],$d['due']])->rowCount();
                }
            }
        });
        if ($cfg['mail']) {
            $failed=false;
            $filter=self::notificationFilter($s);
            foreach ($s->all("SELECT DISTINCT n.user FROM notifications n JOIN preferences p ON p.user=n.user WHERE p.mail=1 AND n.mailed=0 AND n.seen=0 $filter") as $row) {
                $uid=(int)$row['user'];
                if (!in_array($uid,$users,true)) continue;
                $sent=$send($uid);
                if ($sent===null) continue; // Le fournisseur a retiré le droit depuis la connexion.
                if ($sent) {
                    $s->run("UPDATE notifications AS n SET mailed=1 WHERE user=? AND mailed=0 $filter",[$uid]);
                    $mailed++;
                } else $failed=true;
            }
            ensure(!$failed,'Envoi de rappels incomplet',503);
        }
        $s->audit('',null,'rappels',(string)$count);
        return compact('count','mailed');
    }
}
