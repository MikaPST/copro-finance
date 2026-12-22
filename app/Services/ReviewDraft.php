<?php
declare(strict_types=1);
namespace CoproFinance;

/** Relecture privée et temporaire. Aucun effet sur les révisions comptables. */
final class ReviewDraft {
    private const LIFETIME=30*86400;
    private const MAX_SIZE=524288;
    private const MAX_SUMMARY=4096;
    private const MAX_DRAFTS=50;
    private const INDEX_KEY='.review-index.key';
    private const PREFIX='1.';

    public static function available(Portal $portal,string $year,string $hash): bool {
        $portal->user->editor();
        $s=$portal->s;
        return $s->hasTable('review_drafts') && (bool)$s->one(
            'SELECT 1 FROM review_drafts WHERE exercise=? AND actor=? AND slot=? AND expires>?',
            [$year,$portal->user->id,$hash,time()]);
    }

    // La clé de la liste reste distincte de celle des masques, qui nécessite le PDF.
    // Seule la clé dérivée pour le compte et l’exercice courants quitte le serveur.
    private static function summaryKey(Portal $portal,string $year,bool $create): ?string {
        $s=$portal->s;
        $path=$s->root.'/'.self::INDEX_KEY;
        if (is_link($path)) return null;
        if (!file_exists($path)) {
            if (!$create) return null;
            $master=random_bytes(32);
            $out=@fopen($path,'xb');
            if (!$out) return null;
            $s->created($path);
            try {$ok=@fwrite($out,$master)===32 && @fflush($out);}
            finally {fclose($out);}
            if (!$ok) {
                @unlink($path);
                return null;
            }
        } else {
            try {$file=Vault::child($s->root,self::INDEX_KEY);}
            catch (Problem) {return null;}
            $master=@file_get_contents($file,false,null,0,33);
            if (!is_string($master) || strlen($master)!==32) return null;
        }
        $context=encode(['review-index-v1',$portal->user->id,$year]);
        try {return base64_encode(hash_hkdf('sha256',$master,32,$context));}
        finally {if (function_exists('sodium_memzero')) sodium_memzero($master);}
    }

    // Le point n’appartient pas à l’alphabet base64. Les anciennes lignes restent
    // lisibles et le résumé est remplacé ou effacé avec la même révision que la copie.
    private static function parts(string $value): array {
        if (str_starts_with($value,self::PREFIX)) {
            $parts=explode('.',$value,3);
            if (count($parts)===3) return [$parts[1],$parts[2]];
        }
        return [null,$value];
    }

