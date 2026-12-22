<?php
declare(strict_types=1);
namespace CoproFinance;

use CoproFinance\Connect\GitHubRelease;

/** Réservé à la tâche de l’hébergeur. Aucune extraction globale du ZIP dans le portail. */
final class ReleaseInstaller {
    public function __construct(private readonly string $root,private readonly GitHubRelease $github) {}

    private function inventory(string $path,string $version): array {
        $zip=new \ZipArchive();
        ensure($zip->open($path,\ZipArchive::RDONLY|\ZipArchive::CHECKCONS)===true,'ZIP de mise à jour illisible.');
        $files=$seen=[];
        $total=0;
        try {
            ensure($zip->numFiles<=2000,'Trop de fichiers dans le ZIP.');
            for ($i=0;$i<$zip->numFiles;$i++) {
                $stat=$zip->statIndex($i);
                $name=$stat['name'];
                $key=strtolower($name);
                $total+=$stat['size'];
                ensure($total<=134217728 && $stat['size']<=33554432 && strlen($name)<=240
                    && !isset($seen[$key]) && !str_contains($name,'..')
                    && preg_match('~\A(?:[A-Z]+(?:\.md)?|config/example\.php|public/\.htaccess|(?:app|bin|public|docs|templates|migrations|wordpress-integration)/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)\z~',$name)
                    && !preg_match('~(?:^|/)(?:local\.php|preset\.json|[^/]*\.(?:sqlite|pdf|key|pem|env))$~i',$name),
                    'Entrée inattendue dans le ZIP.');
                ensure($zip->getExternalAttributesIndex($i,$os,$flags)
                    && ($os!==\ZipArchive::OPSYS_UNIX || in_array(($flags>>16)&0170000,[0,0100000],true)),
                    'Lien ou type de fichier interdit.');
                $seen[$key]=true;
                $content=$zip->getFromIndex($i);
                ensure(is_string($content) && strlen($content)===$stat['size'],'Entrée incomplète.');
                if (str_ends_with($name,'.php')) token_get_all($content,TOKEN_PARSE);
                $files[$name]=hash('sha256',$content);
            }
            foreach (['app/version.php','app/bootstrap.php','app/update.lock','public/index.php','bin/update.php'] as $name) {
                ensure(isset($files[$name]),'Distribution incomplète.');
            }
            ensure(trim($zip->getFromName('app/version.php'))==="<?php\ndeclare(strict_types=1);\nreturn '$version';",
                'Version du ZIP différente de la livraison.');
            ksort($files);
            return $files;
        } finally {$zip->close();}
    }

    private function inspectPath(string $file,?string $hash): void {
        $path=$this->root;
        foreach (explode('/',$file) as $part) {
            $path.='/'.$part;
            ensure(!is_link($path),'Lien symbolique détecté. Mise à jour manuelle requise.');
        }
        ensure($hash===null ? !file_exists($path) : is_file($path) && hash_file('sha256',$path)===$hash,
            'Un fichier du portail est absent ou personnalisé. Mise à jour manuelle requise.');
    }

