<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Les identités sont exclues des sauvegardes d'exercices. Les trois tables de comptes
 * participent à la transaction de l'audit et des révocations, via ATTACH sur SQLite. */
final class LocalAccounts {
    private const HASH_OPTIONS=['memory_cost'=>32768,'time_cost'=>3,'threads'=>1];
    private const FAILURE='Adresse e-mail ou mot de passe incorrect, ou accès indisponible.';

    private ?LocalLinks $links=null;

    public function __construct(private Store $s,bool $install=false,#[\SensitiveParameter] private array $cfg=[]) {
        ensure(!$install || PHP_SAPI==='cli','Initialisation interdite',403);
        self::attach($s,$install);
    }

    private function links(): LocalLinks {
        return $this->links??=new LocalLinks($this->s);
    }

    public function canInvite(): bool {
        if (!isset($this->cfg['portal'])) return false;
        try {
            if (!Smtp::configure($this->s,false,static function() {})) return false;
            Smtp::loadMailer($this->cfg);
            return true;
        } catch (\Throwable) {return false;}
    }

    private static function attach(Store $s,bool $install): void {
        ensure(in_array('argon2id',password_algos(),true) && PHP_INT_SIZE===8,'PHP 64 bits avec Argon2id requis',503);
        if ($s->isMaria()) {
            ensure($s->hasTable('accounts_users'),'Comptes locaux non initialisés',503);
            return;
        }
        $path=$s->root.'/accounts.sqlite';
        ensure(!is_link($path) && ($install || is_file($path)),'Comptes locaux non initialisés',503);
        $attached=array_column($s->all('PRAGMA database_list'),'file','name');
        if (isset($attached['accounts'])) {
            ensure(realpath($path)!==false && realpath($attached['accounts'])===realpath($path),'Base de comptes inattendue',503);
        } else $s->run('ATTACH DATABASE ? AS accounts',[$path]);
        if ($install) $s->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS accounts.users(
                id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE COLLATE NOCASE,
                role TEXT NOT NULL, enabled INTEGER NOT NULL DEFAULT 1, rev INTEGER NOT NULL DEFAULT 1,
                password_hash TEXT NOT NULL, temporary_until INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS accounts.sessions(
                digest TEXT PRIMARY KEY, account INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                rev INTEGER NOT NULL, created INTEGER NOT NULL, last_seen INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS accounts.by_user ON sessions(account);
            CREATE TABLE IF NOT EXISTS accounts.attempts(
                bucket TEXT PRIMARY KEY, attempts INTEGER NOT NULL, expires INTEGER NOT NULL
            );
            SQL);
    }

    private static function details(array $input): array {
        $first=null;
        if (array_key_exists('firstName',$input) || array_key_exists('lastName',$input)) {
            $first=trim(plain($input['firstName']??null,400));
            $last=trim(plain($input['lastName']??null,400));
            $name=$first.' '.$last;
        } else $name=trim(plain($input['name']??null,400));
        $email=strtolower(trim(plain($input['email']??null,254)));
        $role=$input['role']??null;
        if (is_string($role)) $role=ProfileIds::current($role);
        ensure(mb_strlen($name)<=100 && !preg_match('/[\r\n\t]/',$name),'Nom invalide ou trop long.');
        ensure((bool)filter_var($email,FILTER_VALIDATE_EMAIL),'Vérifiez l’adresse e-mail.');
        ensure(is_string($role) && isset(Identity::ROLE_LABELS[$role]),'Profil inconnu.');
        return [$name,$email,$role,$first];
    }

    private static function hash(#[\SensitiveParameter] string $password): string {
        return password_hash($password,PASSWORD_ARGON2ID,self::HASH_OPTIONS);
    }

    private static function validatePassword(#[\SensitiveParameter] mixed $password): void {
        ensure(is_string($password) && mb_check_encoding($password,'UTF-8') && mb_strlen($password)>=15 &&
            mb_strlen($password)<=128 && trim($password)!=='','Choisissez entre 15 et 128 caractères.');
    }

    public static function validateAdmin(string $email,string $name,#[\SensitiveParameter] string $password): void {
        ensure(in_array('argon2id',password_algos(),true) && PHP_INT_SIZE===8,'PHP 64 bits avec Argon2id requis',503);
        self::details(['email'=>$email,'name'=>$name,'role'=>'administrator']);
        self::validatePassword($password);
    }

    /** Appelé par l'installateur autorisé, une seule fois après la création du schéma. */
    public static function installAdmin(Store $s,string $email,string $name,#[\SensitiveParameter] string $password,?string $first=null): int {
        self::validateAdmin($email,$name,$password);
        $hash=self::hash($password);
        ensure(!$s->one('SELECT 1 FROM exercises LIMIT 1') && !$s->one('SELECT 1 FROM audit LIMIT 1'),
            'Cette installation est déjà utilisée.',409);
        if (!$s->isMaria()) {
            $reservation=@fopen($s->root.'/accounts.sqlite','xb');
            ensure(is_resource($reservation),'Le fichier des comptes locaux existe déjà ou ne peut pas être créé.',409);
            fclose($reservation);
        }
        self::attach($s,true);
        return $s->tx(function() use ($s,$email,$name,$hash,$first) {
            ensure(!$s->one('SELECT 1 FROM accounts.users LIMIT 1') && !$s->one('SELECT 1 FROM exercises LIMIT 1')
                && !$s->one('SELECT 1 FROM audit LIMIT 1'),'Cette installation est déjà utilisée.',409);
            $id=random_int(Identity::LOCAL_MIN,9999999999999);
            $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,0)',
                [$id,trim($name),strtolower(trim($email)),'administrator',$hash]);
            $s->audit('',null,'création du premier administrateur',(string)$id,1);
            if ($first!==null) (new LocalLinks($s))->remember($id,trim($name),$first);
            return $id;
        });
    }

    public function user(int $id): ?array {
        $user=$this->s->one('SELECT id,name,email,role,enabled,rev,temporary_until FROM accounts.users WHERE id=?',[$id]);
        if ($user) $user['role']=ProfileIds::current($user['role']);
        return $user;
    }

    public static function identity(array $row): Identity {
        ensure($row['enabled'] && !$row['temporary_until'],'Accès indisponible',403);
        return new Identity($row['id'],[$row['role']],$row['name'],local:true);
    }

    private function users(): array {
        $users=$this->s->all('SELECT id,name,email,role,enabled,rev,temporary_until FROM accounts.users ORDER BY name COLLATE NOCASE,email');
        foreach ($users as &$user) {
            $user['role']=ProfileIds::current($user['role']);
            $user['enabled']=(bool)$user['enabled'];
            $user['mustChange']=$user['temporary_until']!==0;
            unset($user['temporary_until']);
        }
        unset($user);
        $this->links()->describe($users);
        return $users;
    }

    public function recipients(): array {
        return $this->s->all("SELECT id,email FROM accounts.users WHERE enabled=1 AND temporary_until=0
            AND role IN ('administrator',?,?)",[ProfileIds::COUNCIL,ProfileIds::previous(ProfileIds::COUNCIL)]);
    }

    /** Exécuter dans une transaction d'écriture. Les quotas de messagerie ne verrouillent pas la connexion. */
    private function limit(array $limits): void {
        $this->s->run('DELETE FROM accounts.attempts WHERE expires<=?',[time()]);
        foreach ($limits as $bucket=>$limit) {
            $this->s->run('INSERT INTO accounts.attempts VALUES(?,1,?) ON CONFLICT(bucket) DO UPDATE SET attempts=attempts+1',
                [$bucket,time()+900]);
            $n=$this->s->one('SELECT attempts FROM accounts.attempts WHERE bucket=?',[$bucket]);
            ensure($n['attempts']<=$limit,'Trop de tentatives. Réessayez dans 15 minutes.',429);
        }
    }

    /** Un quota partagé par adresse IP et un autre par identifiant, même si ce dernier est inconnu. */
    public function authenticate(string $email,#[\SensitiveParameter] mixed $password): array {
        $email=strlen(trim($email))<=254?strtolower(trim($email)):'';
        $ip=hash('sha256','ip:'.($_SERVER['REMOTE_ADDR']??''));
        $account=hash('sha256','user:'.$email);
        $s=$this->s;
        $s->tx(fn()=>$this->limit([$ip=>40,$account=>8]));
        $row=$s->one('SELECT * FROM accounts.users WHERE email=?',[$email]);
        $candidate=is_string($password) && strlen($password)<=512?$password:'';
        if (!$row) {
            self::hash($candidate);
            throw new Problem(401,self::FAILURE);
        }
        ensure(password_verify($candidate,$row['password_hash']) && $row['enabled']
            && (!$row['temporary_until'] || $row['temporary_until']>time()),self::FAILURE,401);
        unset($row['password_hash']);
        $s->run('DELETE FROM accounts.attempts WHERE bucket=?',[$account]);
        $s->run('UPDATE accounts.attempts SET attempts=attempts-1 WHERE bucket=? AND attempts>0',[$ip]);
        return $row;
    }

    private function invalidate(int $id): void {
        $this->s->run('DELETE FROM accounts.sessions WHERE account=?',[$id]);
        McpAccess::invalidateAccount($this->s,$id);
        ExerciseReopening::invalidateAccount($this->s,$id);
    }

    private function create(array $data,?Identity $actor): array {
        [$name,$email,$role,$first]=self::details($data);
        ensure(!$actor || $first!==null,'Indiquez le prénom et le nom.');
        ensure(!$this->s->one('SELECT 1 FROM accounts.users WHERE email=?',[$email]),'Un compte utilise déjà cette adresse.',409);
        $id=random_int(Identity::LOCAL_MIN,9999999999999);
        $secret=bin2hex(random_bytes(16));
        $this->s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,?)',
            [$id,$name,$email,$role,self::hash($secret),time()+86400]);
        $this->s->audit('',$actor,'création de compte local',(string)$id,1);
        if ($first!==null) $this->links()->remember($id,$name,$first);
        if ($data['invite']??false) return $this->invite($id);
        return ['temporaryPassword'=>$secret];
    }

    private function invite(int $id): array {
        ensure($this->canInvite(),'L’envoi SMTP est indisponible. Vérifiez les réglages ou utilisez un mot de passe provisoire.',409);
        $user=$this->user($id);
        ensure($user && $user['enabled'] && $user['temporary_until'],'Ce compte ne peut pas recevoir d’invitation.',409);
        return ['delivery'=>[$user['email'],$this->links()->issue($user,true)]];
    }

    /** Même réponse publique pour un refus, un compte inconnu, une erreur SMTP et un envoi accepté. */
    public function requestRecovery(#[\SensitiveParameter] string $email): void {
        $email=strtolower(trim($email));
        if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !$this->canInvite()) return;
        try {
            $delivery=$this->s->tx(function() use ($email) {
                $this->limit([hash('sha256','forgot-ip:'.($_SERVER['REMOTE_ADDR']??''))=>15,
                    hash('sha256','forgot-user:'.$email)=>3]);
                $row=$this->s->one('SELECT id,rev,email FROM accounts.users WHERE email=? AND enabled=1 AND temporary_until=0',[$email]);
                if (!$row) return null;
                return [$row['email'],$this->links()->issue($row,false)];
            });
            if ($delivery) $this->links()->deliver($this->s,$this->cfg,$delivery[0],$delivery[1],false);
        } catch (\Throwable) { /* Ne pas divulguer l'existence du compte ni la réponse SMTP. */ }
    }

    public function redeem(#[\SensitiveParameter] string $token,#[\SensitiveParameter] array $input): void {
        $invalid='Ce lien est invalide, expiré ou déjà utilisé.';
        $links=$this->links();
        ensure($links->find($token)!==null,$invalid,410);
        $password=$input['password']??null;
        self::validatePassword($password);
        ensure($password===($input['repeated']??null),'Les mots de passe ne correspondent pas.');
        $hash=self::hash($password);
        // Relire après la prise du verrou. Même deux envois simultanés ne valident qu'une révision.
        $this->s->tx(function() use ($links,$token,$invalid,$hash) {
            $link=$links->find($token);
            ensure($link!==null,$invalid,410);
            $id=$link['account'];
            $user=$this->user($id);
            $activation=$link['purpose']==='activation';
            ensure($user && $user['enabled'] && $user['rev']===$link['rev']
                && $activation===($user['temporary_until']!==0),$invalid,410);
            $updated=$this->s->run('UPDATE accounts.users SET password_hash=?,temporary_until=0,rev=rev+1
                WHERE id=? AND rev=? AND enabled=1',[$hash,$id,$user['rev']]);
            ensure($updated->rowCount()===1,$invalid,410);
            $this->invalidate($id);
            $this->s->run('DELETE FROM accounts.attempts WHERE bucket=?',[hash('sha256','user:'.$user['email'])]);
            $this->s->audit('',self::identity($this->user($id)),$activation?'activation du compte local':'récupération du compte local',(string)$id,$user['rev']+1);
            $links->forget($id);
        });
    }

    private function reset(array $account,?Identity $actor,bool $invite=false): array {
        $secret=bin2hex(random_bytes(16));
        $this->s->run('UPDATE accounts.users SET password_hash=?,temporary_until=?,rev=rev+1 WHERE id=?',
            [self::hash($secret),time()+86400,$account['id']]);
        $this->invalidate($account['id']);
        if (!$invite && is_file($this->s->root.'/local-access.sqlite')) $this->links()->forget($account['id']);
        $this->s->run('DELETE FROM accounts.attempts WHERE bucket=?',[hash('sha256','user:'.$account['email'])]);
        $this->s->audit('',$actor,$invite?'renvoi de l’invitation locale':'réinitialisation du compte local',(string)$account['id'],$account['rev']+1);
        return ['temporaryPassword'=>$secret];
    }

    public function provision(string $email,?string $name): array {
        ensure(PHP_SAPI==='cli','Opération interdite',403);
        return $this->s->tx(function() use ($email,$name) {
            if ($name!==null) {
                ensure(!$this->s->one('SELECT 1 FROM accounts.users'),'Le premier compte existe déjà.',409);
                return $this->create(['name'=>$name,'email'=>$email,'role'=>'administrator'],null);
            }
            $admin=$this->s->one("SELECT * FROM accounts.users WHERE role='administrator' AND enabled=1 AND email=?",[strtolower(trim($email))]);
            ensure((bool)$admin,'Administrateur local actif introuvable.',404);
            return $this->reset($admin,null);
        });
    }

    public function password(array $user,#[\SensitiveParameter] array $input): void {
        $validated=$this->authenticate($user['email'],$input['current']??null);
        $password=$input['password']??null;
        self::validatePassword($password);
        ensure($password===($input['repeated']??null),'Les mots de passe ne correspondent pas.');
        ensure($password!==$input['current'],'Choisissez un nouveau mot de passe.');
        $hash=self::hash($password);
        $this->s->tx(function() use ($validated,$user,$hash) {
            ensure($validated['id']===$user['id'] && $validated['rev']===$user['rev'] &&
                $this->s->run('UPDATE accounts.users SET password_hash=?,temporary_until=0,rev=rev+1 WHERE id=? AND rev=? AND enabled=1',
                    [$hash,$user['id'],$user['rev']])->rowCount()===1,'Compte modifié. Reconnectez-vous.',409);
            $this->invalidate($user['id']);
            $this->s->audit('',self::identity($this->user($user['id'])),'changement du mot de passe local',(string)$user['id'],$user['rev']+1);
        });
    }

    public function profile(array $user): array {
        $actor=self::identity($user);
        return ['name'=>$user['name'],'email'=>$user['email'],'rev'=>$user['rev'],'role'=>$actor->roleLabel,
            'confirmEmail'=>Smtp::settings($this->s)['enabled']]+$this->links()->nameParts($actor->id,$user['name']);
    }

    /** Routes personnelles. Ne jamais accepter de cible, de rôle, d’état ou de données de l’annuaire. */
    public function editProfile(array $user,string $action,#[\SensitiveParameter] array $input): array {
        $actor=self::identity($user);
        $id=$actor->id;
        $rev=$user['rev'];
        $fields=match($action) {
            'localProfileName'=>['rev','firstName','lastName'],
            'localProfileEmail'=>['rev','email','repeated','current'],
            'localProfileConfirm'=>['rev','email','oldCode','newCode'],
            default=>throw new Problem(403,'Action indisponible.'),
        };
        ensure(!array_diff(array_keys($input),$fields),'Champ inattendu.');
        $s=$this->s;
        if ($action==='localProfileName') {
            [$name,,,$first]=self::details($input+['email'=>$user['email'],'role'=>$user['role']]);
            ensure($first!==null,'Indiquez le prénom et le nom.');
            $s->tx(function() use ($s,$actor,$id,$rev,$name,$first) {
                ensure($s->run('UPDATE accounts.users SET name=?,rev=rev+1 WHERE id=? AND rev=? AND enabled=1',
                    [$name,$id,$rev])->rowCount()===1,'Compte modifié. Rouvrez votre profil.',409);
                $s->run('UPDATE accounts.sessions SET rev=rev+1 WHERE account=? AND rev=?',[$id,$rev]);
                $this->links()->remember($id,$name,$first);
                $s->audit('',$actor,'modification du nom du compte local',(string)$id,$rev+1);
            });
            return [];
        }
        [,$email]=self::details(['email'=>$input['email']??null,'role'=>$user['role'],'name'=>$user['name']]);
        ensure($email!==$user['email'],'Indiquez une nouvelle adresse e-mail.');
        if ($action==='localProfileEmail') {
            ensure($email===strtolower(trim(plain($input['repeated']??null,254))),'Les adresses ne correspondent pas.');
            $verified=$this->authenticate($user['email'],$input['current']??null);
            ensure($verified['id']===$id && $verified['rev']===$rev,'Compte modifié. Reconnectez-vous.',409);
            if (Smtp::settings($s)['enabled']) {
                $s->tx(fn()=>$this->limit([hash('sha256','address:'.$id)=>3,hash('sha256','address-to:'.$email)=>3]));
                $this->links()->sendAddressCodes($s,$this->cfg,$user,$email);
                return ['pending'=>true];
            }
        } else {
            $this->links()->confirmAddress($user,$email,$input);
        }
        $s->tx(function() use ($s,$actor,$id,$rev,$email) {
            ensure(!$s->one('SELECT 1 FROM accounts.users WHERE email=?',[$email]),'Cette adresse est indisponible.',409);
            ensure($s->run('UPDATE accounts.users SET email=?,rev=rev+1 WHERE id=? AND rev=? AND enabled=1',
                [$email,$id,$rev])->rowCount()===1,'Compte modifié. Rouvrez votre profil.',409);
            $this->invalidate($id);
            $s->audit('',$actor,'modification de l’adresse de connexion locale',(string)$id,$rev+1);
        });
        return [];
    }

    public function manage(Identity $actor,string $action,#[\SensitiveParameter] array $input): array {
        $actor->administrator();
        ensure($actor->local,'Comptes locaux indisponibles',403);
        if ($action==='localUsers') return ['users'=>$this->users(),'canInvite'=>$this->canInvite()];
        $actorRow=$this->user($actor->id);
        ensure($actorRow!==null,'Compte indisponible',403);
        try {
            $verified=$this->authenticate($actorRow['email'],$input['adminPassword']??null);
        } catch (Problem $e) {
            if ($e->getCode()===401) throw new Problem(403,'Vérifiez votre mot de passe administrateur.');
            throw $e;
        }
        unset($input['adminPassword']);
        $result=$this->s->tx(function() use ($actor,$action,$input,$verified) {
            $current=$this->user($actor->id);
            ensure($current && $verified['id']===$actor->id && $verified['rev']===$current['rev'],'Compte modifié',409);
            self::identity($current)->administrator();
            $result=[];
            if ($action==='localUserCreate') {
                ensure(is_bool($input['invite']??false),'Mode d’invitation inconnu.');
                if ($input['invite']??false) $this->limit([hash('sha256','invite:'.strtolower(trim(plain($input['email']??null,254))))=>5]);
                $result=$this->create($input,$actor);
            } else {
                $id=$input['id']??null;
                ensure(is_int($id) && $id!==$actor->id,'Impossible de modifier votre propre compte ici.',403);
                $row=$this->user($id);
                ensure($row && $row['rev']===($input['rev']??null),'Compte modifié. Rouvrez la liste.',409);
                if ($action==='localUserInvite') {
                    ensure($row['enabled'] && $row['temporary_until'],'Ce compte ne peut pas recevoir d’invitation.',409);
                    // Un renvoi révoque également un éventuel mot de passe provisoire et ses sessions.
                    $this->limit([hash('sha256','invite:'.$row['email'])=>5]);
                    $this->reset($row,$actor,true);
                    $result=$this->invite($id);
                } elseif ($action==='localUserReset') {
                    ensure((bool)$row['enabled'],'Réactivez ce compte avant de renouveler son mot de passe.');
                    $result=$this->reset($row,$actor);
                } else {
                    ensure($action==='localUserUpdate' && is_bool($input['enabled']??null),'Modification inconnue.');
                    [$name,$email,$role,$first]=self::details($input);
                    ensure($first!==null || $name===$row['name'],'Indiquez le prénom et le nom.');
                    ensure(!$this->s->one('SELECT 1 FROM accounts.users WHERE email=? AND id<>?',[$email,$id]),
                        'Un compte utilise déjà cette adresse.',409);
                    $this->s->run('UPDATE accounts.users SET name=?,email=?,role=?,enabled=?,rev=rev+1 WHERE id=?',
                        [$name,$email,$role,(int)$input['enabled'],$id]);
                    $this->invalidate($id);
                    if ($row['role']!==$role || (bool)$row['enabled']!==$input['enabled'] || $row['email']!==$email) {
                        Contacts::withdraw($this->s,$id,$input['enabled']?$role:null);
                    }
                    $this->s->audit('',$actor,$input['enabled']?'modification du compte local':'désactivation du compte local',(string)$id,$row['rev']+1);
                    if ($first!==null) $this->links()->remember($id,$name,$first);
                    if (!$input['enabled']) Language::forget($this->s->root,$id);
                }
            }
            return $result;
        });
        if (isset($result['delivery'])) {
            [$email,$token]=$result['delivery'];
            $result=['invitationSent'=>$this->links()->deliver($this->s,$this->cfg,$email,$token,true)];
        }
        return $result+['users'=>$this->users(),'canInvite'=>$this->canInvite()];
    }
}