    private static function listing(Portal $portal,string $year): array {
        $s=$portal->s;
        $entries=[];
        if ($s->hasTable('review_drafts')) {
            // Lire au plus l’en-tête, même si les masques occupent plusieurs centaines de Ko.
            $size=strlen(self::PREFIX)+self::MAX_SUMMARY+1;
            $rows=$s->run("SELECT slot,revision,expires,SUBSTR(sealed,1,$size) AS head
                FROM review_drafts WHERE exercise=? AND actor=? AND expires>?
                ORDER BY expires DESC,slot LIMIT ".self::MAX_DRAFTS,[$year,$portal->user->id,time()]);
            foreach ($rows as $row) {
                $entries[]=['slot'=>$row['slot'],'revision'=>$row['revision'],
                    'updated'=>(int)$row['expires']-self::LIFETIME,'summary'=>self::parts($row['head'])[0]];
            }
            // Une ancienne relecture d’une version interne n’a pas de résumé.
            // Retrouver seulement les fichiers encore réservés au Conseil et
            // toujours courants, sans envoyer les empreintes de la bibliothèque.
            $unknown=[];
            foreach ($entries as $i=>$entry) {
                if ($entry['summary']===null) $unknown[$entry['slot']]=$i;
            }
            if ($unknown) {
                $files=$s->run("SELECT f.id,f.sha256 FROM files f JOIN records r ON r.exercise=f.exercise AND r.id=f.document
                    WHERE f.exercise=? AND r.kind='document' AND r.deleted=0 AND f.id=json_extract(r.data,'$.file')
                    AND EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)",[$year]);
                foreach ($files as $file) {
                    $slot=hash('sha256',encode([$file['sha256'],$file['id']]));
                    if (isset($unknown[$slot])) $entries[$unknown[$slot]]['source']=$file['id'];
                }
            }
        }
        return ['entries'=>$entries,'summaryKey'=>$entries?self::summaryKey($portal,$year,false):null];
    }

    private static function ciphertext(mixed $value,int $limit): string {
        $sealed=plain($value,$limit);
        $bytes=base64_decode($sealed,true);
        ensure($bytes!==false && strlen($bytes)>28 && base64_encode($bytes)===$sealed,'Relecture chiffrée invalide');
        return $sealed;
    }

    public static function manage(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $s=$portal->s;
        ensure($s->year($year)['state']!=='Archivé','Exercice archivé',403);
        $op=$p['op']??null;
        if ($op==='list') {
            ensure(count($p)===1,'Champs de relecture inattendus');
            return self::listing($portal,$year);
        }
        ensure(in_array($op,['load','save','forget'],true),'Opération de relecture inconnue');
        $slot=plain($p['slot']??null,64);
        ensure(preg_match('/^[a-f0-9]{64}$/D',$slot)===1,'Empreinte invalide');
        $fields=match($op){'load'=>['withSummary'],'save'=>['revision','sealed','summary'],'forget'=>['revision']};
        ensure(!array_diff(array_keys($p),['op','slot',...$fields]),'Champs de relecture inattendus');
        ensure(!array_key_exists('withSummary',$p) || is_bool($p['withSummary']),'Option de relecture invalide');
        $key=[$year,$portal->user->id,$slot];
        $where='exercise=? AND actor=? AND slot=?';
        $time=time();
        $exists=$s->hasTable('review_drafts');
        if ($exists) $s->run('DELETE FROM review_drafts WHERE expires<=?',[$time]);
        if ($op==='load') {
            $row=$exists?$s->one("SELECT revision, sealed FROM review_drafts WHERE $where",$key):null;
            $result=$row??['revision'=>''];
            $summary=null;
            if ($row) [$summary,$result['sealed']]=self::parts($row['sealed']);
            if ($p['withSummary']??false) {
                $result['summaryKey']=self::summaryKey($portal,$year,true);
                $result['hasSummary']=$summary!==null;
            }
            return $result;
        }
        if (!$exists) {
            ensure($op==='save' && !$s->isMaria(),'Mettez à jour le schéma de la base pour reprendre la relecture.',409);
            $s->schema();
        }
        $row=$s->one("SELECT revision FROM review_drafts WHERE $where",$key);
        // La transaction d'écriture du portail sérialise la comparaison et
        // l'enregistrement. Une autre fenêtre ne peut pas écraser la suite.
        ensure(($row['revision']??'')===($p['revision']??null),'La relecture a changé. Rouvrez ce PDF.',409,['reviewConflict'=>true]);
        if ($op==='forget') {
            $s->run("DELETE FROM review_drafts WHERE $where",$key);
            return ['revision'=>''];
        }
        $sealed=self::ciphertext($p['sealed']??null,self::MAX_SIZE);
        if (isset($p['summary'])) $sealed=self::PREFIX.self::ciphertext($p['summary'],self::MAX_SUMMARY).'.'.$sealed;
        if (!$row) {
            $count=$s->one('SELECT count(*) n FROM review_drafts WHERE actor=?',[$portal->user->id]);
            ensure($count['n']<self::MAX_DRAFTS,'Terminez ou supprimez une relecture avant de continuer.',409);
        }
        $revision=identifier();
        $s->run('INSERT INTO review_drafts(exercise,actor,slot,revision,expires,sealed) VALUES(?,?,?,?,?,?)
            ON CONFLICT(exercise,actor,slot) DO UPDATE SET revision=excluded.revision,expires=excluded.expires,sealed=excluded.sealed',
            [...$key,$revision,$time+self::LIFETIME,$sealed]);
        return ['revision'=>$revision];
    }
}
