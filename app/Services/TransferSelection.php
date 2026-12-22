<?php
declare(strict_types=1);
namespace CoproFinance;
use PDO;

final class TransferSelection {
    public static function catalog(PDO $db,bool $includeTrash=false): array {
        $years=[];
        foreach ($db->query('SELECT id,title,state FROM exercises ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $years[$row['id']]=$row+['pdfs'=>[]];
        }
        $title=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"json_value(r.data,'$.title')":"json_extract(r.data,'$.title')";
        $files=$db->query("SELECT f.exercise,f.id,f.document,
            $title title, p.title received_title, r.id record, r.deleted
            FROM files f JOIN exercises e ON e.id=f.exercise
            LEFT JOIN records r ON r.exercise=f.exercise AND r.id=f.document AND r.kind='document'
            LEFT JOIN syndic_uploads p ON p.file=f.id AND p.exercise=f.exercise
            ORDER BY f.exercise,coalesce($title,p.title),f.id");
        foreach ($files->fetchAll(PDO::FETCH_ASSOC) as $file) {
            if (!$includeTrash && $file['deleted']) continue;
            $year=$file['exercise'];
            $id=$year.'/'.($file['record']!==null?'document/'.$file['record']:'pdf/'.$file['id']);
            $years[$year]['pdfs'][$id]??=['id'=>$id,'title'=>$file['title']??$file['received_title']??'PDF sans fiche',
                'received'=>$file['received_title']!==null,'files'=>[]];
            $years[$year]['pdfs'][$id]['files'][]=$file['id'];
        }
        return $years;
    }

    public static function describe(PDO $db): array {
        return array_values(array_map(static function(array $row): array {
            $row['pdfs']=array_values(array_map(static function(array $item): array {
                $item['versions']=count($item['files']);
                unset($item['files']);
                return $item;
            },$row['pdfs']));
            return $row;
        },self::catalog($db)));
    }

    public static function checked(mixed $years,mixed $pdfs): array {
        ensure(is_array($years) && array_is_list($years) && $years!==[] &&
            is_array($pdfs) && array_is_list($pdfs),'Choisissez au moins un exercice.');
        foreach ($years as $year) ensure(is_string($year) && preg_match('/^\d{4}-\d{4}$/D',$year)===1,'Exercice invalide');
        foreach ($pdfs as $pdf) plain($pdf,180);
        ensure(count(array_unique($years))===count($years) && count(array_unique($pdfs))===count($pdfs),'Sélection en double');
        sort($years,SORT_STRING);
        sort($pdfs,SORT_STRING);
        return [$years,$pdfs];
    }

    /** La copie conserve les écritures et les seules références dont le PDF est disponible. */
    public static function filterPdfs(PDO $db,array $pdfs): void {
        $catalog=self::catalog($db,true);
        $given=array_fill_keys($pdfs,true);
        $known=[];
        foreach (self::catalog($db) as $year) $known+=$year['pdfs'];
        ensure(!array_diff_key($given,$known),'Un PDF sélectionné a changé ou appartient à un autre exercice',409);
        foreach ($catalog as $year) {
            $excluded=array_diff_key($year['pdfs'],$given);
            if (!$excluded) continue;
            $remove=$db->prepare('DELETE FROM files WHERE exercise=? AND id=?');
            foreach ($excluded as $group) foreach ($group['files'] as $file) $remove->execute([$year['id'],$file]);
            self::filterLinks($db,$year['id']);
        }
    }

    private static function filterLinks(PDO $db,string $year): void {
        $available=array_fill_keys(self::query($db,'SELECT id FROM files WHERE exercise=?',$year)->fetchAll(PDO::FETCH_COLUMN),true);
        $documents=$legacy=[];
        foreach (self::query($db,"SELECT id,data FROM records WHERE kind='document' AND exercise=?",$year)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data=decode($row['data']);
            if (!isset($available[$data['file']??''])) continue;
            $documents[$row['id']]=true;
            if (isset($data['filename'])) $legacy[$data['filename']]=true;
        }
        $ref=static fn(array $r): bool=>isset($available[$r['file']??'']) || (!isset($r['document']) && isset($legacy[$r['file']??'']));
        $clean=static function(array $data) use ($documents,$ref): array {
            if (isset($data['references'])) $data['references']=array_values(array_filter($data['references'],$ref));
            if (isset($data['document']) && !isset($documents[$data['document']])) unset($data['document'],$data['page']);
            return $data;
        };
        $cleanInitial=static function(array $data) use ($legacy,$clean,$ref): array {
            $data['sources']=array_filter($data['sources']??[],static fn($name)=>isset($legacy[$name]));
            $data['items']=array_map($clean,$data['items']??[]);
            if (isset($data['evidence'])) {
                $data['evidence']=array_filter($data['evidence'],
                    static fn($e)=>count(array_filter($e['references']??[],$ref))===count($e['references']??[]));
            }
            return $data;
        };
        $initial=self::query($db,'SELECT initial FROM exercises WHERE id=?',$year)->fetchColumn();
        $db->prepare('UPDATE exercises SET initial=?,fingerprint=NULL WHERE id=?')->execute([encode($cleanInitial(decode($initial))),$year]);
        $write=$db->prepare('UPDATE records SET data=? WHERE rowid=?');
        $remove=$db->prepare('DELETE FROM records WHERE rowid=?');
        foreach (self::query($db,'SELECT rowid,kind,id,data FROM records WHERE exercise=?',$year)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['kind']==='document' && !isset($documents[$row['id']])) {
                $remove->execute([$row['rowid']]);
                continue;
            }
            $write->execute([encode($clean(decode($row['data']))),$row['rowid']]);
        }
        $write=$db->prepare('UPDATE events SET before_value=?,after_value=? WHERE id=?');
        $remove=$db->prepare('DELETE FROM events WHERE id=?');
        foreach (self::query($db,'SELECT id,target,before_value,after_value FROM events WHERE exercise=?',$year)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (str_starts_with($row['target'],'document:') && !isset($documents[substr($row['target'],9)])) {
                $remove->execute([$row['id']]);
                continue;
            }
            $values=[];
            foreach (['before_value','after_value'] as $key) {
                $value=decode($row[$key]??'null');
                $values[]=is_array($value)?encode($clean($value)):$row[$key];
            }
            $write->execute([...$values,$row['id']]);
        }
        $write=$db->prepare('UPDATE publications SET body=? WHERE rowid=?');
        foreach (self::query($db,'SELECT rowid,body FROM publications WHERE exercise=?',$year)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $body=decode($row['body']);
            $body['initial']=$cleanInitial($body['initial']);
            foreach ($body['records'] as $kind=>&$records) {
                if ($kind==='document') $records=array_values(array_filter($records,static fn($r)=>isset($available[$r['data']['file']??''])));
                else foreach ($records as &$record) $record['data']=$clean($record['data']);
                unset($record);
            }
            unset($records);
            $write->execute([encode($body),$row['rowid']]);
        }
    }

    private static function query(PDO $db,string $sql,string $year): \PDOStatement {
        $statement=$db->prepare($sql);
        $statement->execute([$year]);
        return $statement;
    }
}
