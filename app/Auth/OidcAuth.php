<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Le navigateur ne reçoit que l'identifiant opaque d'une session du portail. */
final class OidcAuth {
    private const COOKIE='__Host-CFSession';
    private const FLAGS=['secure'=>true,'httponly'=>true,'samesite'=>'Lax','path'=>'/'];

    private ?string $directoryToken=null;
    private ?array $directoryActor=null;
    private ?string $connectVersion=null;
    private bool $renewable=false;

    public function renewable(): bool {return $this->renewable;}
    public function connectVersion(): ?string {return $this->connectVersion;}

    public function directory(array $cfg,array $request): array {
        ensure($this->directoryToken!==null && $this->directoryActor!==null,'Accès WordPress refusé.',403);
        return WordPressAuthority::directory($this->s,new OidcClient($cfg['oidc'],$cfg['portal']),$cfg['oidc']['issuer'],
            $this->directoryToken,$this->directoryActor,self::nonce('wordpress-review'),$request);
    }

    public function __construct(private readonly Store $s) {}

    private static function cookie(): string {
        $cookie=$_COOKIE[self::COOKIE]??null;
        return is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D',$cookie)?$cookie:'';
    }

    public static function nonce(string $purpose): string {
        $cookie=self::cookie();
        ensure($cookie!=='','Session expirée',401);
        return hash_hmac('sha256','CF csrf '.$purpose,$cookie);
    }

    private static function key(#[\SensitiveParameter] string $cookie,#[\SensitiveParameter] string $secret): string {
        return hash_hmac('sha256','CF session '.$cookie,$secret,true);
    }

