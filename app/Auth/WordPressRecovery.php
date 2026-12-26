<?php
declare(strict_types=1);
namespace CoproFinance;

/** Rétablir uniquement le client du même WordPress. Aucune création de compte ou de session. */
final class WordPressRecovery {
    private const EXPIRED='Code de réparation absent, incorrect ou expiré. Vérifiez le fichier sur le serveur ou générez un nouveau code.';
    private const CHANGED='La configuration a changé ou a été personnalisée. Vérifiez le fichier privé avant de poursuivre.';
    private const ADMIN='Recommencez avec un administrateur déjà connecté à ce portail avant la coupure et autorisé dans WordPress.';
    private const FILE_ERROR='Impossible de mettre à jour la configuration privée. Vérifiez les droits du dossier sur le serveur.';
    private const TTL=900;

    public function __construct(private readonly Store $store, #[\SensitiveParameter] private readonly array $cfg) {}

    private static function file(): string {
        return dirname(Installer::path()).'/wordpress-repair.key';
    }

    private static function code(): ?string {
        $path=self::file();
        clearstatcache(true,$path);
        if (!is_file($path) || is_link($path)) return null;
        $made=@filemtime($path);
        if (!$made || $made>time() || $made+self::TTL<=time()) return null;
        $code=rtrim((string)@file_get_contents($path,false,null,0,100),"\r\n");
        return preg_match('/^[a-zA-Z0-9]{32,64}$/D',$code)?$code:null;
    }

    public static function ready(): bool {return self::code()!==null;}

    private static function locked(callable $fn): mixed {
        $path=Installer::path().'.lock';
        $fp=!is_link($path)?@fopen($path,'c'):false;
        ensure((bool)$fp,self::FILE_ERROR,503);
        try {
            ensure(flock($fp,LOCK_EX|LOCK_NB),'Une opération est déjà en cours. Réessayez dans quelques instants.',409);
            return $fn();
        } finally {fclose($fp);}
    }

    /** Fichiers temporaires créés exclusivement dans le dossier privé, jamais dans la racine publique. */
    private static function replace(string $dest,#[\SensitiveParameter] string $bytes): void {
        $tmp=$dest.'.'.identifier().'.tmp';
        $fp=@fopen($tmp,'xb');
        ensure((bool)$fp,self::FILE_ERROR,503);
        try {
            try {
                ensure(fwrite($fp,$bytes)===strlen($bytes) && fflush($fp) && fsync($fp),self::FILE_ERROR,503);
            } finally {fclose($fp);}
            ensure(!is_link($dest) && @rename($tmp,$dest),self::FILE_ERROR,503);
        } finally {if (is_file($tmp)) @unlink($tmp);}
    }

    public static function prepare(): string {
        ensure(PHP_SAPI==='cli','Accès réservé à la console.',403);
        $cfg=configuration();
        ensure(Access::mode($cfg)==='wordpress_oidc','Ce portail utilise des comptes locaux.');
        self::original($cfg);
        return self::locked(static function() {
            $code=bin2hex(random_bytes(16));
            self::replace(self::file(),$code."\n");
            return $code;
        });
    }

    private static function render(#[\SensitiveParameter] array $values): string {
        return "<?php\nreturn ".var_export($values,true).";\n";
    }

    /** Ne jamais sérialiser le mot de passe lu depuis un secret Docker ou réécrire un fichier PHP personnalisé. */
    private static function original(#[\SensitiveParameter] array $cfg): array {
        $path=Installer::path();
        $dir=realpath(dirname($path));
        $web=realpath(PHP_SAPI==='cli'?($cfg['public']??dirname(__DIR__,2).'/public'):$_SERVER['DOCUMENT_ROOT']);
        ensure($dir && $web && !is_link($path) && !is_link(dirname($path))
            && !str_starts_with(strtolower($dir.DIRECTORY_SEPARATOR),strtolower($web.DIRECTORY_SEPARATOR)),self::CHANGED,409);
        $original=require $path;
        ensure(is_array($original) && ($original['auth_mode']??null)==='wordpress_oidc'
            && ($original['oidc']??null)===$cfg['oidc'] && ($original['portal']??null)===$cfg['portal']
            && @file_get_contents($path)===self::render($original),self::CHANGED,409);
        return $original;
    }

    private function stamp(#[\SensitiveParameter] array $settings): string {
        $code=self::code();
        ensure($code!==null,self::EXPIRED,403);
        $original=self::original($this->cfg);
        ensure($settings['issuer']===$original['oidc']['issuer'],'Le site WordPress doit rester le même.',403);
        return hash_hmac('sha256',self::render($original).encode($settings),$code);
    }

    public function start(OidcFlow $flow): string {
        ensure($_SERVER['REQUEST_METHOD']==='POST' && ($_SERVER['CONTENT_TYPE']??'')==='application/x-www-form-urlencoded'
            && (int)($_SERVER['CONTENT_LENGTH']??0)<=2048,'Formulaire invalide.',400);
        $code=self::code();
        ensure($code!==null && is_string($_POST['repair_code']??null) && hash_equals($code,trim($_POST['repair_code'])),self::EXPIRED,403);
        $old=$this->cfg['oidc'];
        $settings=OidcClient::settings(['issuer'=>$old['issuer'],
            'client_id'=>is_string($_POST['client_id']??null)?trim($_POST['client_id']):'',
            'client_secret'=>is_string($_POST['client_secret']??null)?trim($_POST['client_secret']):'']);
        ensure(!hash_equals($settings['client_secret'],$old['client_secret']),
            'Le secret est déjà celui du portail. Vérifiez l’activation de l’extension et les droits du compte.');
        return $flow->begin($settings,$this->stamp($settings));
    }

    public function verify(#[\SensitiveParameter] array $settings,#[\SensitiveParameter] string $proof): void {
        ensure(hash_equals($this->stamp($settings),$proof),self::EXPIRED,403);
    }

    public function apply(#[\SensitiveParameter] array $settings,#[\SensitiveParameter] string $proof,
        #[\SensitiveParameter] array $profile): void {
        ensure($profile['copro_role']==='administrator' && isset($profile['version']),self::ADMIN,403);
        WordPressAuthority::check($this->store,$settings['issuer'],$profile,true);
        self::locked(function() use ($profile,$proof,$settings) {
            $this->verify($settings,$proof);
            $original=self::original($this->cfg);
            $s=$this->store;
            $account=$s->one('SELECT id FROM oidc_accounts WHERE issuer=? AND subject=? AND wp_id=? AND last_role=?',
                [$settings['issuer'],$profile['sub'],$profile['wp_id'],'administrator']);
            ensure($account!==null,self::ADMIN,403);
            $updated=$original;
            $updated['oidc']['client_id']=$settings['client_id'];
            $updated['oidc']['client_secret']=$settings['client_secret'];
            $path=Installer::path();
            ensure(is_writable($path) && is_writable(dirname($path)),self::FILE_ERROR,503);
            // Fermer les accès existants avant la bascule. En cas d'échec, la configuration reste en place.
            $s->tx(function() use ($s,$account) {
                $s->run('DELETE FROM oidc_sessions');
                if ($s->hasTable('mcp_read_access')) $s->run('DELETE FROM mcp_read_access');
                $s->audit('',null,'révocation avant réparation WordPress','administrateur '.$account['id']);
            });
            ensure(@unlink(self::file()),self::FILE_ERROR,503);
            ensure(@file_get_contents($path)===self::render($original),self::CHANGED,409);
            self::replace($path,self::render($updated));
            if (function_exists('opcache_invalidate')) @opcache_invalidate($path,true);
        });
    }
}
