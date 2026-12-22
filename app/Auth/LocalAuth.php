<?php
declare(strict_types=1);
namespace CoproFinance;

final class LocalAuth {
    public function __construct(private Store $s,private LocalAccounts $accounts) {}

    private static function cookieName(): string {
        if (Installer::dockerLoopback()) return 'ofLocal'.parse_url(Environment::get('PORTAL'),PHP_URL_PORT);
        if (PHP_SAPI==='cli-server' && ($_SERVER['SERVER_NAME']??'')==='127.0.0.1' && empty($_SERVER['HTTPS'])) {
            return 'ofLocal'.$_SERVER['SERVER_PORT'];
        }
        return '__Host-CoproFinance';
    }

    private static function cookie(string $value): void {
        $name=self::cookieName();
        if (isset($_COOKIE['__Host-OrigineFinance']) && $name==='__Host-CoproFinance') {
            setcookie('__Host-OrigineFinance','',['path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax','expires'=>1]);
            unset($_COOKIE['__Host-OrigineFinance']);
        }
        setcookie($name,$value,['path'=>'/','secure'=>str_starts_with($name,'__Host-'),
            'httponly'=>true,'samesite'=>'Lax','expires'=>$value===''?1:0]);
        $_COOKIE[$name]=$value;
    }

    private static function token(): string {
        $name=self::cookieName();
        $cookie=$_COOKIE[$name]??($name==='__Host-CoproFinance'?($_COOKIE['__Host-OrigineFinance']??''):'');
        return is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D',$cookie)?$cookie:'';
    }

    public static function nonce(string $purpose): string {
        $token=self::token();
        ensure($token!=='','Session expirée',401);
        return hash_hmac('sha256',$purpose,$token);
    }

    private static function redirect(string $path='/'): never {
        header('Location: '.$path,true,303);
        exit;
    }

    private static function page(string $screen,string $error='',string $email='',string $message='',int $code=200): never {
        if (self::token()==='') self::cookie(bin2hex(random_bytes(32)));
        $nonce=self::nonce($screen==='login'?'login':'account');
        $login=compact('screen','nonce','error','email','message');
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__).'/Views/login.php';
        exit;
    }

    private function session(bool $touch): ?array {
        if (self::token()==='') return null;
        $digest=hash('sha256',self::token());
        $now=time();
        $row=$this->s->one('SELECT u.id,u.name,u.email,u.role,u.enabled,u.rev,u.temporary_until,s.last_seen
            FROM accounts.sessions s JOIN accounts.users u ON s.account=u.id AND s.rev=u.rev
            WHERE s.digest=? AND u.enabled=1 AND s.created>? AND s.last_seen>?
                AND (u.temporary_until=0 OR u.temporary_until>?)',[$digest,$now-SessionPolicy::MAX_AGE,SessionPolicy::cutoff($this->s,$now),$now]);
        if ($row) SessionPolicy::prepare($this->s);
        if ($row && self::cookieName()==='__Host-CoproFinance' && !isset($_COOKIE['__Host-CoproFinance'])) {
            self::cookie(self::token());
        }
        if ($row && $touch && $row['last_seen']<=$now-30) {
            $this->s->run('UPDATE accounts.sessions SET last_seen=? WHERE digest=? AND last_seen<?',[$now,$digest,$now]);
        }
        return $row;
    }

    private function start(array $user): void {
        SessionPolicy::prepare($this->s);
        $token=bin2hex(random_bytes(32));
        $now=time();
        $this->s->tx(function() use ($token,$now,$user) {
            $this->s->run('DELETE FROM accounts.sessions WHERE digest=? OR created<=? OR last_seen<=?',
                [hash('sha256',self::token()),$now-SessionPolicy::MAX_AGE,SessionPolicy::cutoff($this->s,$now)]);
            $n=$this->s->run('INSERT INTO accounts.sessions(digest,account,rev,created,last_seen)
                SELECT ?,id,rev,?,? FROM accounts.users WHERE id=? AND rev=? AND enabled=1',
                [hash('sha256',$token),$now,$now,$user['id'],$user['rev']]);
            ensure($n->rowCount()===1,'Compte modifié. Reconnectez-vous.',409);
        });
        self::cookie($token);
    }

    public function current(array $cfg,string $action): Identity {
        $origin=Access::localOrigin($cfg);
        $method=$_SERVER['REQUEST_METHOD'];
        ensure(in_array($method,['GET','POST'],true),'Méthode interdite',405);
        $post=$method==='POST';
        if ($post || $action!=='') {
            ensure(($_SERVER['HTTP_ORIGIN']??($post?'':$origin))===$origin &&
                in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',$post?['same-origin']:['same-origin','none'],true),
                'Origine refusée',403);
        }
        // Les rafraîchissements en arrière-plan ne prolongent pas une session inactive.
        $user=$this->session(SessionPolicy::activeRequest($action,$post));
        $interactive=in_array($action,['','login','password','logout'],true);
        if (!$interactive) {
            ensure($user!==null,'Session expirée',401);
            return LocalAccounts::identity($user);
        }
        if ($post) {
            ensure($action!=='','Méthode interdite',405);
            ensure(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))==='application/x-www-form-urlencoded'
                && (int)($_SERVER['CONTENT_LENGTH']??0)<=8192,'Formulaire invalide',400);
            if (self::token()==='' || !is_string($_POST['nonce']??null) ||
                !hash_equals(self::nonce($action==='login'?'login':'account'),$_POST['nonce'])) {
                if ($user) self::redirect();
                self::page('login','La session a expiré. Reconnectez-vous.',code:403);
            }
            if ($action==='logout') {
                $this->s->run('DELETE FROM accounts.sessions WHERE digest=?',[hash('sha256',self::token())]);
                self::cookie('');
                self::redirect();
            }
            if ($action==='login') {
                if ($user) self::redirect();
                $email=is_string($_POST['email']??null)?trim($_POST['email']):'';
                try {
                    $user=$this->accounts->authenticate($email,$_POST['password']??null);
                    $this->start($user);
                } catch (Problem $e) {
                    self::page('login',$e->getMessage(),$email,code:$e->getCode());
                }
                self::redirect($user['temporary_until']?'/?action=password':'/');
            }
            if (!$user) self::page('login','La session a expiré. Reconnectez-vous.',code:401);
            try {
                $this->accounts->password($user,$_POST);
                $this->start(['id'=>$user['id'],'rev'=>$user['rev']+1]);
            } catch (Problem $e) {
                self::page('password',$e->getMessage(),$user['email'],code:$e->getCode());
            }
            self::redirect();
        }
        ensure($action!=='logout','Méthode interdite',405);
        if (!$user) self::page('login');
        if ($user['temporary_until'] || $action==='password') {
            self::page('password',email:$user['email'],message:$user['temporary_until']
                ?'Remplacez votre mot de passe provisoire avant d’accéder à votre espace.'
                :'Votre nouveau mot de passe déconnectera les autres appareils.');
        }
        if ($action==='login') self::redirect();
        return LocalAccounts::identity($user);
    }
}
