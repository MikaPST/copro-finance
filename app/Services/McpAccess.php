<?php
declare(strict_types=1);
namespace CoproFinance;

/** Le compte administrateur pilote l'accès. Le client MCP ne reçoit jamais la session du site. */
final class McpAccess {
    public static function origin(array $config): string {
        $host=$_SERVER['HTTP_HOST']??'';
        if (PHP_SAPI==='cli-server' && ($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1'
            && $host==='127.0.0.1:'.($_SERVER['SERVER_PORT']??'') && ($_SERVER['SERVER_NAME']??'')==='127.0.0.1') {
            return 'http://'.$host;
        }
        ensure(preg_match('~^https://[a-z0-9.-]+$~iD',$config['portal'])===1,'Portail non configuré',503);
        return $config['portal'];
    }

    private static function installed(Store $s): bool {
        return $s->hasTable('mcp_read_access');
    }

    /** À appeler lors d'un changement d'habilitation, même si ce compte n'a pas sa propre clé. */
    public static function invalidateAccount(Store $s,int $id): void {
        if (!self::installed($s)) return;
        if ($s->hasTable('mcp_grant_options')) {
            $s->run('DELETE FROM mcp_read_access WHERE admin IN (SELECT admin FROM mcp_grant_options WHERE issuer=?)',[$id]);
        }
        $s->run('DELETE FROM mcp_read_access WHERE admin=?',[$id]);
    }

    private static function tokenHash(array $config,string $url,#[\SensitiveParameter] string $secret): string {
        // Une clé liée à OpenID Connect doit aussi rester illisible par un ancien portail.
        $prefix=Access::mode($config)==='wordpress_oidc'?"mcp-oidc-v1\n":'';
        return hash('sha256',$prefix.$url."\n".$secret);
    }

    private static function scope(Store $s,int $admin): array {
        return $s->all("SELECT e.id,e.start,e.end,e.state,e.rev,e.actual_status FROM exercises e
            JOIN mcp_read_scope a ON a.exercise=e.id WHERE a.admin=? AND e.state<>'Archivé' ORDER BY e.id DESC",[$admin]);
    }

    /**
     * Pour OpenID Connect, l'identifiant opaque change avec le jeton et l'habilitation.
     * Les anciens identifiants aléatoires de 32 caractères ne peuvent jamais correspondre.
     * La version provient de la session lors de la création et de WordPress à chaque lecture.
     */
    private static function oidcGrantId(#[\SensitiveParameter] array $config,int $admin,
        #[\SensitiveParameter] string $version,#[\SensitiveParameter] string $tokenHash): string {
        ensure($admin>=Identity::OIDC_MIN && preg_match('/\A[a-f0-9]{32}\z/',$version)===1,'Accès refusé',403);
        $oidc=OidcClient::settings($config['oidc']??[]);
        return hash('sha256',encode(['mcp-oidc',$oidc['issuer'],$oidc['client_id'],$admin,$version,$tokenHash]));
    }

    private const DEFAULTS=['kpi'=>true,'mode'=>'read','documents'=>[]];

    private static function grant(Store $s,int $id): ?array {
        if (!self::installed($s)) return null;
        return $s->one('SELECT admin,grant_id,token_hash,expires FROM mcp_read_access WHERE admin=?',[$id]);
    }

    private static function options(Store $s,int $id): ?array {
        return !$s->hasTable('mcp_grant_options')?null:
            $s->one('SELECT issuer,delegated,claimed,policy FROM mcp_grant_options WHERE admin=?',[$id]);
    }

    public static function delegated(Portal $portal): bool {
        $u=$portal->user;
        if (!$u->edit || $u->admin || !$portal->s->hasTable('mcp_grant_options')) return false;
        return (bool)$portal->s->one("SELECT 1 FROM mcp_read_access g JOIN mcp_grant_options o ON o.admin=g.admin
            JOIN mcp_read_scope a ON a.admin=g.admin JOIN exercises e ON a.exercise=e.id
            WHERE g.admin=? AND o.delegated=1 AND g.expires>? AND e.state<>'Archivé' LIMIT 1",[$u->id,time()]);
    }

    /** Le mode de synthèse sert à l’affichage. Chaque opération relit son propre droit. */
    private static function rights(array $policy): array {
        $featureModes=$policy['featureModes']??null;
        $distinct=$featureModes===null?[]:array_unique(array_values($featureModes));
        $mode=$featureModes===null?$policy['mode']:(count($distinct)>1?'mixed':($distinct[0]??'read'));
        return compact('mode','featureModes')+['kpi'=>$policy['kpi'],'documents'=>$policy['documents'],
            'creations'=>McpDrafts::permissions($policy),'detail'=>$policy['detail']??false];
    }

    private static function summary(Store $s,?array $grant,?array $options,?string $notice=null): array {
        $policy=$options?decode($options['policy']):self::DEFAULTS;
        $allowed=$grant && $notice===null?array_column(self::scope($s,(int)$grant['admin']),'id'):[];
        $eligible=$allowed && $grant['expires']>time();
        $claimed=$grant && (!$options || $options['claimed']);
        return ['grant'=>$grant['grant_id']??null,'expires'=>$grant?gmdate('c',(int)$grant['expires']):null,
            'active'=>$eligible && $claimed,'eligible'=>$eligible,'claimed'=>$claimed,'allowed'=>$allowed]+self::rights($policy);
    }

    public static function settings(Portal $portal,array $config): array {
        $s=$portal->s;
        $u=$portal->user;
        ensure($u->admin || self::delegated($portal),'Aucune délégation active.',403);
        $grant=self::grant($s,$u->id);
        $options=self::options($s,$u->id);
        $notice=null;
        $updateRequired=false;
        if ($u->admin && Access::mode($config)==='wordpress_oidc') {
            $version=$u->oidcVersion();
            if ($version===null) {
                $updateRequired=true;
                $notice='Mettez à jour Copro Finance Connect dans WordPress avant de connecter un assistant.';
            } elseif ($grant && !hash_equals($grant['grant_id'],self::oidcGrantId($config,$u->id,$version,$grant['token_hash']))) {
                $notice='L’ancienne clé est inactive. Créez un nouvel accès et choisissez les exercices à partager.';
            }
        }
        $summary=self::summary($s,$grant,$options,$notice);
        $selected=$summary['documents'];
        unset($summary['documents']);
        $members=$delegations=$proposals=[];
        if ($u->admin) {
            $members=CouncilDirectory::members($s,$config);
            if ($s->hasTable('mcp_grant_options')) {
                $names=array_column($members,'name','id');
                foreach ($s->all('SELECT admin FROM mcp_grant_options WHERE delegated=1 ORDER BY admin') as $row) {
                    $id=(int)$row['admin'];
                    $delegations[]=['id'=>$id,'name'=>$names[$id]??I18n::t('Compte indisponible')]+
                        self::summary($s,self::grant($s,$id),self::options($s,$id));
                }
                $proposals=McpDrafts::pending($portal,$names);
            }
        }
        $exercises=$s->all("SELECT id,state FROM exercises WHERE state<>'Archivé' ORDER BY id DESC");
        if (!$u->admin) $exercises=array_values(array_filter($exercises,fn($r)=>in_array($r['id'],$summary['allowed'],true)));
        $documents=McpDocuments::available($s,$u->admin?null:$selected);
        if (!$u->admin) {
            $available=array_column($documents,'file');
            $selected=array_values(array_filter($selected,fn($doc)=>in_array($doc['file'],$available,true)));
        }
        return ['admin'=>$u->admin,'url'=>self::origin($config).'/?action=mcp']+$summary+
            compact('exercises','members','delegations','proposals','documents','selected')
            +($notice===null?[]:['notice'=>I18n::t($notice)])+($updateRequired?['updateRequired'=>true]:[]);
    }

    /** admin est le bénéficiaire historique de la clé. issuer est le responsable de la délégation. */
    private static function verifyChange(Portal $portal,array $config,array $input): array {
        $u=$portal->user;
        ensure($u->admin || self::delegated($portal),'Aucune délégation active.',403);
        $id=$u->id;
        if (array_key_exists('member',$input)) {
            $u->administrator();
            $id=$input['member'];
            ensure(is_int($id) && $id>0 && $id!==$u->id,'Membre indisponible.',403);
        }
        $grant=self::grant($portal->s,$id);
        $options=self::options($portal->s,$id);
        if ($grant && $id!==$u->id) ensure((bool)($options['delegated']??false),'Accès refusé',403);
        ensure(($input['confirm']??null)===true,'Confirmez cette opération.');
        ensure(array_key_exists('grant',$input) && $input['grant']===($grant['grant_id']??null),
            'L’accès a changé. Rouvrez les paramètres.',409);
        return [$id,$grant,$options];
    }

    private static function selection(Store $s,array $input): array {
        $years=$input['exercises']??null;
        $days=$input['days']??null;
        ensure(in_array($days,[1,7,30],true),'Durée non disponible.');
        $all=array_column($s->all("SELECT id,state FROM exercises WHERE state<>'Archivé'"),'state','id');
        ensure(is_array($years) && array_is_list($years) && count($years)>0 && count($years)<=count($all),
            'Sélectionnez un ou plusieurs exercices.');
        $selected=[];
        foreach ($years as $year) {
            ensure(is_string($year) && isset($all[$year]) && !isset($selected[$year]),'Exercice indisponible ou en double.');
            $selected[$year]=$all[$year];
        }
        $perFeature=array_key_exists('featureModes',$input);
        if ($perFeature) {
            ensure(!array_key_exists('mode',$input) && !array_key_exists('creations',$input),
                'Choisissez les droits par fonctionnalité sans ajouter de mode global.');
            $input+=['kpi'=>false];
        }
        $input+=self::DEFAULTS;
        $kpi=$input['kpi'];
        $mode=$input['mode'];
        ensure(is_bool($kpi) && in_array($mode,['read','propose','direct'],true),'Droits invalides.');
        ensure($mode==='read' || in_array('Brouillon',$selected,true),'Sélectionnez un brouillon pour autoriser l’écriture.');
        $documents=McpDocuments::selection($s,$years,$input['documents']);
        $policy=compact('kpi','documents');
        if ($perFeature) {
            $modes=$input['featureModes'];
            ensure(is_array($modes) && count($modes)<=count(McpDrafts::KINDS),'Droits par fonctionnalité invalides.');
            foreach ($modes as $kind=>$level) {
                ensure(in_array($kind,McpDrafts::KINDS,true) && in_array($level,['read','propose','direct'],true),
                    'Fonctionnalité ou niveau de droit inconnu.');
            }
            ensure(!in_array('direct',$modes,true) || ($input['confirmDirect']??null)===true,
                'Confirmez les fonctionnalités en écriture directe.');
            $policy['featureModes']=$modes;
        } else {
            $policy=compact('kpi','mode','documents');
        }
        ensure($kpi || $documents || McpDrafts::modes($policy),'Sélectionnez au moins un droit.');
        if (array_key_exists('detail',$input)) {
            ensure(is_bool($input['detail']),'Choix de détail invalide.');
            if ($input['detail']) {
                ensure($kpi && $documents,'Le détail exige les indicateurs et au moins un PDF autorisé.');
                $policy['detail']=true;
            }
        }
        if (array_key_exists('creations',$input)) {
            $kinds=$input['creations'];
            ensure(is_array($kinds) && array_is_list($kinds) && count($kinds)<=count(McpDrafts::KINDS)
                && (($mode==='read')===(!$kinds)),'Choisissez les fiches que l’assistant peut créer.');
            $seen=[];
            foreach ($kinds as $kind) {
                ensure(is_string($kind) && in_array($kind,McpDrafts::KINDS,true) && !isset($seen[$kind]),'Droit de création invalide.');
                $seen[$kind]=true;
            }
            if ($kinds) $policy['creations']=$kinds;
        }
        if ($perFeature || isset($policy['creations'])) {
            $enabled=Modules::settings($s)['enabled'];
            foreach (McpDrafts::modes($policy) as $kind=>$level) {
                $finance=in_array($kind,McpDrafts::FINANCE,true);
                ensure($finance || !empty($enabled[$kind]),'Fonctionnalité désactivée.');
                if ($level==='read') continue;
                ensure(in_array('Brouillon',$selected,true),'Sélectionnez un brouillon pour autoriser l’écriture.');
                if ($finance) ensure($kpi && array_filter($documents,fn($d)=>$selected[$d['exercise']]==='Brouillon'),
                    'Pour les lignes comptables, autorisez les KPI et au moins un PDF du brouillon.');
            }
        }
        return [$years,time()+$days*86400,$policy];
    }

    /** Les clés à droits détaillés ne doivent jamais devenir des clés KPI sur un ancien portail. */
    private static function extendedHash(string $hash,int $version): string {
        return hash('sha256',"mcp-granular-v".$version."\n".$hash);
    }

    private static function policyVersion(array $policy): int {
        return array_key_exists('featureModes',$policy)?3:(isset($policy['creations'])?2:1);
    }

    public static function issue(Portal $portal,array $config,array $input): array {
        [$id,$current,$options]=self::verifyChange($portal,$config,$input);
        $s=$portal->s;
        $u=$portal->user;
        $oidc=Access::mode($config)==='wordpress_oidc';
        $delegated=!$u->admin || $id!==$u->id;
        $claimed=$id===$u->id;
        if ($u->admin) {
            [$years,$expires,$policy]=self::selection($s,$input);
            $issuer=$u->id;
            $version=$u->oidcVersion();
            if ($oidc) ensure($version!==null,'Mettez à jour Copro Finance Connect dans WordPress avant de connecter un assistant.',403);
            if ($delegated) {
                ensure(in_array($id,array_column(CouncilDirectory::members($s,$config),'id'),true),'Compte du conseil indisponible.',403);
                if ($oidc) {
                    $policy['issuerBinding']=self::issuerBinding($issuer,$version);
                    $version=OidcAuth::membership($s,$config,$id,'mcp_council')['version'];
                }
            }
        } else {
            ensure(!array_diff(array_keys($input),['grant','confirm']),'La délégation est définie par l’administrateur.',403);
            // Ni la portée, ni la date, ni une habilitation révoquée ne peuvent être renouvelées par le membre.
            $ctx=self::check($s,$config,$current,$options,$oidc?null:new LocalAccounts($s));
            $version=$ctx['version'];
            $issuer=(int)$options['issuer'];
            $years=array_column($ctx['scope'],'id');
            $expires=(int)$current['expires'];
            $policy=decode($options['policy']);
        }
        $extended=$delegated || $policy!==self::DEFAULTS;
        if (!self::installed($s) || ($extended && !$s->hasTable('mcp_grant_options'))) {
            ensure(!$s->isMaria() && (bool)$s->one("SELECT 1 FROM schema_migrations WHERE version='007.sql'"),
                'Mettez le schéma à jour avant la connexion.',409);
            $s->schema();
        }
        $secret='ofr_'.bin2hex(random_bytes(32));
        $hash=self::tokenHash($config,self::origin($config).'/?action=mcp',$secret);
        if ($extended) $hash=self::extendedHash($hash,self::policyVersion($policy));
        $grantId=$oidc?self::oidcGrantId($config,$id,$version,$hash):identifier();
        $s->run('DELETE FROM mcp_read_access WHERE admin=?',[$id]);
        $s->run('INSERT INTO mcp_read_access(admin,grant_id,token_hash,expires) VALUES(?,?,?,?)',[$id,$grantId,$hash,$expires]);
        foreach ($years as $year) $s->run('INSERT INTO mcp_read_scope(admin,exercise) VALUES(?,?)',[$id,$year]);
        if ($extended) {
            $s->run('INSERT INTO mcp_grant_options(admin,issuer,delegated,claimed,policy) VALUES(?,?,?,?,?)',
                [$id,$issuer,(int)$delegated,(int)$claimed,encode($policy)]);
        }
        $levels=[];
        foreach (McpDrafts::modes($policy) as $kind=>$level) $levels[]=$kind.'='.$level;
        $s->audit('',$u,$claimed?'création accès MCP':'délégation MCP',
            $id.' · '.self::rights($policy)['mode'].' · '.($policy['kpi']?'KPI · ':'').count($policy['documents']).' PDF · '.implode(', ',$years)
                .(!empty($policy['detail'])?' · détail des charges':'').' · '.implode(', ',$levels));
        return ['settings'=>self::settings($portal,$config)]+($claimed?['token'=>$secret]:[]);
    }

    public static function revoke(Portal $portal,array $config,array $input): array {
        [$id,$current]=self::verifyChange($portal,$config,$input);
        ensure($current!==null,'Accès déjà désactivé.',409);
        $portal->s->run('DELETE FROM mcp_read_access WHERE admin=?',[$id]);
        $portal->s->audit('',$portal->user,'révocation accès MCP',(string)$id);
        return $portal->user->admin?self::settings($portal,$config):['active'=>false,'eligible'=>false,'grant'=>null];
    }

    private static function issuerBinding(int $id,#[\SensitiveParameter] string $version): string {
        return hash('sha256',encode(['mcp-issuer',$id,$version]));
    }

    /** Recontrôle le bénéficiaire et, si nécessaire, l'administrateur à l'origine de la délégation. */
    private static function check(Store $s,array $config,array $grant,?array $options,?LocalAccounts $accounts): array {
        $id=(int)$grant['admin'];
        $delegate=(bool)($options['delegated']??false);
        $policy=$options?decode($options['policy']):self::DEFAULTS;
        $version=null;
        $role=$delegate?Identity::COUNCIL_ROLE:'administrator';
        if (Access::mode($config)==='local') {
            $row=$accounts?->user($id);
            ensure($row!==null && $row['role']===$role,'Accès refusé',403);
            $user=LocalAccounts::identity($row);
            if ($delegate) {
                $issuer=$accounts->user((int)$options['issuer']);
                ensure($issuer!==null,'Accès refusé',403);
                LocalAccounts::identity($issuer)->administrator();
            }
        } else {
            ensure(strlen($grant['grant_id'])===64,'Accès révoqué',401);
            $account=OidcAuth::membership($s,$config,$id,$delegate?'mcp_council':'mcp');
            $version=$account['version'];
            ensure($account['copro_role']===$role && hash_equals($grant['grant_id'],
                self::oidcGrantId($config,$id,$version,$grant['token_hash'])),'Accès révoqué',401);
            if ($delegate) {
                $issuer=(int)$options['issuer'];
                $owner=OidcAuth::membership($s,$config,$issuer,'mcp');
                ensure(hash_equals($policy['issuerBinding'],self::issuerBinding($issuer,$owner['version'])),'Accès révoqué',401);
            }
            $user=new Identity($id,[$role],'WordPress n° '.$account['wp_id'],oidc:true);
        }
        ensure($grant['expires']>time(),'Accès expiré',401);
        $scope=self::scope($s,$id);
        ensure((bool)$scope,'Accès MCP indisponible',403);
        return compact('user','scope','version')+['grant'=>$grant['grant_id']]+self::rights($policy);
    }

    public static function forDecision(Store $s,array $config,int $id): array {
        $grant=self::grant($s,$id);
        $options=self::options($s,$id);
        ensure($grant && $options && $options['claimed'],'Accès révoqué',403);
        $accounts=Access::mode($config)==='local'?new LocalAccounts($s):null;
        return self::check($s,$config,$grant,$options,$accounts);
    }

    public static function context(Store $s,array $config,#[\SensitiveParameter] string $authorization,?LocalAccounts $accounts=null): array {
        ensure(preg_match('/^Bearer (ofr_[a-f0-9]{64})$/iD',$authorization,$m)===1 && self::installed($s),'Accès MCP indisponible',401);
        $hash=self::tokenHash($config,self::origin($config).'/?action=mcp',$m[1]);
        // Chaque génération de droits exige un serveur qui comprenne ses restrictions.
        $hashes=[$hash,self::extendedHash($hash,1),self::extendedHash($hash,2),self::extendedHash($hash,3)];
        $grant=$s->one('SELECT * FROM mcp_read_access WHERE token_hash IN (?,?,?,?) AND expires>?',[...$hashes,time()]);
        ensure((bool)$grant,'Accès MCP indisponible',401);
        $options=self::options($s,(int)$grant['admin']);
        $expected=$hashes[$options?self::policyVersion(decode($options['policy'])):0];
        ensure((!$options || $options['claimed']) && hash_equals($grant['token_hash'],$expected),
            'Accès MCP indisponible',401);
        $ctx=self::check($s,$config,$grant,$options,$accounts);
        unset($ctx['version']);
        return $ctx;
    }

    public static function authorize(Store $s,array $config,#[\SensitiveParameter] string $authorization,?LocalAccounts $accounts=null): array {
        return self::context($s,$config,$authorization,$accounts)['scope'];
    }
}
