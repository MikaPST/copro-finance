<?php
declare(strict_types=1);
namespace CoproFinance;

final class Imports {
    public static function prepare(Portal $portal,string $year,string $path,array $p,bool $apply=false): array {
        $portal->user->administrator();
        $s=$portal->s;
        $view=$portal->view($year);
        ensure($view['exercise']['state']!=='Archivé','Exercice archivé',403);
        ensure(filesize($path)<=4194304,'Maximum 4 Mio',413);
        $format=$p['format']??'';
        $kind=$format==='json'?'field':($p['kind']??'');
        $mapping=$p['mapping']??[];
        ensure(in_array($kind,['field','expense','budget'],true) && is_array($mapping),'Type d’import invalide');
        $digest=hash('sha256',hash_file('sha256',$path).encode([$kind,$mapping]));
        $prior=$s->one('SELECT * FROM imports WHERE digest=? AND exercise=? AND active=1',[$digest,$year]);
        if ($prior) return ['batch'=>$prior['batch'],'already'=>true];
        $changes=$errors=$warnings=$columns=$seen=[];
        if ($kind==='field') {
            ensure($format==='json','Format JSON attendu');
            $data=decode(file_get_contents($path));
            ensure(is_array($data),'Objet JSON attendu');
            Migration::validate($data);
            $base=$view['initial'];
            ensure($data['documents']===$base['documents'] && array_column($data['items'],'id')===array_column($base['items'],'id'),'Ordre des justificatifs ou identifiants incompatibles');
            foreach ($data['items'] as $item) {
                $answer=trim($item['answer']??'');
                $id=$item['id'];
                ensure(isset($item['answer'],$item['status'],$item['notes']),'Champ absent dans le sujet '.$id);
                if ($item['status']==='Traité' && $answer==='') $warnings[]="Sujet $id traité sans réponse";
                if ($answer!=='' && isset($seen[$answer])) $warnings[]="Réponse répétée sur les sujets ".$seen[$answer]." et $id";
                $seen[$answer]=$id;
            }
            ensure(isset($data['generalNotes']),'Notes générales absentes');
            foreach (Fields::initial($data) as $field=>$value) {
                $prev=$view['fields'][$field];
                if ($prev['value']!==$value) $changes[]=['field'=>$field,'before'=>$prev['value'],'value'=>$value,'rev'=>$prev['rev']];
            }
        } else {
            $lines=Sheets::read($path,$format);
            $columns=array_shift($lines);
            ensure($columns && count($columns)===count(array_unique($columns)) && !in_array('',$columns,true),'En-têtes absents ou dupliqués');
            $schema=Records::schema()[$kind];
            foreach ($view['records'][$kind]??[] as $r) $seen[Records::uniqueKey($kind,$r['data'])]=true;
            foreach ($lines as $index=>$line) {
                $number=$index+2;
                try {
                    $raw=[];
                    foreach ($schema as $name=>[$label,$type]) {
                        if (in_array($name,['document','share','work'],true)) continue;
                        $col=array_search($mapping[$name]??$name,$columns,true);
                        if ($col!==false && ($line[$col]??'')!=='') {
                            $v=trim($line[$col]);
                            if ($type==='checkbox') {
                                ensure(in_array(mb_strtolower($v),['oui','non','1','0','true','false'],true),'Booléen invalide');
                                $v=in_array(mb_strtolower($v),['oui','1','true'],true);
                            }
                            if ($type==='date' && $format==='xlsx' && ctype_digit($v) && (int)$v>60 && (int)$v<100000) $v=gmdate('Y-m-d',((int)$v-25569)*86400);
                            $raw[$name]=$v;
                        }
                    }
                    $data=Records::validate($s,$year,$kind,$raw);
                    $key=Records::uniqueKey($kind,$data);
                    ensure(!isset($seen[$key]),'Doublon');
                    $seen[$key]=true;
                    $changes[]=['line'=>$number,'data'=>$raw];
                } catch (Problem $e) {$errors[]="Ligne $number · ".$e->getMessage();}
            }
        }
        $token=hash('sha256',encode([$digest,$year,$view['exercise']['rev'],$changes]));
        if (!$apply) return compact('changes','errors','warnings','columns','token');
        ensure(isset($p['token']) && hash_equals($token,$p['token']),'Aperçu périmé, recommencer la vérification',409);
        ensure(!$errors && $changes && ($p['confirm']??false)===true,'Confirmer un aperçu sans erreur');
        $batch=identifier();
        foreach ($changes as $change) {
            if ($kind==='field') Fields::save($s,$portal->user,$year,$change,$batch);
            else Records::save($portal,$year,['kind'=>$kind,'rev'=>0,'data'=>$change['data']],null,$batch);
        }
        $s->run('INSERT INTO imports VALUES(?,?,?,1) ON CONFLICT(exercise,digest) DO UPDATE SET active=1,batch=excluded.batch',[$year,$digest,$batch]);
        $s->audit($year,$portal->user,'import',$batch);
        return ['count'=>count($changes),'batch'=>$batch];
    }
    public static function undo(Portal $portal,string $year,string $batch): array {
        $portal->user->administrator();
        $s=$portal->s;
        ensure($s->year($year)['state']!=='Archivé','Archive',403);
        ensure((bool)$s->one('SELECT 1 FROM imports WHERE exercise=? AND batch=? AND active=1',[$year,$batch]),'Import introuvable',404);
        $events=$s->all('SELECT * FROM events WHERE exercise=? AND batch=? ORDER BY id DESC',[$year,$batch]);
        foreach ($events as $ev) {
            [$kind,$id]=explode(':',$ev['target'],2);
            if ($kind==='field') {
                Fields::save($s,$portal->user,$year,['field'=>$id,'rev'=>$ev['rev'],'value'=>decode($ev['before_value'])]);
            } else {
                $r=$s->run('UPDATE records SET deleted=1,rev=rev+1 WHERE exercise=? AND kind=? AND id=? AND rev=? AND deleted=0',[$year,$kind,$id,$ev['rev']]);
                ensure($r->rowCount()===1,'Données modifiées après import',409);
                $s->change($year,$portal->user,$ev['target'],decode($ev['after_value']),null,$ev['rev']+1);
            }
        }
        $s->run('UPDATE imports SET active=0 WHERE batch=?',[$batch]);
        $s->audit($year,$portal->user,'annulation',$batch);
        return ['count'=>count($events)];
    }
}
