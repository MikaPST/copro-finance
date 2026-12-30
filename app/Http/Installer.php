<?php
declare(strict_types=1);
namespace CoproFinance;

/** Première installation uniquement. Le code est fourni hors du répertoire web. */
final class Installer {
    public static function path(): string {
        return Environment::get('CONFIG') ?: dirname(__DIR__,2).'/config/local.php';
    }
    private static function docker(): bool {return Environment::get('DOCKER')==='1';}
    public static function dockerLoopback(): bool {
        $url=Environment::get('PORTAL')?:'';
        return self::docker() && Environment::lanOrigin()===null && preg_match('~^http://127\.0\.0\.1:[1-9]\d{0,4}$~D',$url)===1
            && $url==='http://'.($_SERVER['HTTP_HOST']??'') && empty($_SERVER['HTTPS']);
    }
    public static function dockerLan(): bool {
        $origin=Environment::lanOrigin();
        if ($origin===null || !empty($_SERVER['HTTPS']) || $origin!=='http://'.($_SERVER['HTTP_HOST']??'')) return false;
        // Seul le pair TCP est pris en compte. Un proxy doit aussi filtrer ses propres clients.
        $peer=$_SERVER['REMOTE_ADDR']??'';
        return $peer==='127.0.0.1' || Environment::privateIPv4($peer);
    }
    private static function keyFile(): string {
        return Environment::get('INSTALL_TOKEN_FILE') ?: dirname(self::path()).'/installation.key';
    }
    public static function readSecret(string $path): string {
        $raw=$path!=='' && is_file($path)?@file_get_contents($path,false,null,0,1025):false;
        ensure(is_string($raw) && strlen($raw)<=1024,
            'Le fichier de secret est absent ou illisible.',503);
        $value=rtrim($raw,"\r\n");
        ensure($value!=='' && !preg_match('/[\r\n\x00]/',$value),'Le fichier de secret est invalide.',503);
        return $value;
    }
    private static function privateDir(string $dir): string {
        $path=realpath($dir);
        $public=realpath(PHP_SAPI==='cli'?dirname(__DIR__,2).'/public':$_SERVER['DOCUMENT_ROOT']);
        ensure($public!==false && $path!==false && is_dir($path) && !is_link($dir) &&
            !str_starts_with(strtolower($path.DIRECTORY_SEPARATOR),strtolower($public.DIRECTORY_SEPARATOR)),
            'Un dossier privé hors du site public est nécessaire.',503);
        return $path;
    }
    private static function fresh(): void {
        $path=self::path();
        clearstatcache();
        ensure(!file_exists($path) && !is_link($path) && !file_exists($path.'.installed')
            && !file_exists($path.'.pending'),'Installation déjà effectuée ou interrompue. Vérifiez la configuration privée avant toute reprise.',409);
        self::privateDir(dirname($path));
    }
    private static function probe(string $dir): void {
        $file=$dir.'/.probe-'.identifier();
        $fp=@fopen($file,'xb');
        ensure((bool)$fp,'Vérifiez les droits d’écriture dans les dossiers privés.',503);
        try {
            ensure(flock($fp,LOCK_EX|LOCK_NB) && fwrite($fp,'1')===1 && fflush($fp),
                'Le stockage privé doit permettre l’écriture et le verrouillage des fichiers.',503);
        } finally {fclose($fp);unlink($file);}
    }
    private static function storage(bool $prepare=false): string {
        $dir=Environment::get('STORAGE') ?: dirname(self::path()).'/storage';
        if (!file_exists($dir) && $prepare) {
            self::privateDir(dirname($dir));
            ensure(mkdir($dir,0700),'Impossible de préparer le stockage privé.',503);
        }
        $dir=self::privateDir($dir);
        ensure(array_diff(scandir($dir)?:['?'],['.','..'])===[],
            'Le dossier de données doit être privé, accessible et vide. Aucune donnée existante ne sera remplacée.',409);
        self::probe($dir);
        return $dir;
    }
    public static function prepare(): string {
        ensure(PHP_SAPI==='cli' && !Environment::get('INSTALL_TOKEN_FILE'),'Le code est fourni par l’hébergement.',403);
        self::fresh();
        self::storage(true);
        $key=bin2hex(random_bytes(24));
        self::writeOnce(self::keyFile(),$key."\n");
        return $key;
    }
    private static function writeOnce(string $file,#[\SensitiveParameter] string $value): void {
        $fp=@fopen($file,'xb');
        ensure($fp!==false,'Fichier privé déjà présent ou inaccessible. Aucun fichier remplacé.',409);
        try {
            ensure(fwrite($fp,$value)===strlen($value) && fflush($fp) && fsync($fp),'Écriture privée incomplète.',503);
        } finally {fclose($fp);}
    }
    private static function origin(): string {
        $host=strtolower($_SERVER['HTTP_HOST']??'');
        $local=PHP_SAPI==='cli-server' && ($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1'
            && ($_SERVER['SERVER_NAME']??'')==='127.0.0.1' && $host==='127.0.0.1:'.($_SERVER['SERVER_PORT']??'');
        $tls=in_array(strtolower($_SERVER['HTTPS']??''),['on','1'],true);
        ensure(($tls && preg_match('~^[a-z0-9.-]+$~D',$host)) || $local || self::dockerLoopback() || self::dockerLan(),
            self::docker()?'Ouvrez le portail à son adresse HTTPS ou à l’adresse HTTP locale autorisée dans Docker.':
                'Ouvrez l’assistant sur l’adresse HTTPS du portail.',403);
        $origin=($tls?'https://':'http://').$host;
        if ($fixed=Environment::lanOrigin()??Environment::get('PORTAL')) ensure($origin===rtrim($fixed,'/'),'Adresse du portail incorrecte.',403);
        return $origin;
    }
    private static function fixed(): string {
        $driver=self::docker()?(Environment::get('DB_DRIVER')?:''):'';
        ensure(in_array($driver,['','sqlite','mariadb'],true),'Moteur Docker non pris en charge.',503);
        return $driver;
    }
    // Les sauvegardes utilisent SQLite même sur une installation MariaDB.
    public static function prerequisiteError(): string {
        if (PHP_VERSION_ID<80500 || PHP_INT_SIZE!==8) return 'PHP 8.5 en 64 bits est requis.';
        foreach (['pdo_sqlite','mbstring','sodium','zip','fileinfo'] as $ext)
            if (!extension_loaded($ext)) return "Extension PHP manquante · $ext";
        return '';
    }
    public static function serve(): void {
        I18n::use(I18n::detect($_SERVER['HTTP_ACCEPT_LANGUAGE']??''));
        self::fresh();
        $portal=self::origin();
        $get=$_SERVER['REQUEST_METHOD']==='GET';
        $action=$_GET['action']??'';
        $secure=str_starts_with($portal,'https://');
        $lan=self::dockerLan();
        $cookie=($secure?'__Host-':'').'ofInstall'.($lan?'Lan'.(parse_url($portal,PHP_URL_PORT)??80):'');
        $localeCookie=$cookie.'Locale';
        $flags=['path'=>'/','samesite'=>'Strict','secure'=>$secure,'httponly'=>true];
        if ($get && $action==='') {
            ensure(in_array(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH),['/','/index.php'],true),'Ressource introuvable.',404);
            $existing=$_COOKIE[$cookie]??'';
            $csrf=is_string($existing) && preg_match('/^[0-9a-f]{64}$/D',$existing)?$existing:bin2hex(random_bytes(32));
            setcookie($cookie,$csrf,$flags);
            $setup=['csrf'=>$csrf,'portal'=>$portal,'docker'=>self::docker(),'lan'=>$lan,'driver'=>self::fixed(),
                'prerequisiteError'=>self::prerequisiteError(),
                'desktop'=>PHP_SAPI==='cli-server' && (bool)getenv('COPRO_DESKTOP_HELP'),
                'externalKey'=>(bool)Environment::get('INSTALL_TOKEN_FILE'),
                'storage'=>'Les PDF et les paramètres sont conservés hors du dossier public.','hasMysql'=>extension_loaded('pdo_mysql')];
            header('Content-Type: text/html; charset=UTF-8');
            require dirname(__DIR__).'/Views/install.php';
            return;
        }
        if ($get && $secure && $action==='oidcCallback') {
            // Préférence de présentation uniquement. Le retour WordPress ne transmet pas le cookie Strict du formulaire.
            if (I18n::valid($_COOKIE[$localeCookie]??null)) {
                I18n::use($_COOKIE[$localeCookie]);
                setcookie($localeCookie,'',$flags+['expires'=>1]);
            }
            self::privateDir(dirname(self::keyFile()));
            $login=['screen'=>'verification','message'=>'','error'=>''];
            try {
                (new OidcFlow($portal,self::readSecret(self::keyFile()),true,dirname(self::path())))->finish();
                $login['message']='Compte administrateur vérifié. Fermez cet onglet pour revenir à l’assistant.';
            } catch (Problem $e) {
                http_response_code($e->getCode());
                $login['error']=I18n::t($e->getMessage()).' '.I18n::t('Fermez cet onglet et reprenez dans l’assistant.');
            }
            header('Content-Type: text/html; charset=UTF-8');
            require dirname(__DIR__).'/Views/login.php';
            return;
        }
        $connect=in_array($action,['installOidcStart','installOidcStatus','installOidcPlugin'],true);
        ensure($_SERVER['REQUEST_METHOD']==='POST' && ($connect || in_array($action,['installCheck','installApply'],true)),'Première installation requise.',403);
        ensure(($_SERVER['HTTP_ORIGIN']??'')===$portal && ($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')==='same-origin',
            'La demande doit provenir du portail.',403);
        ensure(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))==='application/json','Format JSON attendu.',415);
        $raw=file_get_contents('php://input',false,null,0,16385);
        ensure(is_string($raw) && strlen($raw)<=16384,'Demande trop volumineuse.',413);
        $p=decode($raw);
        ensure(is_array($p) && is_string($p['csrf']??null) && strlen($p['csrf'])===64 &&
            hash_equals($_COOKIE[$cookie]??'',$p['csrf']),'L’assistant a expiré. Rechargez la page.',403);
        $locale=array_key_exists('locale',$p)?$p['locale']:'fr';
        ensure(I18n::valid($locale),'Langue du portail non prise en charge.',422);
        I18n::use($locale);
        $keyFile=self::keyFile();
        self::privateDir(dirname($keyFile));
        ensure(is_file($keyFile),'Le fichier du code d’installation est absent. Ouvrez l’aide à côté du champ pour le préparer.',503,['field'=>'token']);
        $secret=self::readSecret($keyFile);
        ensure(strlen($secret)>=32 && strlen($secret)<=128 && is_string($p['token']??null)
            && hash_equals($secret,trim($p['token'])),'Code d’installation incorrect.',403,['field'=>'token']);
        $mode=$p['auth_mode']??null;
        ensure(in_array($mode,Access::MODES,true),
            'Choisissez les comptes locaux ou WordPress avec Copro Finance Connect.',422);
        $flow=null;
        $identity=null;
        if ($connect || $mode==='wordpress_oidc') {
            try {
                ensure($secure && $mode==='wordpress_oidc' && ($p['portal']??null)===$portal,
                    'Ouvrez le portail à son adresse HTTPS pour connecter WordPress.',403);
                if ($action==='installOidcPlugin') {
                    $blob=ConnectPlugin::archive(plain($p['oidc_issuer']??null,513),$portal);
                    ob_clean();
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="copro-finance-connect.zip"');
                    echo $blob;
                    return;
                }
                $settings=OidcFlow::parameters($p);
                $flow=new OidcFlow($portal,$secret,true,dirname(self::path()));
                if ($connect) {
                    $data=$action==='installOidcStart'?['authorize'=>$flow->begin($settings,$p['csrf'])]
                        :$flow->receipt($settings,$p['csrf'],false);
                    if ($action==='installOidcStart') setcookie($localeCookie,$locale,
                        ['path'=>'/','samesite'=>'Lax','secure'=>true,'httponly'=>true,'expires'=>time()+300]);
                    header('Content-Type: application/json; charset=UTF-8');
                    echo encode(['ok'=>true]+$data);
                    return;
                }
                $flow->receipt($settings,$p['csrf'],true,$identity);
            } catch (Problem $e) {
                throw new Problem($e->getCode(),$e->getMessage(),['field'=>'oidc']);
            }
        }
        $apply=$action==='installApply';
        ensure(($p['confirm']??false)===$apply,'Confirmez les réglages avant l’installation.');
        unset($p['confirm'],$p['token']);
        ksort($p);
        $signed=encode($p);
        $proofName=$cookie.'Review';
        if ($apply) {
            [$until,$tag]=array_pad(explode('.',$_COOKIE[$proofName]??'',2),2,'');
            ensure(ctype_digit($until) && (int)$until>=time() && hash_equals(hash_hmac('sha256',$until.'.'.$signed,$secret),$tag),
                'Ces réglages doivent être revérifiés. Revenez à l’étape précédente.',409);
        }
        $lockPath=self::path().'.lock';
        ensure(!is_link($lockPath),'Verrou indisponible.',503);
        $lock=fopen($lockPath,'c');
        ensure($lock && flock($lock,LOCK_EX|LOCK_NB),'Une autre installation est en cours.',409);
        try {
            self::fresh();
            $reply=self::check($p,$portal,$apply,$identity);
            if ($apply) {
                try {$flow?->clear();} catch (\Throwable) { /* La preuve expire et l’assistant est déjà verrouillé. */ }
                setcookie($cookie,'',$flags+['expires'=>1]);
                setcookie($proofName,'',$flags+['expires'=>1]);
                if (!Environment::get('INSTALL_TOKEN_FILE')) @unlink($keyFile);
            } else {
                $until=time()+600;
                setcookie($proofName,$until.'.'.hash_hmac('sha256',$until.'.'.$signed,$secret),$flags+['expires'=>$until]);
            }
        } finally {flock($lock,LOCK_UN);fclose($lock);}
        ob_clean();
        header('Content-Type: application/json; charset=UTF-8');
        echo encode($reply);
    }
    private static function database(#[\SensitiveParameter] array $p): array {
        $driver=$p['driver']??'';
        $hosting=$p['hosting']??'';
        ensure(self::docker()?$hosting==='docker':in_array($hosting,['light','shared'],true),'Mode d’installation incompatible.');
        ensure(in_array($driver,['sqlite','mariadb'],true) && (!self::fixed() || self::fixed()===$driver)
            && ($hosting==='docker' || ($hosting==='light')===($driver==='sqlite')),'Choix de base incompatible avec le mode d’installation.');
        $db=['driver'=>$driver];
        if ($driver==='sqlite') return $db;
        ensure(extension_loaded('pdo_mysql'),'L’extension pdo_mysql est nécessaire pour MariaDB.',503);
        if (self::fixed()) {
            $db+=['host'=>Environment::get('DB_HOST'),'port'=>Environment::get('DB_PORT')?:'3306',
                'name'=>Environment::get('DB_NAME'),'user'=>Environment::get('DB_USER'),
                'password_file'=>Environment::get('DB_PASSWORD_FILE')];
            ensure(is_string($db['password_file']),'Le secret MariaDB du conteneur est manquant.',503);
        } else {
            foreach (['host','port','name','user','password'] as $k) $db[$k]=$p[$k]??'';
            plain($db['password'],512);
            if (!empty($p['ca'])) {
                $ca=realpath(plain($p['ca'],1024));
                ensure($ca && is_file($ca) && is_readable($ca),'Certificat d’autorité MariaDB indisponible.');
                $db['ca']=$ca;
            }
        }
        ensure(is_string($db['host']) && preg_match('/^[a-z0-9_.-]{1,253}$/iD',$db['host'])
            && is_string($db['name']) && preg_match('/^[a-z0-9_-]{1,64}$/iD',$db['name']),'Hôte ou nom de base MariaDB incorrect.');
        ensure(is_string($db['user']) && preg_match('/^[a-z0-9_.@-]{1,80}$/iD',$db['user']) && strtolower($db['user'])!=='root',
            'Utilisez un compte MariaDB dédié à la résidence.');
        $db['port']=filter_var($db['port'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        ensure(is_int($db['port']),'Port MariaDB incorrect.');
        return $db;
    }
    private static function check(#[\SensitiveParameter] array $p,string $portal,bool $apply,?array $identity=null): array {
        ensure(is_string($p['portal']??null) && rtrim($p['portal'],'/')===$portal,'L’adresse doit correspondre au portail actuellement ouvert.');
        $error=self::prerequisiteError();
        ensure($error==='',$error,503);
        $root=self::storage(true);
        $db=self::database($p);
        $cfg=['storage'=>$root,'database'=>$db,'auth_mode'=>$p['auth_mode']??null,'portal'=>$portal,
              'mail'=>false,'mcp_destinations'=>[],'backup_public_key'=>null,'mailer_autoload'=>null];
        $mode=Access::mode($cfg);
        if ($mode==='local') {
            ensure(is_string($p['admin_password']??null) && $p['admin_password']===($p['admin_confirm']??null),'Vérifiez les deux mots de passe.');
            $first=array_key_exists('admin_first_name',$p)?trim(plain($p['admin_first_name'],400)):null;
            $name=($first!==null?$first.' ':'').trim(plain($p['admin_name']??null,400));
            LocalAccounts::validateAdmin(plain($p['admin_email']??null,254),$name,$p['admin_password']);
        } else $cfg['oidc']=OidcFlow::parameters($p);
        $checks=['PHP et extensions disponibles','Stockage privé et vide',
            $mode==='local'?'Coordonnées du premier administrateur vérifiées':'Compte administrateur vérifié avec Copro Finance Connect'];
        $maria=$db['driver']==='mariadb';
        $store=null;
        if ($maria) {
            if (isset($db['password_file'])) $db['password']=self::readSecret($db['password_file']);
            try {
                $store=new Store($root,true,false,$db);
                $store->ensureEmpty();
                $checks[]='MariaDB disponible · Base dédiée vide et droits vérifiés';
            } catch (\PDOException) {throw new Problem(422,'Connexion à MariaDB impossible. Vérifiez l’hôte, les identifiants, les droits et le certificat.');}
        } else $checks[]='SQLite disponible · Nouveau fichier privé';
        if ($apply) {
            $path=self::path();
            $pending=$path.'.pending';
            // Le marqueur persiste en cas d'interruption, même si le serveur perd sa configuration.
            self::writeOnce($pending,"<?php\nreturn ".var_export($cfg,true).";\n");
            if ($maria) $store->installSchema();
            else {
                $store=new Store($root,true);
                $store->installSchema();
            }
            $principalId=$mode==='local'?LocalAccounts::installAdmin($store,$p['admin_email'],$name,$p['admin_password'],$first):0;
            if ($mode==='wordpress_oidc' && ($identity['authority']??null)==='principal') {
                WordPressAuthority::install($store,$cfg['oidc']['issuer'],$identity);
            }
            Language::install($root,$p['locale']??'fr',$principalId);
            $store->audit('',null,'installation',$mode.' · '.$db['driver']);
            self::writeOnce($path.'.installed',now()."\n");
            ensure(!file_exists($path) && !is_link($path) && rename($pending,$path),'Configuration non activée. Vérifiez les fichiers privés.',503);
        }
        return ['ok'=>true,'checks'=>array_map(I18n::t(...),$checks),'portal'=>$portal];
    }
}
