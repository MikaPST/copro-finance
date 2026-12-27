<?php
declare(strict_types=1);
namespace CoproFinance;

use CoproFinance\Connect\GitHubRelease;

/** Moteur commun à la ligne de commande et au parcours web administrateur. */
final class ReleaseInstaller {
    public function __construct(private readonly string $root,private readonly GitHubRelease $github,
        private readonly ?\Closure $report=null) {}

    /** Capturer aussi le PHP du portail si un autre interpréteur exécutera la demande en arrière-plan. */
    public static function runtime(): array {
        return ['php'=>PHP_VERSION,'bits'=>PHP_INT_SIZE*8,'extensions'=>array_map('strtolower',get_loaded_extensions())];
    }

    /** Lire les exigences sans charger ni exécuter le code cible. Refuser les formats inconnus. */
    private static function requirements(\ZipArchive $zip,Store $s,string $from,?array $webRuntime): void {
        $message='Prérequis de la version cible non satisfaits. Consultez le guide de mise à jour.';
        $raw=$zip->getFromName('app/update.json',8193);
        $spec=is_string($raw) && strlen($raw)<=8192?json_decode($raw,true,6):null;
        ensure(is_array($spec) && count($spec)===6 && ($spec['format']??null)===1 && ($spec['inPlace']??null)===true
            && ConnectPlugin::release($spec['minimumFrom']??null) && version_compare($from,$spec['minimumFrom'],'>=')
            && ConnectPlugin::release($spec['minimumPhp']??null)
            && is_array($spec['extensions']??null) && array_is_list($spec['extensions'])
            && is_array($spec['engines']??null) && array_is_list($spec['engines'])
            && in_array($s->isMaria()?'mariadb':'sqlite',$spec['engines'],true),
            $message,422,['update'=>'incompatible']);
        $extensions=$spec['extensions'];
        if ($s->isMaria()) $extensions[]='pdo_mysql';
        foreach (array_merge([self::runtime()],$webRuntime===null?[]:[$webRuntime]) as $runtime) {
            ensure(($runtime['bits']??null)===64 && is_string($runtime['php']??null)
                && version_compare($runtime['php'],$spec['minimumPhp'],'>=') && is_array($runtime['extensions']??null),
                $message,422,['update'=>'incompatible']);
            foreach ($extensions as $ext) {
                ensure(is_string($ext) && in_array($ext,$runtime['extensions'],true),$message,422,['update'=>'incompatible']);
            }
        }
    }

    /** Les deux paquets et la base active doivent correspondre avant la sauvegarde. */
    private static function checkSchema(Store $s,array $old,array $new): void {
        $schema=static fn(array $files)=>array_filter($files,static fn($name)=>str_starts_with($name,'migrations/'),ARRAY_FILTER_USE_KEY);
        $migrations=$schema($old);
        $prefix=$s->isMaria()?'migrations/mariadb/':'migrations/';
        $expected=[];
        foreach ($migrations as $path=>$_) {
            if (dirname($path).'/'===$prefix && preg_match('/\A[0-9]{3}\.sql\z/',basename($path))) $expected[]=basename($path);
        }
        ensure($expected && $schema($new)===$migrations && $old['app/update.lock']===$new['app/update.lock']
            && $s->hasTable('schema_migrations')
            && array_column($s->all('SELECT version FROM schema_migrations ORDER BY version'),'version')===$expected,
            'Cette version demande une migration ou une intervention manuelle.',422,['update'=>'migration']);
    }

    public static function webIssue(): string {
        $reason=Installer::prerequisiteError();
        if ($reason!=='') return $reason;
        if (!extension_loaded('curl') || !function_exists('curl_init')) return 'Activez cURL pour contacter GitHub.';
        if (ini_get('opcache.enable') && !ini_get('opcache.validate_timestamps') && !function_exists('opcache_invalidate')) {
            return 'Le cache PHP ne permet pas de recharger les fichiers.';
        }
        foreach (['','/app','/public','/public/assets','/bin'] as $dir) {
            if (!is_writable(dirname(__DIR__,2).$dir)) return 'Le compte du serveur web ne peut pas modifier le portail.';
        }
        return '';
    }

    private function fetch(string $v,bool $installed,?string $approvedDigest): string {
        ensure(ConnectPlugin::release($v)!==null,'Version invalide.');
        $url=GitHubRelease::REPO."/releases/download/v$v/Copro-Finance-$v.zip";
        $bytes=$this->github->download(false,$url,$installed?$v:null);
        if (!$installed && $approvedDigest!==null) {
            ensure(hash_equals($approvedDigest,hash('sha256',$bytes)),
                'Le paquet a changé depuis la vérification. Vérifiez à nouveau la version.',409,['update'=>'changed']);
        }
        return $bytes;
    }

