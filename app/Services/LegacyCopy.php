<?php
declare(strict_types=1);
namespace CoproFinance;
use PDO;

final class LegacyCopy {
    public static function run(string $from,string $root,bool $copy): array {
        ensure(is_dir($from) && !is_link($from) && realpath($from)!==realpath($root),'Source et destination distinctes requises');
        $dbPath=Vault::child($from,'finance.sqlite');
        $flags=class_exists(\Pdo\Sqlite::class)?[\Pdo\Sqlite::ATTR_OPEN_FLAGS=>\Pdo\Sqlite::OPEN_READONLY]:
            [PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY];
        $db=new PDO('sqlite:'.$dbPath,null,null,$flags);
        ensure($db->query('PRAGMA integrity_check')->fetchColumn()==='ok','Intégrité de la base initiale en défaut');
        $info=['integrity'=>'ok','sqlite'=>$db->query('SELECT sqlite_version()')->fetchColumn(),'php'=>PHP_VERSION,'mode'=>substr(sprintf('%o',fileperms($dbPath)),-4)];
        foreach (['fields'=>['exercise','field','value','rev'],'history'=>['exercise','field','value','author','changed','rev']] as $table=>$columns) {
            ensure(array_column($db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC),'name')===$columns,'Structure de la base initiale inattendue');
            $info[$table]=$db->query("SELECT exercise,count(*) FROM $table GROUP BY exercise")->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        ensure(!$db->query("SELECT 1 FROM sqlite_master WHERE name='schema_migrations'")->fetchColumn(),'Une base d’origine avant migration est attendue');
        $base=Vault::child($from,'exercises',true);
        $files=[];
        foreach (scandir($base) as $year) {
            if (!preg_match('/^\d{4}-\d{4}$/D',$year)) continue;
            $dir=Vault::child($base,$year,true);
            $json=Vault::child($dir,'analyse.json');
            ensure(filesize($json)<=8388608,'Fichier initial trop volumineux');
            $v=decode(file_get_contents($json));
            ensure(is_array($v),'Analyse invalide');
            Migration::validate($v);
            $files["$year/analyse.json"]=$json;
            $info['exercises'][$year]=['sha256'=>hash_file('sha256',$json),'items'=>count($v['items']),'index'=>hash('sha256',encode($v['documents'])),'pdf'=>[]];
            foreach ($v['sources'] as $filename) {
                $file=Vault::child(Vault::child($dir,'documents',true),plain($filename,255));
                $info['exercises'][$year]['pdf'][]=Vault::inspect($file);
                $files["$year/documents/$filename"]=$file;
            }
        }
        ensure($files!==[],'Aucun dossier annuel valide');
        if (!$copy) return $info;
        $folder='candidate-'.identifier();
        $dest=$root.'/'.$folder;
        ensure(mkdir($dest,0700),'Répertoire indisponible');
        $db->exec('VACUUM INTO '.$db->quote($dest.'/finance.sqlite'));
        foreach ($files as $rel=>$file) {
            $to=$dest.'/exercises/'.$rel;
            if (!is_dir(dirname($to))) mkdir(dirname($to),0700,true);
            ensure(!file_exists($to) && copy($file,$to) && hash_file('sha256',$to)===hash_file('sha256',$file),'Copie de pièce incohérente');
        }
        $candidate=new Store($dest);
        foreach (['fields','history'] as $table) {
            $query="SELECT * FROM $table ORDER BY rowid";
            $sourceRows=$db->query($query);
            $destRows=$candidate->db->query($query);
            while (($row=$sourceRows->fetch(PDO::FETCH_NUM))!==false) ensure($row===$destRows->fetch(PDO::FETCH_NUM),'Écart source et copie');
            ensure($destRows->fetch()===false,'Lignes supplémentaires');
        }
        $info['dryRun']=Migration::run($candidate,true);
        $info['directory']=$folder;
        return $info;
    }
}
