<?php
declare(strict_types=1);
namespace CoproFinance;

final class Vault {
    public const MAX=20971520;
    /** Garder le format logique vault/ des sauvegardes, y compris avec un dossier hôte. */
    public static function folder(string $root,bool $create=false): string {
        if (Environment::separateDocuments($root)) return self::child(dirname($root),'documents',true);
        if ($create && !file_exists($root.'/vault') && !is_link($root.'/vault')) mkdir($root.'/vault',0700);
        return self::child($root,'vault',true);
    }

    public static function child(string $root,string $name, bool $dir=false): string {
        $path=$root.DIRECTORY_SEPARATOR.$name;
        $real=realpath($path);
        ensure($name!=='' && !preg_match('~[/\\\\:\x00-\x1f]~',$name)
            && !is_link($path) && $real!==false && dirname($real)===realpath($root)
            && ($dir ? is_dir($real) : is_file($real)), 'Fichier indisponible',404);
        return $real;
    }
    public static function inspect(string $path): string {
        ensure(is_file($path) && !is_link($path) && filesize($path)<=self::MAX,'PDF non valide ou trop lourd',413);
        ensure((new \finfo(FILEINFO_MIME_TYPE))->file($path)==='application/pdf'
            && str_starts_with(file_get_contents($path,false,null,0,8),'%PDF-')
            && str_contains(file_get_contents($path,false,null,max(0,filesize($path)-4096)),'%%EOF'),'PDF invalide');
        return hash_file('sha256',$path);
    }
    /** Bibliothèque collective uniquement, y compris les versions remplacées. */
    public static function matches(Store $s,string $hash): array {
        return $s->all("SELECT r.exercise,r.id,f.id AS file,json_extract(r.data,'$.title') AS title,
            f.id=json_extract(r.data,'$.file') AS current
            FROM files f JOIN records r ON r.exercise=f.exercise AND r.id=f.document
            WHERE f.sha256=? AND r.kind='document' AND r.deleted=0
            ORDER BY current DESC,r.exercise DESC",[$hash]);
    }
    public static function inTrash(Store $s,string $year,string $hash): bool {
        return (bool)$s->one("SELECT 1 FROM files f JOIN records r ON r.exercise=f.exercise AND r.id=f.document
            WHERE f.exercise=? AND f.sha256=? AND r.kind='document' AND r.deleted=1 LIMIT 1",[$year,$hash]);
    }
    public static function put(Store $s,string $year,string $document,string $path,bool $simulate=false,bool $library=false): string {
        $hash=self::inspect($path);
        if ($library) ensure(!self::inTrash($s,$year,$hash),'Ce PDF est dans la corbeille. Restaurez-le depuis Documents.',409);
        // Le même verrou d'écriture SQLite couvre ce contrôle et l'insertion.
        if ($library) foreach (self::matches($s,$hash) as $match) {
            if ($match['exercise']===$year) throw new Problem(409,
                strtr(I18n::t('Ce PDF existe déjà dans cet exercice sous le titre « {title} ». Aucun doublon créé.'),['{title}'=>$match['title']]),
                ['duplicate'=>$match]);
        }
        $key=identifier();
        if (!$simulate) {
            $dest=self::folder($s->root,true).'/'.$key;
            $out=fopen($dest,'xb');
            if ($out) $s->created($dest);
            ensure($out && stream_copy_to_stream(fopen($path,'rb'),$out)===filesize($path),'Dépôt impossible',500);
            fclose($out);
            ensure(hash_file('sha256',$dest)===$hash,'Copie incohérente',500);
        }
        $s->run('INSERT INTO files VALUES(?,?,?,?,?,?)',[$key,$year,$document,$hash,filesize($path),now()]);
        return $key;
    }
    public static function resolve(Store $s,string $year,array $view,string $id,?string $version=null,bool $editor=false): string {
        foreach ($view['records']['document']??[] as $doc) {
            $data=$doc['data'];
            if ($id!==$doc['id'] && $id!==($data['filename']??null)) continue;
            if ($version!==null && !$editor && $version!==$data['file']) break;
            $file=$s->one('SELECT * FROM files WHERE exercise=? AND document=? AND id=?',[$year,$doc['id'],$version??$data['file']]);
            if (!$file) break;
            if (!$editor && DocumentLibrary::isRestricted($s,$year,$file['id'])) break;
            return self::verified($s,$file);
        }
        throw new Problem(404,'Document indisponible');
    }

    public static function verified(Store $s,array $file): string {
        $path=self::child(self::folder($s->root),$file['id']);
        ensure(hash_file('sha256',$path)===$file['sha256'],'Document altéré',500);
        return $path;
    }
}
