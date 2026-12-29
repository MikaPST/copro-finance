<?php
declare(strict_types=1);
namespace CoproFinance;

final class ExerciseTransfer {
    private const TABLES=['records','files','fields','history','events','audit','imports',
        'syndic_exchanges','syndic_answers','syndic_uploads'];

    public static function import(Store $target,string $archive,#[\SensitiveParameter] string $key,?string $confirmation=null,
        ?array $selection=null,?Identity $actor=null): array {
        ensure(is_file($archive) && !is_link($archive),'Sauvegarde chiffrée indisponible',404);
        $digest=hash_file('sha256',$archive);
        ensure(is_string($digest),'Sauvegarde chiffrée illisible',422);
        if ($confirmation!==null) ensure(hash_equals($digest,$confirmation),'La sauvegarde diffère de l’aperçu. Vérifiez à nouveau le fichier.',409);
        $stage=$target->root.'/.transfer-'.identifier();
        ensure(mkdir($stage,0700),'Préparation de l’import impossible',500);
        $source=null;
        try {
            $manifest=Backups::extractTransfer($archive,$key,$stage,$actor!==null);
            ensure(hash_equals($digest,hash_file('sha256',$archive)?:''),'La sauvegarde a changé pendant sa lecture',409);
            $source=new Store($stage);
            $source->db->exec('PRAGMA trusted_schema=OFF');
            self::checkSchema($target,$source);
            if ($selection!==null) Backups::selectExercises($source->db,$selection[0],$selection[1]);
            $source->db->exec('PRAGMA query_only=ON');
            $exercises=$source->all('SELECT * FROM exercises ORDER BY id');
            ensure($exercises!==[],'La sauvegarde doit contenir au moins un exercice');
            foreach ($exercises as $e) {
                $year=$e['id'];
                ensure(preg_match('/^\d{4}-\d{4}$/D',$year)===1,'Exercice invalide dans la sauvegarde');
                if ($e['fingerprint']===null) continue;
                ensure(($manifest["exercises/$year/analyse.json"]??null)===$e['fingerprint'],'Source initiale incohérente',409);
                foreach (decode($e['initial'])['sources'] as $name) {
                    ensure(isset($manifest["exercises/$year/documents/$name"]),'PDF du dossier initial absent de la sauvegarde',409);
                }
            }
            $files=$source->all('SELECT id,exercise,sha256 FROM files ORDER BY id');
            foreach ($files as $file) ensure(preg_match('/^[a-f0-9]{32}$/D',$file['id'])===1,'Identifiant de pièce inattendu');
            $catalog=$actor!==null?TransferSelection::describe($source->db):null;
            return $target->tx(function() use ($target,$source,$exercises,$files,$manifest,$digest,$confirmation,$stage,$actor,$catalog) {
                $conflicts=[];
                foreach ($exercises as $e) {
                    if ($target->one('SELECT id FROM exercises WHERE id=?',[$e['id']])) $conflicts[]=$e['id'];
                }
                $report=['exercises'=>array_map(fn($e)=>['id'=>$e['id'],'title'=>$e['title'],
                    'pdf'=>count(array_filter($files,fn($f)=>$f['exercise']===$e['id']))],$exercises),
                    'conflicts'=>$conflicts,'sha256'=>$digest,'imported'=>false];
                if ($catalog!==null) $report['catalog']=$catalog;
                if ($confirmation===null) return $report;
                ensure(!$conflicts,'Exercice déjà présent · '.implode(', ',$conflicts),409);
                self::apply($target,$source,$exercises,$files,$manifest,$stage,$actor);
                $report['imported']=true;
                return $report;
            },$confirmation!==null);
        } finally {
            // Une exception peut conserver le Store source dans sa pile sur Windows.
            if ($source!==null) $source->db=new \PDO('sqlite::memory:');
            self::removeStage($stage);
        }
    }

