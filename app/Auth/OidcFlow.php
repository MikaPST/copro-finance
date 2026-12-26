<?php
declare(strict_types=1);
namespace CoproFinance;

/**
 * Transaction OIDC à usage unique. La fenêtre de test et l'assistant partagent
 * un cookie de session éphémère. Le secret client et le vérificateur PKCE
 * restent chiffrés sur le serveur, hors du dossier web et des sauvegardes.
 */
final class OidcFlow {
    private const RETRY='Testez à nouveau la connexion avec un administrateur autorisé.';

    public function __construct(
        private readonly string $portal,
        #[\SensitiveParameter] private readonly string $secret,
        private readonly bool $install,
        private readonly string $root,
    ) {
        ensure(preg_match('~^https://[a-z0-9.-]+$~D',$portal)===1,'La connexion WordPress nécessite une adresse HTTPS.',403);
        ensure(strlen($secret)>=32 && extension_loaded('sodium'),'Configuration de la connexion indisponible.',503);
    }

    private function open(): void {
        $path=$this->root.'/.connect';
        ensure(!is_link($path) && (is_dir($path) || @mkdir($path,0700) || is_dir($path)),
            'Le dossier privé des connexions doit être accessible en écriture.',503);
        ensure(session_status()===PHP_SESSION_NONE && session_start([
            'name'=>$this->install?'__Host-CFSetup':'__Host-CFLogin',
            'save_handler'=>'files','save_path'=>$path,'use_strict_mode'=>1,'use_cookies'=>1,
            'use_only_cookies'=>1,'cookie_secure'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax',
            'cookie_path'=>'/','cookie_domain'=>'','cookie_lifetime'=>0,'cache_limiter'=>'',
            'gc_maxlifetime'=>1200,'gc_probability'=>1,'gc_divisor'=>50
        ]),'Session de connexion indisponible.',503);
    }

    private function key(): string {
        return hash_hmac('sha256',session_name()."\n".$this->portal."\n".session_id(),$this->secret,true);
    }

    private function write(#[\SensitiveParameter] array $data): void {
        $iv=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $_SESSION=['flow'=>$iv.sodium_crypto_secretbox(encode($data),$iv,$this->key())];
    }

    private function read(): array {
        $box=$_SESSION['flow']??null;
        $n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $plain=is_string($box) && strlen($box)>$n+SODIUM_CRYPTO_SECRETBOX_MACBYTES
            ?sodium_crypto_secretbox_open(substr($box,$n),substr($box,0,$n),$this->key()):false;
        $flow=$plain===false?null:decode($plain);
        ensure(is_array($flow) && $flow['until']>time(),'La demande a expiré. Relancez la connexion.',403,['field'=>'oidc']);
        return $flow;
    }

    public function begin(#[\SensitiveParameter] array $settings, string $csrf=''): string {
        $client=new OidcClient($settings,$this->portal);
        $state=bin2hex(random_bytes(32));
        $nonce=bin2hex(random_bytes(32));
        $verifier=bin2hex(random_bytes(32));
        $url=$client->authorize($state,$nonce,$verifier,!$this->install);
        $this->open();
        try {
            ensure(session_regenerate_id(true),'Impossible de démarrer la connexion.',503);
            $this->write(compact('settings','csrf','nonce','state','verifier')+['until'=>time()+300,'status'=>'pending']);
        } finally {session_write_close();}
        return $url;
    }