    private static function page(string $error='',string $message='',bool $repair=false): never {
        $login=['screen'=>$repair?'repair':'oidc','message'=>$message,'error'=>$error,'ready'=>WordPressRecovery::ready()];
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__).'/Views/login.php';
        exit;
    }

    private static function seal(#[\SensitiveParameter] array $grant,int $seen,#[\SensitiveParameter] string $key): string {
        $plain=encode(['token'=>$grant['token'],'expires'=>$grant['expires'],'refresh'=>$grant['refresh']??null,'seen'=>$seen]);
        $iv=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($iv.sodium_crypto_secretbox($plain,$iv,$key));
    }

    private function register(#[\SensitiveParameter] array $settings,#[\SensitiveParameter] array $grant): void {
        SessionPolicy::prepare($this->s);
        $cookie=bin2hex(random_bytes(32));
        $profile=$grant['profile'];
        WordPressAuthority::check($this->s,$settings['issuer'],$profile);
        $secret=self::seal($grant,time(),self::key($cookie,$settings['client_secret']));
        $until=min(time()+SessionPolicy::MAX_AGE,$grant['until']??$grant['expires']);
        $this->s->tx(function() use ($profile,$settings,$until,$cookie,$secret) {
            $issuer=$settings['issuer'];
            $subject=$profile['sub'];
            $role=$profile['copro_role'];
            $row=$this->s->one('SELECT id,wp_id,last_role FROM oidc_accounts WHERE issuer=? AND subject=?',[$issuer,$subject]);
            if ($row) {
                ensure((int)$row['wp_id']===$profile['wp_id'],'Identité WordPress incohérente.',403);
                $id=(int)$row['id'];
                if (ProfileIds::current($row['last_role'])!==$role) {
                    McpAccess::invalidateAccount($this->s,$id);
                    ExerciseReopening::invalidateAccount($this->s,$id);
                    Contacts::withdraw($this->s,$id,$role);
                }
                $this->s->run('UPDATE oidc_accounts SET last_role=? WHERE id=?',[$role,$id]);
            } else {
                $id=random_int(Identity::OIDC_MIN,99999999999999);
                $this->s->run('INSERT INTO oidc_accounts(id,issuer,subject,wp_id,last_role) VALUES(?,?,?,?,?)',
                    [$id,$issuer,$subject,$profile['wp_id'],$role]);
            }
            $this->s->run('DELETE FROM oidc_sessions WHERE expires<=? OR digest=? OR (account=? AND role NOT IN (?,?))',
                [time(),hash('sha256',self::cookie()),$id,$role,ProfileIds::previous($role)]);
            $this->s->run('INSERT INTO oidc_sessions(digest,account,expires,role,secret) VALUES(?,?,?,?,?)',
                [hash('sha256',$cookie),$id,$until,$role,$secret]);
        });
        setcookie(self::COOKIE,$cookie,self::FLAGS+['expires'=>$until]);
    }

    private function readSession(string $digest,string $issuer,#[\SensitiveParameter] string $key): ?array {
        $row=$this->s->one('SELECT s.account,s.expires,s.role,s.secret,a.subject,a.wp_id
            FROM oidc_sessions s JOIN oidc_accounts a ON s.account=a.id WHERE digest=? AND a.issuer=?',[$digest,$issuer]);
        if (!$row) return null;
        $box=base64_decode($row['secret'],true);
        $n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $plain=is_string($box) && strlen($box)>$n+SODIUM_CRYPTO_SECRETBOX_MACBYTES
            ?sodium_crypto_secretbox_open(substr($box,$n),substr($box,0,$n),$key):false;
        if ($plain===false) return null;
        // Une session ouverte avant la mise à jour conserve son échéance d’origine.
        $row['grant']=preg_match('/^[a-f0-9]{64}$/D',$plain)
            ? ['token'=>$plain,'expires'=>(int)$row['expires'],'seen'=>(int)$row['expires']-1800,'refresh'=>null]
            : decode($plain);
        return $row;
    }

    private static function revoke(OidcClient $client,#[\SensitiveParameter] array $grant): void {
        OidcFlow::revoke($client,$grant['refresh']??$grant['token'],isset($grant['refresh']));
    }

    /** Sérialiser la rotation et la déconnexion sans verrouiller la base pendant l'appel réseau. */
    private function session(OidcClient $client,#[\SensitiveParameter] array $settings,string $action,bool $post): array {
        $cookie=self::cookie();
        $digest=hash('sha256',$cookie);
        $key=self::key($cookie,$settings['client_secret']);
        $row=$cookie===''?null:$this->readSession($digest,$settings['issuer'],$key);
        $lock=null;
        try {
            if ($row && ($action==='logout' || $row['grant']['expires']<=time()+10)) {
                $path=$this->s->root.'/.oidc-session-'.$digest[0].'.lock';
                $lock=!is_link($path)?@fopen($path,'c'):false;
                ensure($lock && flock($lock,LOCK_EX),'Vérification de la session indisponible.',503);
                $row=$this->readSession($digest,$settings['issuer'],$key);
            }
            if ($action==='logout') {
                $this->discard();
                if ($row) self::revoke($client,$row['grant']);
                return [];
            }
            $now=time();
            ensure($row && (int)$row['expires']>$now && $row['grant']['seen']>SessionPolicy::cutoff($this->s,$now),
                'Session expirée',401);
            $grant=$row['grant'];
            if ($grant['expires']<=$now+10 && $grant['expires']<(int)$row['expires'] && isset($grant['refresh'])) {
                $grant=$client->renew($grant['refresh'])+['seen'=>$grant['seen']];
                $until=min((int)$row['expires'],$grant['until']);
                $secret=self::seal($grant,$grant['seen'],$key);
                $saved=$this->s->run('UPDATE oidc_sessions SET secret=?,expires=? WHERE digest=? AND secret=?',
                    [$secret,$until,$digest,$row['secret']]);
                if ($saved->rowCount()!==1) {
                    self::revoke($client,$grant);
                    throw new Problem(401,'Session expirée');
                }
                $row['secret']=$secret;
                $row['expires']=$until;
            }
        } finally {if (is_resource($lock)) fclose($lock);}
        ensure($grant['expires']>time(),'Session expirée',401);
        $profile=$client->profile($grant['token']);
        WordPressAuthority::check($this->s,$settings['issuer'],$profile);
        ensure(hash_equals($row['subject'],$profile['sub']) && (int)$row['wp_id']===$profile['wp_id']
            && ProfileIds::current($row['role'])===$profile['copro_role'],'Accès modifié',403);
        ensure((int)$row['expires']>time(),'Session expirée',401);
        if (SessionPolicy::activeRequest($action,$post) && $grant['seen']<$now) {
            $this->s->run('UPDATE oidc_sessions SET secret=? WHERE digest=? AND secret=?',
                [self::seal($grant,$now,$key),$digest,$row['secret']]);
        }
        $this->renewable=isset($grant['refresh']);
        $this->connectVersion=$profile['connectVersion']??null;
        if ($action==='wordpressAccess' && $post && $profile['copro_role']==='administrator') {
            $this->directoryToken=$grant['token'];
            $this->directoryActor=$profile;
        }
        return [(int)$row['account'],$profile];
    }

    private function discard(): void {
        if (self::cookie()!=='') $this->s->run('DELETE FROM oidc_sessions WHERE digest=?',[hash('sha256',self::cookie())]);
        setcookie(self::COOKIE,'',self::FLAGS+['expires'=>1]);
    }

    /** Un traitement en arrière-plan n'utilise jamais un profil mémorisé comme autorisation. */
    public static function membership(Store $s,array $cfg,int $id,string $purpose): array {
        ensure($id>=Identity::OIDC_MIN && Access::mode($cfg)==='wordpress_oidc','Accès refusé',403);
        $settings=OidcClient::settings($cfg['oidc']??[]);
        $row=$s->one('SELECT wp_id,subject FROM oidc_accounts WHERE id=? AND issuer=?',[$id,$settings['issuer']]);
        ensure($row!==null,'Compte non lié',403);
        $profile=(new OidcClient($settings,$cfg['portal']))->membership((int)$row['wp_id'],$row['subject'],$purpose);
        WordPressAuthority::check($s,$settings['issuer'],$profile);
        return $profile;
    }

    public function current(array $cfg,string $action): Identity {
        $this->directoryToken=null;
        $this->directoryActor=null;
        $this->connectVersion=null;
        $this->renewable=false;
        $portal=Access::localOrigin($cfg);
        $method=$_SERVER['REQUEST_METHOD'];
        $post=$method==='POST';
        ensure($post || $method==='GET','Méthode interdite',405);
        $settings=OidcClient::settings($cfg['oidc']??[]);
        $flow=new OidcFlow($portal,$settings['client_secret'],false,$this->s->root);
        $client=new OidcClient($settings,$portal);
        if ($action!=='oidcCallback' && ($post || $action!=='')) {
            ensure(($_SERVER['HTTP_ORIGIN']??($post?'':$portal))===$portal &&
                in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',$post?['same-origin']:['same-origin','none'],true),
                'Origine refusée',403);
        }
        $repair=new WordPressRecovery($this->s,$cfg);
        if ($action==='wordpressRepair') {
            if (!$post && ($_SERVER['HTTP_ACCEPT']??'')==='application/json') {
                // Seule la disponibilité déjà visible sur la page est communiquée au navigateur.
                header('Content-Type: application/json; charset=UTF-8');
                echo encode(['ready'=>WordPressRecovery::ready()]);
                exit;
            }
            if (!$post) self::page(repair:true);
            try {
                // Seule la navigation GET quitte le portail. Le formulaire reste soumis à form-action 'self'.
                $location=$repair->start($flow);
                header('Referrer-Policy: no-referrer');
                header('Content-Type: text/html; charset=UTF-8');
                $login=['screen'=>'redirect','error'=>'','message'=>'','location'=>$location];
                require dirname(__DIR__).'/Views/login.php';
                exit;
            }
            catch (Problem $e) {
                http_response_code($e->getCode());
                self::page($e->getMessage(),repair:true);
            }
        }
        if ($action==='oidcLogin' || $action==='oidcCallback') {
            ensure(!$post,'Méthode interdite',405);
            header('Referrer-Policy: no-referrer');
            try {
                if ($action==='oidcLogin') $location=$flow->begin($settings);
                else {
                    $grant=$flow->finish($settings,$repair);
                    if (isset($grant['repaired'])) {
                        $this->discard();
                        self::page('','Liaison rétablie. Reconnectez-vous puis vérifiez les rôles et les exclusions dans Administration.');
                    }
                    WordPressDepartures::refresh($this->s,$client,$settings['issuer'],true,$grant['profile']['wp_id']);
                    try {$this->register($settings,$grant);}
                    catch (\Throwable $e) {self::revoke($client,$grant);throw $e;}
                    $location='/';
                }
                header('Location: '.$location,true,303);
                exit;
            } catch (Problem $e) {
                http_response_code($e->getCode());
                self::page($e->getMessage());
            }
        }
        $cookie=self::cookie();
        if ($action==='logout') {
            ensure($post && is_string($_POST['nonce']??null) && hash_equals(self::nonce('account'),$_POST['nonce']),
                'Demande de déconnexion refusée.',403);
            $this->session($client,$settings,$action,$post);
            header('Location: /',true,303);
            exit;
        }
        try {
            [$account,$profile]=$this->session($client,$settings,$action,$post);
            if (in_array($action,['','state','contacts','syndicInbox','wordpressAccess','reopenAccess','mcpReadSettings'],true)) {
                WordPressDepartures::refresh($this->s,$client,$settings['issuer'],$action==='contacts');
                ensure($this->s->one('SELECT id FROM oidc_accounts WHERE id=?',[$account])!==null,'Compte retiré',401);
            }
            return new Identity($account,[$profile['copro_role']],$profile['name'],oidc:true,
                oidcVersion:$profile['version']??null);
        } catch (Problem $e) {
            if (!in_array($e->getCode(),[401,403],true)) {
                if ($action!=='' || $post) throw $e;
                http_response_code(503);
                self::page('Impossible de vérifier vos droits auprès de WordPress. Réessayez dans quelques instants.');
            }
            if ($cookie!=='') {
                $linked=$this->s->one('SELECT a.wp_id FROM oidc_sessions s JOIN oidc_accounts a ON s.account=a.id
                    WHERE digest=? AND a.issuer=?',[hash('sha256',$cookie),$settings['issuer']]);
                $this->discard();
                if ($linked) WordPressDepartures::refresh($this->s,$client,$settings['issuer'],true,(int)$linked['wp_id']);
            }
            ensure($action==='' && !$post,'Session expirée ou accès modifié. Reconnectez-vous.',401);
            self::page('', $cookie!==''?'La session a expiré ou vos droits ont changé.':'');
        }
    }
}
