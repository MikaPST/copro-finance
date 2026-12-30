<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Décision locale du portail, séparée des autorisations de l’émetteur WordPress. */
final class WordPressAuthority {
    public const PROTECTED_OPS=['claim','adminProfile','adminPolicy','transfer'];
    private const DENIED='Ce compte n’est pas habilité à administrer ce portail.';
    private const CHANGED='Les autorisations ont changé. Actualisez la liste et vérifiez à nouveau.';
    private const IO='Le dossier privé du portail est indisponible. Vérifiez ses permissions.';
    private const KEY='Code administrateur absent, incorrect ou expiré. Vérifiez administrator.key dans le dossier privé de configuration.';
    private const STATE='/.wordpress-authority.json';
    private const REVIEWS='/.wordpress-reviews.json';
    private const PENDING='/.wordpress-owner.pending';

    public static function validDefault(mixed $profile): bool {
        return in_array($profile,['','administrator',ProfileIds::OWNER,ProfileIds::COUNCIL],true);
    }

    public static function validChoice(mixed $profile): bool {
        return self::validDefault($profile) || in_array($profile,['inherit',ProfileIds::MANAGER],true);
    }

    private static function fingerprint(string $issuer,int $wp,string $subject): string {
        ensure($wp>0 && $wp<Identity::LOCAL_MIN && preg_match('/^[a-f0-9]{32}$/D',$subject)===1,self::DENIED,403);
        return hash('sha256',encode([$issuer,$wp,$subject]));
    }

    private static function read(string $path): ?array {
        clearstatcache(true,$path);
        ensure(!is_link($path),self::IO,503);
        if (!file_exists($path)) return null;
        ensure(is_file($path) && filesize($path)<=2097152,self::IO,503);
        $data=json_decode((string)@file_get_contents($path),true,10);
        ensure(is_array($data),self::IO,503);
        return $data;
    }

    private static function write(string $path,#[\SensitiveParameter] string $data): void {
        $tmp=$path.'.'.identifier().'.tmp';
        $fp=@fopen($tmp,'xb');
        ensure($fp!==false,self::IO,503);
        try {
            try {ensure(fwrite($fp,$data)===strlen($data) && fflush($fp) && fsync($fp),self::IO,503);}
            finally {fclose($fp);}
            ensure(!is_link($path) && @rename($tmp,$path),self::IO,503);
        } finally {if (is_file($tmp)) @unlink($tmp);}
    }

    private static function locked(Store $s,callable $fn): mixed {
        $path=$s->root.'/.wordpress-authority.lock';
        $fp=is_link($path)?false:@fopen($path,'c');
        ensure((bool)$fp,self::IO,503);
        try {
            ensure(flock($fp,LOCK_EX|LOCK_NB),'Une modification de droits est en cours. Réessayez.',409);
            return $fn();
        } finally {fclose($fp);}
    }

    private static function policy(Store $s): ?array {
        $policy=self::read($s->root.self::STATE);
        if ($policy===null) return null;
        ensure(is_string($policy['principal']??null) && preg_match('/^[a-f0-9]{64}$/D',$policy['principal'])
            && self::validDefault($policy['default']??null) && is_array($policy['choices']??null),self::IO,503);
        return $policy;
    }

    /** Une ancienne autorisation individuelle ne suffit jamais à établir la titularité. */
    public static function isPrincipal(Store $s,Identity $actor): bool {
        if (!$actor->oidc || !$actor->admin || file_exists($s->root.self::PENDING)) return false;
        $policy=self::policy($s);
        if (!$policy) return false;
        $row=$s->one("SELECT issuer,wp_id,subject FROM oidc_accounts WHERE id=? AND last_role='administrator'",[$actor->id]);
        return $row && hash_equals($policy['principal'],self::fingerprint($row['issuer'],(int)$row['wp_id'],$row['subject']));
    }

    public static function withAuthorityLock(Store $s,callable $fn): mixed {
        return self::locked($s,$fn);
    }

