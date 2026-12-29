<?php
declare(strict_types=1);
namespace CoproFinance;

final class LocalAuth {
    public function __construct(private Store $s,private LocalAccounts $accounts) {}

    private static function cookieName(): string {
        if (Installer::dockerLan()) return 'ofLocalLan'.(parse_url(Environment::lanOrigin(),PHP_URL_PORT)??80);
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

    private static function purpose(string $action): string {
        return in_array($action,['login','forgot','redeem'],true)?$action:'account';
    }

    private function page(string $screen,string $error='',string $email='',string $message='',int $code=200,
        ?\Closure $afterResponse=null): never {
        if (self::token()==='') self::cookie(bin2hex(random_bytes(32)));
        $nonce=self::nonce(self::purpose($screen));
        $canRecover=$screen==='login' && $this->accounts->canInvite();
        $login=compact('screen','nonce','error','email','message','canRecover');
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__).'/Views/login.php';
        if ($afterResponse) {
            // Sous PHP-FPM, répondre avant la recherche du compte et le dialogue SMTP.
            if (PHP_SAPI==='fpm-fcgi' && function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            $afterResponse();
        }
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

    /** La session détermine le compte, y compris pour un administrateur. */
    public function profile(Identity $actor,string $action,#[\SensitiveParameter] array $input,string $year): array {
        $user=$this->session(false);
        ensure($actor->local && $user && $user['id']===$actor->id && !$user['temporary_until'],'Session expirée.',401);
        if ($action==='localProfile') return $this->accounts->profile($user);
        ensure(($input['rev']??null)===$user['rev'],'Votre compte a changé. Rouvrez votre profil.',409);
        try {
            if ($action==='localProfilePassword') {
                ensure(!array_diff(array_keys($input),['rev','current','password','repeated']),'Champ inattendu.');
                $this->accounts->password($user,$input);
            } else {
                $result=$this->accounts->editProfile($user,$action,$input);
                if ($result) return $result;
            }
        } catch (Problem $failure) {
            if ($failure->getCode()===401) throw new Problem(403,'Vérifiez votre mot de passe actuel.');
            throw $failure;
        }
        // Après un changement d’identifiant ou de mot de passe, renouveler la seule session courante.
        if ($action!=='localProfileName') $this->start(['id'=>$user['id'],'rev'=>$user['rev']+1]);
        $fresh=$this->session(false);
        ensure($fresh!==null && $fresh['id']===$actor->id,'Session expirée.',401);
        return $this->accounts->profile($fresh)+Access::links($actor)+['nonce'=>Access::nonce($actor,'finance-'.$year)];
    }

    public function current(array $cfg,string $action): Identity {
        $origin=Access::localOrigin($cfg);
        $method=$_SERVER['REQUEST_METHOD'];
        ensure(in_array($method,['GET','POST'],true),'Méthode interdite',405);
        $post=$method==='POST';
        // Un clic depuis le webmail ouvre seulement un formulaire. Le secret reste dans le fragment.
        if ($post || !in_array($action,['','redeem'],true)) {
            ensure(($_SERVER['HTTP_ORIGIN']??($post?'':$origin))===$origin &&
                in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin',$post?['same-origin']:['same-origin','none'],true),
                'Origine refusée',403);
        }
        // Les rafraîchissements en arrière-plan ne prolongent pas une session inactive.
        $user=$this->session(SessionPolicy::activeRequest($action,$post));
        $interactive=in_array($action,['','login','password','logout','forgot','redeem'],true);
        if (!$interactive) {
            ensure($user!==null,'Session expirée',401);
            return LocalAccounts::identity($user);
        }
        if ($post) {
            ensure($action!=='','Méthode interdite',405);
            ensure(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]))==='application/x-www-form-urlencoded'
                && (int)($_SERVER['CONTENT_LENGTH']??0)<=8192,'Formulaire invalide',400);
            if (self::token()==='' || !is_string($_POST['nonce']??null) ||
                !hash_equals(self::nonce(self::purpose($action)),$_POST['nonce'])) {
                if ($action==='redeem') throw new Problem(403,'La session a expiré. Rouvrez le lien de votre e-mail.');
                if ($user) self::redirect();
                $this->page('login','La session a expiré. Reconnectez-vous.',code:403);
            }
            if ($action==='redeem') {
                ensure(!$user,'Une session est ouverte. Rouvrez le lien dans une fenêtre privée.',409);
                $token=is_string($_POST['token']??null)?$_POST['token']:'';
                $this->accounts->redeem($token,$_POST);
                http_response_code(204);
                exit;
            }
            if ($action==='logout') {
                $this->s->run('DELETE FROM accounts.sessions WHERE digest=?',[hash('sha256',self::token())]);
                self::cookie('');
                self::redirect();
            }
            if ($action==='login' || $action==='forgot') {
                if ($user) self::redirect();
                $email=is_string($_POST['email']??null)?trim($_POST['email']):'';
                if ($action==='forgot') {
                    if (!$this->accounts->canInvite()) $this->page('login','Contactez l’administrateur pour renouveler votre mot de passe.');
                    if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
                        $this->page('forgot','Vérifiez votre adresse e-mail.',$email,code:422);
                    }
                    $this->page('login',email:$email,
                        message:'Si un compte est associé à cette adresse, vous recevrez un lien par e-mail. Pensez à vérifier vos courriers indésirables.',
                        afterResponse:fn()=>$this->accounts->requestRecovery($email));
                }
                try {
                    $user=$this->accounts->authenticate($email,$_POST['password']??null);
                    $this->start($user);
                } catch (Problem $e) {
                    $this->page('login',$e->getMessage(),$email,code:$e->getCode());
                }
                self::redirect($user['temporary_until']?'/?action=password':'/');
            }
            if (!$user) $this->page('login','La session a expiré. Reconnectez-vous.',code:401);
            try {
                $this->accounts->password($user,$_POST);
                $this->start(['id'=>$user['id'],'rev'=>$user['rev']+1]);
            } catch (Problem $e) {
                $this->page('password',$e->getMessage(),$user['email'],code:$e->getCode());
            }
            self::redirect();
        }
        ensure($action!=='logout','Méthode interdite',405);
        if ($action==='redeem') {
            if ($user) $this->page('connected',message:'Pour conserver votre session, ouvrez le lien de votre e-mail dans une fenêtre privée. Vous pouvez aussi vous déconnecter puis rouvrir le lien.');
            $this->page('redeem');
        }
        if (!$user) $this->page($action==='forgot' && $this->accounts->canInvite()?'forgot':'login');
        if ($user['temporary_until'] || $action==='password') {
            $this->page('password',email:$user['email'],message:$user['temporary_until']
                ?'Remplacez votre mot de passe provisoire avant d’accéder à votre espace.'
                :'Votre nouveau mot de passe déconnectera les autres appareils.');
        }
        if ($action==='login' || $action==='forgot') self::redirect();
        return LocalAccounts::identity($user);
    }
}