    private static function checkSchema(Store $target,Store $source): void {
        $sql="SELECT version FROM schema_migrations WHERE version NOT IN ('007.sql','008.sql','009.sql','010.sql','011.sql','012.sql','013.sql','014.sql','015.sql','016.sql','017.sql','018.sql','019.sql','020.sql','021.sql') ORDER BY version";
        ensure($target->all($sql)===$source->all($sql),'Version de sauvegarde incompatible avec cette installation',409);
        $reference=$target->isMaria()?MariaSnapshot::reference():$target->db;
        foreach (['exercises',...self::tables($source)] as $table) {
            ensure($source->one("SELECT 1 FROM sqlite_master WHERE name=? AND type='table'",[$table])!==null &&
                $reference->query("PRAGMA table_info($table)")->fetchAll(\PDO::FETCH_ASSOC)===$source->all("PRAGMA table_info($table)"),
                'Structure de sauvegarde incompatible',409);
        }
    }

    private static function tables(Store $source): array {
        return $source->hasTable('action_labels')?[...self::TABLES,'action_labels']:self::TABLES;
    }

    private static function apply(Store $target,Store $source,array $exercises,array $files,array $manifest,string $stage,?Identity $actor): void {
        $legacy=[];
        foreach ($exercises as $e) {
            $year=$e['id'];
            if ($e['fingerprint']!==null) $legacy[$year]=true;
            $last=$target->one("SELECT max(rev) rev FROM audit WHERE exercise=? AND action='suppression' AND target='exercice'",[$year]);
            $e['rev']=max($e['rev'],1+(int)($last['rev']??0));
            $e['state']='Brouillon';
            self::insert($target,'exercises',$e);
        }
        $years=array_column($exercises,'id');
        $keys=implode(',',array_fill(0,count($years),'?'));
        foreach (self::tables($source) as $table) {
            $rows=$source->run("SELECT * FROM $table WHERE exercise IN ($keys) ORDER BY rowid",$years);
            while (($row=$rows->fetch())!==false) {
                if (in_array($table,['audit','events'],true)) unset($row['id']);
                if ($table==='syndic_exchanges') $row['status']='withdrawn';
                self::insert($target,$table,$row);
            }
        }
        foreach ($files as $file) {
            $name=$file['id'];
            self::copy($target,"$stage/vault/$name",'vault/'.$name,$file['sha256']);
        }
        foreach ($manifest as $name=>$hash) {
            if (preg_match('~^exercises/(\d{4}-\d{4})/~D',$name,$match) && isset($legacy[$match[1]])) {
                self::copy($target,$stage.'/'.$name,$name,$hash);
            }
        }
        foreach ($exercises as $e) $target->audit($e['id'],$actor,'import chiffré','exercice');
    }

    private static function insert(Store $target,string $table,array $values): void {
        $columns=implode(',',array_keys($values));
        $keys=implode(',',array_fill(0,count($values),'?'));
        $target->run("INSERT INTO $table($columns) VALUES($keys)",array_values($values));
    }

    private static function copy(Store $target,string $source,string $relative,string $hash): void {
        $parts=explode('/',$relative);
        $name=array_pop($parts);
        $folder=$target->root;
        if ($parts===['vault']) {
            $folder=Vault::folder($target->root,true);
            $parts=[];
        }
        foreach ($parts as $part) {
            $child=$folder.'/'.$part;
            if (!file_exists($child) && !is_link($child)) ensure(mkdir($child,0700),'Dossier de destination indisponible',500);
            $folder=Vault::child($folder,$part,true);
        }
        $in=fopen($source,'rb');
        ensure(is_resource($in),'Pièce source indisponible',409);
        try {
            $path=$folder.'/'.$name;
            $out=@fopen($path,'xb');
            ensure(is_resource($out),'Une pièce de destination existe déjà',409);
            $target->created($path);
            try {ensure(stream_copy_to_stream($in,$out)===filesize($source),'Copie incomplète',500);}
            finally {fclose($out);}
            ensure(hash_file('sha256',$path)===$hash,'Empreinte de copie différente',409);
        } finally {fclose($in);}
    }

    private static function removeStage(string $stage): void {
        $items=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage,\FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $path=$item->getPathname();
            if ($item->isDir() && !$item->isLink()) rmdir($path);
            else unlink($path);
        }
        rmdir($stage);
    }
}