    /** La navigation de retour est la seule requête autorisée depuis le site tiers. */
    public function finish(#[\SensitiveParameter] ?array $expected=null,?WordPressRecovery $repair=null): array {
        header('Referrer-Policy: no-referrer');
        ensure($_SERVER['REQUEST_METHOD']==='GET' && parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/'
            && is_string($_GET['state']??null),'Retour WordPress invalide.',403);
        $this->open();
        try {
            $flow=$this->read();
            $repairing=!$this->install && $flow['csrf']!=='';
            ensure($flow['status']==='pending' && hash_equals($flow['state'],$_GET['state'])
                && ($this->install || $repairing || $flow['settings']===$expected),'Cette demande de connexion est inconnue ou déjà traitée.',403);
            if ($repairing) {
                ensure($repair!==null,'Réparation indisponible.',403);
                $repair->verify($flow['settings'],$flow['csrf']);
            }
            $bound=['settings'=>$flow['settings'],'csrf'=>$flow['csrf']];
            // Garder le verrou de session jusqu’au résultat de l’échange.
            $_SESSION=[];
            if ($this->install) $this->write($bound+['until'=>time()+300,'status'=>'refused']);
            ensure(!isset($_GET['error']) && is_string($_GET['code']??null) && preg_match('/^[a-f0-9]{64}$/D',$_GET['code']),
                'WordPress a refusé la connexion. Vérifiez le profil et l’autorisation du compte.',403);
            $client=new OidcClient($flow['settings'],$this->portal);
            $grant=$client->exchange($_GET['code'],$flow['nonce'],$flow['verifier'],!$this->install && !$repairing);
            if ($repairing) {
                try {
                    $repair->apply($flow['settings'],$flow['csrf'],$grant['profile']);
                    return ['repaired'=>true];
                } finally {self::revoke($client,$grant['token']);}
            }
            if ($this->install) {
                if ($grant['profile']['copro_role']!=='administrator' || ($grant['profile']['authority']??null)==='delegate') {
                    self::revoke($client,$grant['token']);
                    throw new Problem(403,'Seul un administrateur WordPress autorisé peut confirmer cette installation.');
                }
                if (!isset($grant['profile']['version'])) {
                    self::revoke($client,$grant['token']);
                    throw new Problem(403,'Téléchargez la nouvelle version de Copro Finance Connect dans l’assistant et mettez à jour l’extension WordPress.');
                }
                $this->write($bound+['until'=>min(time()+600,$grant['expires']),'status'=>'verified','grant'=>$grant]);
            }
            return $grant;
        } finally {session_write_close();}
    }

    public static function revoke(OidcClient $client,#[\SensitiveParameter] string $token,bool $renewal=false): void {
        try {$client->revoke($token,$renewal);} catch (\Throwable) {
            // L’indisponibilité du fournisseur ne doit jamais bloquer la déconnexion locale.
        }
    }

    public static function parameters(#[\SensitiveParameter] array $p): array {
        ensure(($p['auth_mode']??null)==='wordpress_oidc','Mode de connexion incohérent.',403);
        $settings=OidcClient::settings(['issuer'=>$p['oidc_issuer']??null,'client_id'=>$p['oidc_client_id']??null,
            'client_secret'=>$p['oidc_client_secret']??null]);
        ensure($settings['issuer']!==($p['portal']??null),'Le site WordPress et le portail doivent avoir des adresses distinctes.');
        return $settings;
    }

    /** Lier la preuve à cet onglet d’installation, à l’émetteur et aux deux paramètres du client. */
    public function receipt(#[\SensitiveParameter] array $settings,string $csrf,bool $verify,?array &$identity=null): array {
        $identity=null;
        $this->open();
        try {
            $flow=$this->read();
            ensure($this->install && $flow['csrf']===$csrf && $flow['settings']===$settings,self::RETRY,403,['field'=>'oidc']);
            if (!$verify && $flow['status']==='pending') return ['status'=>'pending'];
            ensure($flow['status']==='verified',self::RETRY,403,['field'=>'oidc']);
            $profile=$flow['grant']['profile'];
            if ($verify) {
                $client=new OidcClient($settings,$this->portal);
                $fresh=$client->profile($flow['grant']['token']);
                ensure($fresh['copro_role']==='administrator' && ($fresh['authority']??null)!=='delegate'
                    && ($fresh['authority']??null)===($profile['authority']??null) && isset($fresh['version'],$profile['version'])
                    && $fresh['version']===$profile['version'] && $fresh['sub']===$profile['sub'] &&
                    $fresh['wp_id']===$profile['wp_id'],self::RETRY,403,['field'=>'oidc']);
            }
            // L’identité stable reste côté serveur, seul le nom est envoyé à l’assistant.
            if ($verify) $identity=$fresh;
            return ['status'=>'verified','name'=>$profile['name']];
        } finally {session_write_close();}
    }

    public function clear(): void {
        $this->open();
        try {
            $flow=$this->read();
            if ($flow['status']==='verified') self::revoke(new OidcClient($flow['settings'],$this->portal),$flow['grant']['token']);
        } finally {
            $_SESSION=[];
            session_destroy();
            setcookie(session_name(),'', ['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        }
    }
}