    public function apply(Store $s,string $from,string $to,?string $backupKey,bool $scheduled): void {
        ensure(PHP_SAPI==='cli' && !Updates::docker() && !file_exists($this->root.'/.git')
            && !Environment::get('APP'),'Seule une installation classique du ZIP peut être modifiée.',403);
        ensure(ConnectPlugin::release($from)!==null && ConnectPlugin::release($to)!==null
            && version_compare($to,$from,'>') && (!$scheduled || Updates::compatible($from,$to)),'Version non applicable.');
        $marker=$this->root.'/.copro-updating';
        ensure(!file_exists($marker) && !is_link($marker),'Une mise à jour interrompue nécessite une vérification.',409);
        $tmp=$this->root.'/.copro-stage-'.identifier();
        ensure(mkdir($tmp,0700),'Préparation impossible.');
        $gate=$zip=null;
        $retain=false;
        $moved=$added=$prepared=[];
        try {
            foreach ([$from,$to] as $v) {
                $url=GitHubRelease::REPO."/releases/download/v$v/Copro-Finance-$v.zip";
                $bytes=$this->github->download(false,$url,$v===$from?$from:null);
                ensure(file_put_contents("$tmp/$v.zip",$bytes)===strlen($bytes),'Écriture du paquet impossible.');
                unset($bytes);
            }
            $old=$this->inventory("$tmp/$from.zip",$from);
            $new=$this->inventory("$tmp/$to.zip",$to);
            $schema=static fn(array $files)=>array_filter($files,static fn($name)=>str_starts_with($name,'migrations/'),ARRAY_FILTER_USE_KEY);
            ensure($schema($new)===$schema($old) && $old['app/update.lock']===$new['app/update.lock'],
                'Cette version demande une migration ou une intervention manuelle.');
            $zip=new \ZipArchive();
            ensure($zip->open("$tmp/$to.zip",\ZipArchive::RDONLY)===true,'ZIP indisponible.');
            foreach (array_diff_assoc($new,$old) as $name=>$hash) {
                $file=$tmp.'/new-'.count($prepared);
                $prepared[$name]=$file;
                $bytes=$zip->getFromName($name);
                ensure(is_string($bytes) && file_put_contents($file,$bytes)===strlen($bytes)
                    && hash_file('sha256',$file)===$hash && chmod($file,0644),'Préparation du fichier impossible.');
            }
            $zip->close();
            $zip=null;
            foreach ($old+$new as $name=>$_) $this->inspectPath($name,$old[$name]??null);
            $gate=fopen($this->root.'/app/update.lock','rb');
            ensure($gate && flock($gate,LOCK_EX|LOCK_NB),'Portail occupé. Réessayez plus tard.',409);
            ensure(!$scheduled || Updates::info($s)['automatic'],'Mises à jour automatiques suspendues.');
            Backups::create($s,$backupKey);
            $previous=$this->root.'/.copro-previous.zip';
            ensure(!is_link($previous) && rename("$tmp/$from.zip",$previous),'Conservation du paquet précédent impossible.');
            ensure(file_put_contents($marker,$from."\n".$to."\n",LOCK_EX)!==false,'Mode maintenance inaccessible.');
            try {
                foreach (array_diff_assoc($old,$new) as $name=>$_) {
                    $target=$this->root.'/'.$name;
                    $saved=$tmp.'/old-'.count($moved);
                    ensure(rename($target,$saved),'Remplacement du fichier impossible.');
                    $moved[$target]=$saved;
                }
                foreach ($prepared as $name=>$file) {
                    $target=$this->root.'/'.$name;
                    $dir=dirname($target);
                    ensure(is_dir($dir) || mkdir($dir,0755,true),'Création du dossier impossible.');
                    ensure(rename($file,$target),'Installation du fichier impossible.');
                    $added[]=$target;
                }
                clearstatcache();
                foreach ($new as $name=>$hash) {
                    if ($name!=='app/update.lock') $this->inspectPath($name,$hash);
                }
                ensure(unlink($marker),'Sortie du mode maintenance impossible.');
            } catch (\Throwable $e) {
                $retain=true;
                foreach (array_reverse($added) as $target) ensure(unlink($target),'Restauration manuelle requise.');
                foreach ($moved as $target=>$saved) ensure(rename($saved,$target),'Restauration manuelle requise.');
                ensure(unlink($marker),'Vérifiez le mode maintenance.');
                $retain=false;
                throw $e;
            }
        } finally {
            $zip=null;
            if (is_resource($gate)) fclose($gate);
            if (!$retain) {
                foreach (array_merge($prepared,array_values($moved),["$tmp/$from.zip","$tmp/$to.zip"]) as $file) {
                    if (is_file($file)) unlink($file);
                }
                rmdir($tmp);
            }
        }
    }
}
