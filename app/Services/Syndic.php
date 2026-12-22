<?php
declare(strict_types=1);
namespace CoproFinance;

final class Syndic {
    private const SHARED_COLUMNS='x.id,x.exercise,x.title,x.question,x.status,x.answer,x.rev,x.changed';

    public static function inbox(Portal $portal): array {
        ensure($portal->user->syndic,'Accès réservé au syndic',403);
        $s=$portal->s;
        $rows=$s->all('SELECT '.self::SHARED_COLUMNS."
            FROM syndic_exchanges x JOIN exercises e ON e.id=x.exercise
            WHERE x.status<>'withdrawn' AND e.state<>'Archivé'
            ORDER BY x.changed DESC,x.exercise DESC,x.id");
        $rows=self::withAttachments($s,$rows);
        $received=[];
        foreach (self::uploads($s,null) as $pdf) {
            $received[$pdf['exchange']][]=array_intersect_key($pdf,['id'=>true,'title'=>true]);
        }
        foreach ($rows as &$row) $row['received']=$received[$row['id']]??[];
        return $rows;
    }

    public static function forExercise(Portal $portal,string $year): array {
        $portal->user->editor();
        $s=$portal->s;
        $s->year($year);
        $rows=$s->all('SELECT '.self::SHARED_COLUMNS.',x.topic
            FROM syndic_exchanges x WHERE x.exercise=? ORDER BY x.changed DESC,x.id',[$year]);
        $history=[];
        $received=[];
        foreach (self::uploads($s,$year) as $pdf) {
            $received[$pdf['topic']][$pdf['rev']][]=array_intersect_key($pdf,['id'=>true,'title'=>true]);
        }
        foreach ($s->all('SELECT topic,question,answer,changed,rev FROM syndic_answers WHERE exercise=? ORDER BY topic,rev DESC',[$year]) as $answer) {
            $topic=$answer['topic'];
            unset($answer['topic']);
            if (isset($received[$topic][$answer['rev']])) $answer['received']=$received[$topic][$answer['rev']];
            $history[$topic][]=$answer;
        }
        foreach ($rows as &$row) $row['history']=$history[$row['topic']]??[];
        unset($row);
        return self::withAttachments($s,$rows,$year);
    }

    private static function withAttachments(Store $s,array $rows,?string $year=null): array {
        if (!$rows) return [];
        $attachments=[];
        $scope=$year===null?"e.state<>'Archivé'":"x.exercise=?";
        foreach ($s->all("SELECT d.exchange,d.id,d.title,d.page,f.document,f.id file
            FROM syndic_documents d JOIN syndic_exchanges x ON x.id=d.exchange
            JOIN exercises e ON e.id=x.exercise
            JOIN files f ON f.id=d.file AND f.exercise=x.exercise
            JOIN records r ON r.exercise=f.exercise AND r.id=f.document AND r.kind='document' AND r.deleted=0
                AND NOT EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)
            WHERE x.status<>'withdrawn' AND $scope ORDER BY d.rowid",$year===null?[]:[$year]) as $ref) {
            $exchange=$ref['exchange'];
            unset($ref['exchange']);
            if ($year===null) unset($ref['document'],$ref['file']);
            $attachments[$exchange][]=$ref;
        }
        foreach ($rows as &$row) $row['attachments']=$attachments[$row['id']]??[];
        return $rows;
    }

    public static function pdf(Portal $portal,mixed $reference): string {
        ensure($portal->user->syndic,'Accès réservé au syndic',403);
        ensure(is_string($reference) && preg_match('/^[a-f0-9]{32}$/D',$reference)===1,'Pièce indisponible',404);
        $s=$portal->s;
        $file=$s->one("SELECT f.id,f.sha256
            FROM syndic_documents d JOIN syndic_exchanges x ON x.id=d.exchange
            JOIN exercises e ON e.id=x.exercise
            JOIN files f ON f.id=d.file AND f.exercise=x.exercise
            JOIN records r ON r.exercise=f.exercise AND r.id=f.document AND r.kind='document' AND r.deleted=0
                AND NOT EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)
            WHERE d.id=? AND x.status<>'withdrawn' AND e.state<>'Archivé'",[$reference]);
        if ($file===null) return self::receivedPdf($portal,'',$reference);
        return Vault::verified($s,$file);
    }

    private static function uploads(Store $s,?string $year): array {
        return $s->all("SELECT p.file id,p.title,p.exchange,p.topic,p.rev FROM syndic_uploads p
            JOIN syndic_exchanges x ON x.exercise=p.exercise AND x.topic=p.topic
            JOIN exercises e ON e.id=x.exercise
            WHERE ".($year===null?"p.exchange=x.id AND x.status<>'withdrawn' AND e.state<>'Archivé'":"p.exercise=?").
            ' ORDER BY p.rev DESC,p.rowid',$year===null?[]:[$year]);
    }

    public static function receivedPdf(Portal $portal,string $year,mixed $reference): string {
        $syndic=$portal->user->syndic;
        if (!$syndic) $portal->user->editor();
        ensure(is_string($reference) && preg_match('/^[a-f0-9]{32}$/D',$reference)===1,'Pièce indisponible',404);
        $access=$syndic?"p.exchange=x.id AND x.status<>'withdrawn' AND e.state<>'Archivé'":"p.exercise=?";
        $s=$portal->s;
        $file=$s->one("SELECT f.id,f.sha256 FROM syndic_uploads p
            JOIN syndic_exchanges x ON x.exercise=p.exercise AND x.topic=p.topic
            JOIN exercises e ON e.id=x.exercise JOIN files f ON f.id=p.file AND f.exercise=p.exercise
            WHERE p.file=? AND $access",$syndic?[$reference]:[$reference,$year]);
        ensure($file!==null,'Pièce indisponible',404);
        return Vault::verified($s,$file);
    }

    public static function manage(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $s=$portal->s;
        $exercise=$s->year($year);
        ensure($exercise['state']!=='Archivé','Archive',403);
        $topic=plain($p['topic']??null);
        $op=$p['op']??null;
        $row=$s->one('SELECT id,title,question,status,answer,rev FROM syndic_exchanges WHERE exercise=? AND topic=?',[$year,$topic]);
        $before=$row['status']??null;
        $rev=$row['rev']??0;
        ensure(($p['rev']??null)===$rev,'Échange modifié, relire avant validation',409);
        $allowed=match ($before) {
            null,'withdrawn'=>['open'],
            'open','closed'=>['withdraw','attachments'],
            'answered'=>['withdraw','reopen','close','attachments'],
        };
        ensure(in_array($op,['open','withdraw','reopen','close','attachments'],true),'Opération inconnue',400);
        ensure(in_array($op,$allowed,true),'Transition de l’échange interdite',409);

        if ($op==='open') {
            self::requireTopic($s,$exercise,$topic);
            $id=identifier();
            $title=trim(plain($p['title']??null));
            $question=trim(plain($p['question']??null,30000));
            $answer=null;
        } else {
            $id=$row['id'];
            $title=$row['title'];
            $question=$row['question'];
            $answer=$row['answer'];
            if ($op==='reopen') {
                if (array_key_exists('title',$p)) $title=trim(plain($p['title']));
                if (array_key_exists('question',$p)) $question=trim(plain($p['question'],30000));
            }
        }
        $status=match ($op) {'open','reopen'=>'open','withdraw'=>'withdrawn','close'=>'closed','attachments'=>$before};
        $changed=now();
        if ($row===null) {
            $s->run('INSERT INTO syndic_exchanges(id,exercise,topic,title,question,status,answer,rev,changed) VALUES(?,?,?,?,?,?,?,?,?)',
                [$id,$year,$topic,$title,$question,$status,$answer,$rev+1,$changed]);
        } else {
            $update=$s->run('UPDATE syndic_exchanges SET id=?,title=?,question=?,status=?,answer=?,rev=rev+1,changed=? WHERE id=? AND rev=?',
                [$id,$title,$question,$status,$answer,$changed,$row['id'],$rev]);
            ensure($update->rowCount()===1,'Échange modifié, relire avant validation',409);
        }
        if ($op==='withdraw') $s->run('DELETE FROM syndic_documents WHERE exchange=?',[$id]);
        if ($op==='attachments' || (in_array($op,['open','reopen'],true) && array_key_exists('attachments',$p))) {
            self::saveAttachments($s,$year,$id,$p['attachments']??null);
        }
        $action=match ($op) {
            'open'=>'syndic mise à disposition',
            'reopen'=>'syndic demande de complément',
            'withdraw'=>'syndic retrait',
            'close'=>'syndic clôture',
            'attachments'=>'syndic pièces transmises',
        };
        $s->audit($year,$portal->user,$action,'syndic:'.$id,$rev+1);
        return ['ok'=>true,'id'=>$id,'rev'=>$rev+1,'status'=>$status];
    }

    private static function saveAttachments(Store $s,string $year,string $exchange,mixed $attachments): void {
        ensure(is_array($attachments) && array_is_list($attachments) && count($attachments)<=25,'Au maximum 25 références');
        $previous=[];
        foreach ($s->all('SELECT id,file,page FROM syndic_documents WHERE exchange=?',[$exchange]) as $ref) {
            $previous[$ref['file'].':'.$ref['page']]=$ref['id'];
        }
        $seen=[];
        foreach ($attachments as $ref) {
            ensure(is_array($ref),'Référence invalide');
            $document=plain($ref['document']??null,64);
            $file=plain($ref['file']??null,64);
            $page=$ref['page']??null;
            ensure(is_int($page) && $page>=1 && $page<=100000,'Page PDF invalide');
            $key=$file.':'.$page;
            ensure(!isset($seen[$key]),'Page PDF en double');
            $seen[$key]=true;
            $record=$s->one("SELECT r.data FROM records r JOIN files f ON f.exercise=r.exercise AND f.document=r.id
                WHERE r.exercise=? AND r.kind='document' AND r.id=? AND r.deleted=0 AND f.id=?",[$year,$document,$file]);
            ensure($record!==null,'Pièce ou version indisponible dans cet exercice',404);
            $data=decode($record['data']);
            ensure(!in_array($file,$data['restrictedFiles']??[],true),'Cette version est réservée au Conseil.',409);
            if (isset($previous[$key])) continue;
            ensure($data['file']===$file,'La version du PDF a changé. Actualisez le dossier.',409);
            $s->run('INSERT INTO syndic_documents(id,exchange,file,title,page) VALUES(?,?,?,?,?)',
                [identifier(),$exchange,$file,$data['title'],$page]);
        }
        foreach (array_diff_key($previous,$seen) as $id) $s->run('DELETE FROM syndic_documents WHERE id=?',[$id]);
    }

    public static function reply(Portal $portal,array $p,array $uploads=[]): array {
        ensure($portal->user->syndic,'Accès réservé au syndic',403);
        $s=$portal->s;
        $id=$p['id']??null;
        ensure(is_string($id) && preg_match('/^[a-f0-9]{32}$/D',$id)===1,'Échange indisponible',404);
        $row=$s->one("SELECT x.exercise,x.topic,x.question,x.status,x.rev
            FROM syndic_exchanges x JOIN exercises e ON e.id=x.exercise
            WHERE x.id=? AND x.status<>'withdrawn' AND e.state<>'Archivé'",[$id]);
        ensure($row!==null,'Échange indisponible',404);
        ensure(($p['rev']??null)===$row['rev'],'Échange modifié, relire avant validation',409);
        ensure($row['status']==='open','Réponse verrouillée',409);
        $answer=trim(plain($p['answer']??null,30000));
        $changed=now();
        $rev=$row['rev']+1;
        $updated=$s->run("UPDATE syndic_exchanges SET answer=?,status='answered',rev=rev+1,changed=? WHERE id=? AND rev=?",
            [$answer,$changed,$id,$row['rev']]);
        ensure($updated->rowCount()===1,'Échange modifié, relire avant validation',409);
        $s->run('INSERT INTO syndic_answers(exercise,topic,rev,question,answer,changed) VALUES(?,?,?,?,?,?)',
            [$row['exercise'],$row['topic'],$rev,$row['question'],$answer,$changed]);
        foreach ($uploads as $pdf) {
            $title=trim(plain($pdf['title'],255));
            ensure(strtolower(pathinfo($title,PATHINFO_EXTENSION))==='pdf' && !preg_match('~[/\\\\:\\x00-\\x1f]~',$title),'Nom de PDF invalide');
            $file=Vault::put($s,$row['exercise'],$id,$pdf['path']);
            $s->run('INSERT INTO syndic_uploads(file,exercise,topic,exchange,rev,title) VALUES(?,?,?,?,?,?)',
                [$file,$row['exercise'],$row['topic'],$id,$rev,$title]);
        }
        $s->audit($row['exercise'],$portal->user,'syndic réponse','syndic:'.$id,$rev);
        return ['ok'=>true];
    }

    private static function requireTopic(Store $s,array $exercise,string $topic): void {
        if (Records::linked($s,$exercise['id'],'question',$topic)) return;
        $legacy=array_column(decode($exercise['initial'])['items']??[],'id');
        ensure(in_array($topic,$legacy,true),'Analyse indisponible',404);
    }
}