    public static function install(Store $s,string $issuer,#[\SensitiveParameter] array $profile): void {
        ensure(($profile['authority']??null)==='principal' && $profile['copro_role']==='administrator'
            && self::policy($s)===null,self::DENIED,403);
        $key=self::fingerprint($issuer,$profile['wp_id'],$profile['sub']);
        self::write($s->root.self::STATE,encode(['principal'=>$key,'default'=>'','choices'=>[]]));
    }

    /** Vérification aussi sur les sessions existantes, les clés MCP et les envois en arrière-plan. */
    public static function check(Store $s,string $issuer,#[\SensitiveParameter] array $profile,bool $ownerOnly=false): void {
        $authority=$profile['authority']??'legacy';
        if ($profile['copro_role']!=='administrator') {
            ensure(!$ownerOnly,self::DENIED,403);
            return;
        }
        $policy=self::policy($s);
        if ($policy===null) {
            // Les comptes antérieurement autorisés n’acquièrent pas la propriété à la connexion.
            ensure(in_array($authority,['legacy','principal'],true),self::DENIED,403);
            return;
        }
        $key=self::fingerprint($issuer,$profile['wp_id'],$profile['sub']);
        $principal=hash_equals($policy['principal'],$key);
        ensure($principal ? $authority==='principal' : (!$ownerOnly && $authority==='delegate'
            && ($policy['choices'][$key]??$policy['default'])==='administrator'),self::DENIED,403);
    }

    private static function proofFile(): string {
        $dir=dirname(Installer::path());
        $web=realpath(PHP_SAPI==='cli'?dirname(__DIR__,2).'/public':($_SERVER['DOCUMENT_ROOT']??''));
        $path=realpath($dir);
        ensure($web && $path && !is_link($dir) && !is_link(Installer::path()) &&
            !str_starts_with(strtolower($path.DIRECTORY_SEPARATOR),strtolower($web.DIRECTORY_SEPARATOR)),self::IO,503);
        return $path.'/administrator.key';
    }

    public static function issue(Store $s): string {
        ensure(PHP_SAPI==='cli',self::DENIED,403);
        return self::locked($s,static function() {
            $code=bin2hex(random_bytes(32));
            self::write(self::proofFile(),$code."\n");
            return $code;
        });
    }

    private static function consume(#[\SensitiveParameter] mixed $proof): void {
        $path=self::proofFile();
        clearstatcache(true,$path);
        ensure(is_string($proof) && strlen($proof)<=120 && is_file($path) && !is_link($path),self::KEY,403);
        $made=@filemtime($path);
        $key=trim((string)@file_get_contents($path,false,null,0,130));
        ensure($made && $made<=time() && $made+600>time() && filesize($path)<=128
            && preg_match('/^[0-9a-f]{64}$/D',$key) && hash_equals($key,trim($proof)),self::KEY,403);
        ensure(@unlink($path),self::IO,503);
    }

    private static function previews(Store $s): array {
        return array_filter(self::read($s->root.self::REVIEWS)??[],static fn($r)=>is_array($r) && ($r['until']??0)>time());
    }

    /** Seul un choix individuel explicitement non administrateur peut se passer de la preuve. */
    private static function requiresProof(Store $s,array $context): bool {
        return $context['op']!=='adminProfile'
            || !in_array($context['profile']??null,['',ProfileIds::OWNER,ProfileIds::COUNCIL,ProfileIds::MANAGER],true)
            || self::policy($s)===null;
    }