    private static function cache(Store $s,string $id,bool $installed): string {
        ensure(preg_match('/\A[a-f0-9]{32}\z/',$id)===1,'Demande invalide.');
        return $s->root.'/.portal-update-'.$id.($installed?'-base.zip':'-target.zip');
    }

    /** Un seul téléchargement par requête. Seul le serveur détermine le fichier et sa destination privée. */
    public function prepare(Store $s,array $job,bool $installed): string {
        $bytes=$this->fetch($installed?$job['from']:$job['to'],$installed,$job['digest']);
        $file=self::cache($s,$job['id'],$installed);
        ensure(!is_link($file) && file_put_contents($file,$bytes,LOCK_EX)===strlen($bytes),
            'Écriture du paquet impossible.',503,['update'=>'storage']);
        return hash('sha256',$bytes);
    }

    public static function discard(Store $s,array $job): void {
        if (($job['mode']??null)!=='web') return;
        foreach ([true,false] as $installed) {
            $file=self::cache($s,$job['id'],$installed);
            if (is_file($file) && !is_link($file)) unlink($file);
        }
    }

    public function installWeb(Store $s,Identity $admin,array $job,?string $backupKey,mixed $gate,callable $progress): void {
        $admin->administrator();
        ensure($this->root===dirname(__DIR__,2) && is_resource($gate) && ($job['mode']??null)==='web'
            && $job['status']==='packagesReady' && $job['from']===Updates::current()
            && preg_match('/\A[a-f0-9]{64}\z/',$job['digest']??'') && preg_match('/\A[a-f0-9]{64}\z/',$job['baseDigest']??''),
            'Préparation incomplète.',409);
        $this->replace($s,$job['from'],$job['to'],$backupKey,false,$job['digest'],$progress,$job,$gate);
    }