    /** Le code du serveur ne quitte jamais le portail. Chaque aperçu est lié à une session et une opération. */
    public static function directory(Store $s,OidcClient $client,string $issuer,#[\SensitiveParameter] string $token,
        #[\SensitiveParameter] array $actor,#[\SensitiveParameter] string $session,#[\SensitiveParameter] array $p): array {
        $op=$p['op']??null;
        $version=$actor['connectVersion']??null;
        $protected=in_array($op,self::PROTECTED_OPS,true);
        $send=static fn(array $input)=>$client->directory($token,$input,$version);
        if ($op!=='apply') {
            if ($protected) {
                self::check($s,$issuer,$actor,true);
                ensure(($actor['authority']??null)===($op==='claim'?'legacy':'principal')
                    && ($p['id']??null)!==$actor['wp_id'],self::DENIED,403);
            }
            $result=$send($p);
            if (isset($result['authority'])) {
                ensure($result['authority']['self']===$actor['wp_id'] && $result['authority']['state']===$actor['authority'],self::CHANGED,409);
            }
            if (isset($result['review'])) {
                if ($protected) $result['requiresProof']=self::requiresProof($s,$p);
                self::locked($s,static function() use ($s,$p,$op,$result,$session) {
                    $pending=self::previews($s);
                    ensure(count($pending)<512,'Trop de vérifications en cours. Réessayez dans cinq minutes.',429);
                    $pending[hash_hmac('sha256',$result['review'],$session)]=['op'=>$op,'until'=>time()+300]
                        +array_intersect_key($p,array_flip(['id','profile','defaultProfile','notify']));
                    self::write($s->root.self::REVIEWS,encode($pending));
                });
            }
            return $result;
        }
        ensure(is_string($p['review']??null) && preg_match('/^[0-9a-f]{64}$/D',$p['review'])
            && ($p['confirm']??null)===true && !array_diff(array_keys($p),['op','review','confirm','proof']),self::CHANGED,409);
        return self::locked($s,static function() use ($s,$issuer,$send,$p,$actor,$session) {
            $pending=self::previews($s);
            $key=hash_hmac('sha256',$p['review'],$session);
            $context=$pending[$key]??null;
            ensure(is_array($context),self::CHANGED,409);
            $op=$context['op'];
            $sensitive=in_array($op,self::PROTECTED_OPS,true);
            if ($sensitive) {
                self::check($s,$issuer,$actor,true);
                ensure(($actor['authority']??null)===($op==='claim'?'legacy':'principal'),self::DENIED,403);
                // La décision vient de l’aperçu conservé sur le serveur. Consommer aussi la clé d’un ancien écran.
                if (self::requiresProof($s,$context) || array_key_exists('proof',$p)) self::consume($p['proof']??null);
            }
            unset($pending[$key]);
            self::write($s->root.self::REVIEWS,encode($pending));
            $handover=$op==='claim' || $op==='transfer';
            if ($handover) self::begin($s,$issuer,$op,$context['id']??$actor['wp_id'],$actor['wp_id']);
            $result=$send(['op'=>'apply','review'=>$p['review'],'confirm'=>true]);
            if (!$sensitive) {
                ensure(in_array($result['applied']??null,$op==='rules'?['rules']:['exclude','restore'],true),self::CHANGED,409);
                return $result;
            }
            ensure($result['applied']===$op && $result['id']===($context['id']??$actor['wp_id']),self::CHANGED,409);
            $owner=self::fingerprint($issuer,$actor['wp_id'],$actor['sub']);
            $policy=self::policy($s)??['principal'=>$owner,'default'=>'','choices'=>[]];
            if ($handover) {
                $next=self::fingerprint($issuer,$result['id'],$result['sub']);
                ensure($result['profile']==='administrator' && ($op==='claim' ? $next===$owner :
                    (($policy['choices'][$next]??null)==='administrator' && $next!==$owner)),self::CHANGED,409);
                $policy['principal']=$next;
                unset($policy['choices'][$next]);
                if ($op==='transfer') $policy['choices'][$owner]='';
            } elseif ($op==='adminPolicy') {
                ensure($result['defaultProfile']===$context['defaultProfile'] && $result['notify']===$context['notify'],self::CHANGED,409);
                if ($policy['default']===$context['defaultProfile']) return ['applied'=>$op,'id'=>$result['id']];
                $policy['default']=$context['defaultProfile'];
            } else {
                $choice=$context['profile'];
                // Un ancien administrateur retrouve le profil ordinaire de ses rôles WordPress.
                ensure($choice==='inherit' ? ($result['profile']!=='administrator' || $policy['default']==='administrator')
                    : $result['profile']===$choice,self::CHANGED,409);
                if ($result['sub']!=='') {
                    $next=self::fingerprint($issuer,$result['id'],$result['sub']);
                    if ($choice==='inherit') unset($policy['choices'][$next]);
                    else $policy['choices'][$next]=$choice;
                } else ensure($result['profile']==='',self::CHANGED,409);
            }
            self::commit($s,$issuer,$policy,$op,$result['id'],$actor['wp_id']);
            if ($handover) @unlink($s->root.self::PENDING);
            return ['applied'=>$op,'id'=>$result['id']];
        });
    }

    private static function commit(Store $s,string $issuer,array $policy,string $op,int $target,int $actor): void {
        self::write($s->root.self::STATE,encode($policy));
        $s->tx(static function() use ($s,$issuer,$policy,$op,$target,$actor) {
            $rows=$s->all('SELECT id,wp_id,subject,last_role FROM oidc_accounts WHERE issuer=?',[$issuer]);
            foreach ($rows as $row) {
                $wp=(int)$row['wp_id'];
                $key=self::fingerprint($issuer,$wp,$row['subject']);
                $affected=match($op) {
                    'claim'=>$wp!==$actor && $row['last_role']==='administrator',
                    'adminProfile'=>$wp===$target,
                    'transfer'=>$wp===$target || $wp===$actor,
                    'adminPolicy'=>$wp!==$actor && !isset($policy['choices'][$key]) && $row['last_role']==='administrator',
                    'recover'=>$row['last_role']==='administrator' || $wp===$target,
                };
                if (!$affected) continue;
                $id=(int)$row['id'];
                $s->run('DELETE FROM oidc_sessions WHERE account=?',[$id]);
                McpAccess::invalidateAccount($s,$id);
                ExerciseReopening::invalidateAccount($s,$id);
                $role=$policy['principal']===$key?'administrator':($policy['choices'][$key]??$policy['default']);
                if ($role!==$row['last_role']) Contacts::withdraw($s,$id,$role);
                if ($role==='') Language::forget($s->root,$id);
            }
        });
    }

    /** Permet de terminer une désignation si la réponse de WordPress se perd après sa validation. */
    private static function begin(Store $s,string $issuer,string $op,int $id,int $actor): void {
        $before=hash('sha256',encode([$issuer,self::policy($s)]));
        self::write($s->root.self::PENDING,encode(compact('before','op','id','actor')));
    }

    /** La reprise exige un accès à la console du serveur et un contrôle de disponibilité par Connect. */
    public static function recover(Store $s,OidcClient $client,string $issuer,int $id,callable $confirm): void {
        ensure(PHP_SAPI==='cli',self::DENIED,403);
        self::locked($s,static function() use ($s,$client,$issuer,$id,$confirm) {
            $pending=self::read($s->root.self::PENDING);
            $policy=self::policy($s);
            $resume=($pending['id']??0)===$id && ($pending['before']??'')===hash('sha256',encode([$issuer,$policy]));
            $inspect=$client->principal($id,null,$resume);
            ensure($confirm($inspect['name'])===true,'Reprise annulée.',409);
            if ($inspect['current']) {
                ensure($client->principal($id,null,true)===$inspect,self::CHANGED,409);
                $next=self::fingerprint($issuer,$id,$inspect['sub']);
                if ($pending['op']==='transfer') {
                    ensure(($policy['choices'][$next]??null)==='administrator',self::DENIED,403);
                    $policy['choices'][$policy['principal']]='';
                    unset($policy['choices'][$next]);
                    $policy['principal']=$next;
                } else $policy=['principal'=>$next,'default'=>'','choices'=>[]];
                self::commit($s,$issuer,$policy,$pending['op'],$id,$pending['actor']);
            } else {
                self::begin($s,$issuer,'recover',$id,0);
                $recovered=$client->principal($id,$inspect['stamp']);
                $policy=['principal'=>self::fingerprint($issuer,$id,$recovered['sub']),'default'=>'','choices'=>[]];
                self::commit($s,$issuer,$policy,'recover',$id,0);
            }
            @unlink($s->root.self::PENDING);
            $s->audit('',null,'wordpress.recover','wp:'.$id);
        });
    }
}