    public function installWorker(Store $s,array $job,?string $backupKey,callable $progress): void {
        ensure(PHP_SAPI==='cli' && $this->root===dirname(__DIR__,2) && ($job['mode']??null)==='worker'
            && ($job['status']??null)==='checking' && ($job['from']??null)===Updates::current()
            && is_array($job['runtime']??null) && Updates::approved($job),'Demande de maintenance incomplète.',409);
        $this->replace($s,$job['from'],$job['to'],$backupKey,false,$job['digest'],$progress,$job);
    }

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
                if (str_ends_with($name,'.php')) {
                    try {token_get_all($content,TOKEN_PARSE);}
                    catch (\ParseError) {throw new Problem(422,'Fichier PHP incompatible avec le serveur.',['update'=>'incompatible']);}
                }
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
            ensure(!is_link($path),'Lien symbolique détecté. Mise à jour manuelle requise.',422,['update'=>'customized']);
        }
        ensure($hash===null ? !file_exists($path) : is_file($path) && hash_file('sha256',$path)===$hash,
            'Un fichier du portail est absent ou personnalisé. Mise à jour manuelle requise.',422,['update'=>'customized']);
    }

    public function apply(Store $s,string $from,string $to,?string $backupKey,bool $scheduled,
        ?string $approvedDigest=null,?callable $progress=null): void {
        ensure(PHP_SAPI==='cli','Commande réservée à l’hébergeur.',403);
        $this->replace($s,$from,$to,$backupKey,$scheduled,$approvedDigest,$progress);
    }

    private function replace(Store $s,string $from,string $to,?string $backupKey,bool $scheduled,
        ?string $approvedDigest,?callable $progress,?array $request=null,mixed $sharedGate=null): void {
        ensure(!Updates::docker() && !file_exists($this->root.'/.git')
            && !Environment::get('APP'),'Seule une installation classique du ZIP peut être modifiée.',403);
        $web=$sharedGate!==null?$request:null;
        ensure(ConnectPlugin::release($from)!==null && ConnectPlugin::release($to)!==null
            && version_compare($to,$from,'>') && (!$scheduled || Updates::compatible($from,$to))
            && ($request!==null
                ? (Updates::approved($request) && $request['from']===$from && $request['to']===$to && $request['digest']===$approvedDigest)
                : ($approvedDigest===null || Updates::compatible($from,$to))),
            'Version non applicable.');
        $marker=$this->root.'/.copro-updating';
        ensure(!file_exists($marker) && !is_link($marker),'Une mise à jour interrompue nécessite une vérification.',409);
        $tmp=$this->root.'/.copro-stage-'.identifier();
        ensure(mkdir($tmp,0700),'Préparation impossible.');
        $gate=null;
        $retain=false;
        $moved=$added=$prepared=[];
        try {
            foreach ([$from,$to] as $v) {
                if ($web!==null) {
                    $cache=self::cache($s,$web['id'],$v===$from);
                    $expected=$v===$from?$web['baseDigest']:$approvedDigest;
                    ensure(!is_link($cache) && is_file($cache) && filesize($cache)<=33554432
                        && copy($cache,"$tmp/$v.zip") && hash_file('sha256',"$tmp/$v.zip")===$expected,
                        'Le fichier préparé a changé. Vérifiez la version.',409,['update'=>'changed']);
                } else {
                    $bytes=$this->fetch($v,$v===$from,$approvedDigest);
                    ensure(file_put_contents("$tmp/$v.zip",$bytes)===strlen($bytes),'Écriture du paquet impossible.');
                    unset($bytes);
                }
            }
            $old=$this->inventory("$tmp/$from.zip",$from);
            $new=$this->inventory("$tmp/$to.zip",$to);
            self::checkSchema($s,$old,$new);
            if ($this->report) ($this->report)('preparing');
            $zip=new \ZipArchive();
            ensure($zip->open("$tmp/$to.zip",\ZipArchive::RDONLY)===true,'ZIP indisponible.');
            // Une exception peut conserver le ZIP dans sa trace et empêcher son retrait sous Windows.
            try {
                self::requirements($zip,$s,$from,$request['runtime']??null);
                foreach (array_diff_assoc($new,$old) as $name=>$hash) {
                    $file=$tmp.'/new-'.count($prepared);
                    $prepared[$name]=$file;
                    $bytes=$zip->getFromName($name);
                    ensure(is_string($bytes) && file_put_contents($file,$bytes)===strlen($bytes)
                        && hash_file('sha256',$file)===$hash && chmod($file,0644),'Préparation du fichier impossible.');
                }
            } finally {$zip->close();}
            foreach ($old+$new as $name=>$_) $this->inspectPath($name,$old[$name]??null);
            // Le POST conserve le verrou de maintenance CLI pendant toute la conversion.
            if ($sharedGate!==null) ensure(flock($sharedGate,LOCK_UN),'Portail occupé.',409);
            $gate=$sharedGate??fopen($this->root.'/app/update.lock','rb');
            // Laisser finir une requête de suivi sans bloquer les nouveaux lecteurs indéfiniment.
            $deadline=microtime(true)+($approvedDigest!==null?8:0);
            while (!$gate || !flock($gate,LOCK_EX|LOCK_NB)) {
                ensure($gate && microtime(true)<$deadline,'Portail occupé. Réessayez plus tard.',409,['update'=>'occupied']);
                usleep(100000);
            }
            ensure(!$scheduled || Updates::info($s)['automatic'],'Mises à jour automatiques suspendues.');
            ensure(!file_exists($marker) && !is_link($marker),'Vérification manuelle nécessaire.',409);
            if ($web!==null) {
                if (function_exists('ignore_user_abort')) ignore_user_abort(true);
                if (function_exists('set_time_limit')) @set_time_limit(300);
            }
            if ($progress) $progress('backup');
            $backup=Backups::create($s,$backupKey,progress:$this->report);
            if ($progress) $progress('replacing',$backup['file']);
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
                    if (!is_dir($dir)) {
                        // Le serveur HTTP doit pouvoir traverser les nouveaux dossiers publics.
                        $mask=umask(str_starts_with($name,'public/')?0022:0077);
                        try {ensure(mkdir($dir,0755,true),'Création du dossier impossible.');}
                        finally {umask($mask);}
                    }
                    ensure(rename($file,$target),'Installation du fichier impossible.');
                    $added[]=$target;
                }
                clearstatcache();
                if ($this->report) ($this->report)('verifyingInstall');
                foreach ($new as $name=>$hash) {
                    if ($name!=='app/update.lock') $this->inspectPath($name,$hash);
                }
                if (function_exists('opcache_invalidate')) {
                    foreach (array_keys($moved) as $path) {
                        if (str_ends_with($path,'.php')) @opcache_invalidate($path,true);
                    }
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
            if (is_resource($gate) && $sharedGate===null) fclose($gate);
            if (!$retain) {
                foreach (array_merge($prepared,array_values($moved),["$tmp/$from.zip","$tmp/$to.zip"]) as $file) {
                    if (is_file($file)) unlink($file);
                }
                rmdir($tmp);
            }
        }
    }
}
