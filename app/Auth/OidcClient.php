<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Client du profil OpenID Connect de Copro Finance Connect. */
class OidcClient {
    private const MAX_BODY=65536;
    private const INVALID='Le jeton d’identité WordPress est invalide ou expiré.';
    private const DENIED='Ce compte WordPress n’est pas autorisé pour cet accès.';
    private const UNAVAILABLE='La connexion sécurisée à Copro Finance Connect a échoué.';
    private const ENDPOINTS=[
        'authorization_endpoint'=>'authorize','token_endpoint'=>'token','jwks_uri'=>'jwks',
        'userinfo_endpoint'=>'userinfo','revocation_endpoint'=>'revoke',
    ];
    private readonly array $oidc;
    private readonly string $callback;

    public function __construct(#[\SensitiveParameter] array $oidc,string $portal) {
        $this->oidc=self::settings($oidc);
        ensure(self::publicUrl($portal,false),'Origine HTTPS du portail invalide.',503);
        $this->callback=$portal.'/?action=oidcCallback';
    }

    public static function issuer(#[\SensitiveParameter] string $issuer): string {
        if (str_ends_with($issuer,'/')) $issuer=substr($issuer,0,-1);
        ensure(self::publicUrl($issuer,true),
            'Indiquez l’adresse HTTPS publique de WordPress sans port, paramètres ni fragment.');
        return 'https://'.strtolower(parse_url($issuer,PHP_URL_HOST)).(parse_url($issuer,PHP_URL_PATH)??'');
    }

    public static function settings(#[\SensitiveParameter] array $oidc): array {
        $issuer=self::issuer(is_string($oidc['issuer']??null)?$oidc['issuer']:'');
        $id=$oidc['client_id']??null;
        $secret=$oidc['client_secret']??null;
        ensure(is_string($id) && preg_match('/^[a-zA-Z0-9]{16,80}$/D',$id),'Identifiant client invalide.');
        ensure(is_string($secret) && preg_match('/^[a-zA-Z0-9]{48,128}$/D',$secret),'Secret client invalide.');
        return ['issuer'=>$issuer,'client_id'=>$id,'client_secret'=>$secret];
    }

    private static function publicUrl(string $url,bool $allowPath): bool {
        return strlen($url)<=512 && preg_match('~^https://([a-z0-9.-]+\.[a-z][a-z0-9-]+)((?:/[a-z0-9._-]+)*)$~iD',$url,$parts)
            && str_starts_with($url,'https://') && filter_var($parts[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            && !preg_match('/\.(?:localhost|local|localdomain|internal|intranet|lan|home|home\.arpa|onion)$/iD',$parts[1])
            && ($allowPath || $parts[2]==='') && !array_intersect(['.','..'],explode('/',$parts[2]));
    }

    private function url(string $endpoint): string {
        return $this->oidc['issuer'].'/?copro_finance='.$endpoint;
    }

    private function discover(): bool {
        ensure(extension_loaded('openssl'),'L’extension PHP OpenSSL est nécessaire pour OpenID Connect.',503);
        $metadata=$this->request('configuration');
        $message='Configuration de Copro Finance Connect incompatible. Vérifiez l’adresse de l’émetteur et la version de l’extension.';
        ensure(($metadata['issuer']??null)===$this->oidc['issuer'],$message,502);
        // La découverte confirme les adresses de l’émetteur. Aucune URL reçue ne sera suivie.
        foreach (self::ENDPOINTS as $field=>$endpoint) {
            ensure(($metadata[$field]??null)===$this->url($endpoint),$message,502);
        }
        $capabilities=['response_types_supported'=>['code'],'id_token_signing_alg_values_supported'=>['RS256'],
            'code_challenge_methods_supported'=>['S256'],'token_endpoint_auth_methods_supported'=>['client_secret_basic'],
            'scopes_supported'=>['openid','profile']];
        foreach (['grant_types_supported'=>'authorization_code','response_modes_supported'=>'query',
            'revocation_endpoint_auth_methods_supported'=>'client_secret_basic'] as $field=>$value) {
            if (array_key_exists($field,$metadata)) $capabilities[$field]=[$value];
        }
        foreach ($capabilities as $field=>$required) {
            $values=$metadata[$field]??null;
            ensure(is_array($values) && array_is_list($values),$message,502);
            foreach ($required as $value) ensure(in_array($value,$values,true),$message,502);
        }
        return in_array('refresh_token',$metadata['grant_types_supported']??[],true);
    }

    private static function hex(#[\SensitiveParameter] mixed $value,int $size=64): bool {
        return is_string($value) && strlen($value)===$size && preg_match('/^[a-f0-9]+$/D',$value)===1;
    }

    public function authorize(#[\SensitiveParameter] string $state,#[\SensitiveParameter] string $nonce,
        #[\SensitiveParameter] string $verifier,bool $checkLink=false): string {
        ensure(self::hex($state) && self::hex($nonce) && self::hex($verifier),self::INVALID,401);
        $this->discover();
        $query='authorize&'.http_build_query([
            'response_type'=>'code','client_id'=>$this->oidc['client_id'],'redirect_uri'=>$this->callback,
            'scope'=>'openid profile','state'=>$state,'nonce'=>$nonce,'code_challenge_method'=>'S256',
            'code_challenge'=>self::base64url(hash('sha256',$verifier,true)),
        ],'','&',PHP_QUERY_RFC3986);
        // Le connecteur refuse un client inconnu avant toute redirection, même sans cookie.
        // Rester sur le portail en cas de refus au lieu d'envoyer le navigateur sur une erreur JSON.
        if ($checkLink) $this->request($query);
        return $this->url($query);
    }

    private function basic(): array {
        return ['Authorization: Basic '.base64_encode($this->oidc['client_id'].':'.$this->oidc['client_secret'])];
    }

    public function exchange(#[\SensitiveParameter] string $code,#[\SensitiveParameter] string $nonce,
        #[\SensitiveParameter] string $verifier,bool $renewable=false): array {
        ensure(self::hex($code) && self::hex($nonce) && self::hex($verifier),self::INVALID,401);
        $renewable=$this->discover() && $renewable;
        $start=time();
        $result=$this->request('token',$this->basic(),[
            'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$this->callback,'code_verifier'=>$verifier,
        ]+($renewable?['copro_session'=>'renewable']:[]));
        $grant=self::tokens($result,$start,$renewable);
        ensure(is_string($result['id_token']??null),self::INVALID,401);
        $sub=$this->signedSubject($result['id_token'],$nonce,$grant['token']);
        $profile=$this->profile($grant['token']);
        ensure(hash_equals($sub,$profile['sub']) && $grant['expires']>time(),self::INVALID,401);
        return ['profile'=>$profile]+$grant;
    }

    private static function tokens(#[\SensitiveParameter] array $result,int $start,bool $renewable): array {
        $token=$result['access_token']??null;
        $ttl=$result['expires_in']??null;
        ensure(self::hex($token) && ($result['token_type']??null)==='Bearer' && is_int($ttl) && $ttl>0 && $ttl<=1800
            && $start+$ttl>time() && !isset($result['error'])
            && (!array_key_exists('scope',$result) || $result['scope']==='openid profile'),self::INVALID,401);
        $grant=['token'=>$token,'expires'=>$start+$ttl];
        if ($renewable) {
            $refresh=$result['refresh_token']??null;
            $duration=$result['refresh_expires_in']??null;
            ensure(self::hex($refresh) && $refresh!==$token && is_int($duration) && $duration>=$ttl
                && $duration<=SessionPolicy::MAX_AGE,self::INVALID,401);
            $grant+=['refresh'=>$refresh,'until'=>$start+$duration];
        }
        return $grant;
    }

    public function renew(#[\SensitiveParameter] string $refresh): array {
        ensure(self::hex($refresh),self::INVALID,401);
        $start=time();
        $result=$this->request('token',$this->basic(),['grant_type'=>'refresh_token','refresh_token'=>$refresh]);
        $grant=self::tokens($result,$start,true);
        ensure($refresh!==$grant['refresh'] && $refresh!==$grant['token'],self::INVALID,401);
        return $grant;
    }

    private static function validAccount(#[\SensitiveParameter] array $account): bool {
        return self::hex($account['sub']??null,32) && is_int($account['wp_id']??null)
            && $account['wp_id']>0 && $account['wp_id']<Identity::LOCAL_MIN && is_string($account['copro_role']??null)
            && isset(Identity::ROLE_LABELS[$account['copro_role']]) && !isset($account['error']);
    }

    public function profile(#[\SensitiveParameter] string $token): array {
        ensure(self::hex($token),self::INVALID,401);
        $data=$this->request('userinfo',['Authorization: Bearer '.$token]);
        if (is_string($data['copro_role']??null)) $data['copro_role']=ProfileIds::current($data['copro_role']);
        $name=$data['name']??null;
        ensure(self::validAccount($data) && is_string($name) && trim($name)!=='' && strlen($name)<=1000
            && preg_match('/\p{Cc}/u',$name)===0,self::DENIED,403);
        $profile=['sub'=>$data['sub'],'wp_id'=>$data['wp_id'],'name'=>trim($name),'copro_role'=>$data['copro_role']];
        // Conserver l'accès web pendant une mise à jour. Sans version, aucune clé MCP ne sera émise.
        if ($data['copro_role']==='administrator' && self::hex($data['version']??null,32)) {
            $profile['version']=$data['version'];
        }
        if ($data['copro_role']==='administrator') {
            $release=ConnectPlugin::release($data['copro_connect_version']??null);
            if ($release!==null) $profile['connectVersion']=$release;
            if (isset($data['copro_authority']) || ($release!==null && version_compare($release,'1.6.0','>='))) {
                ensure(in_array($data['copro_authority']??null,['principal','delegate','legacy'],true),self::DENIED,403);
                $profile['authority']=$data['copro_authority'];
            }
        }
        return $profile;
    }

    /** Aucune coordonnée ne transite par le connecteur. La version change à chaque réattribution. */
    public function contactBindings(#[\SensitiveParameter] array $subjects): array {
        $bindings=[];
        foreach (array_chunk($subjects,64,true) as $batch) {
            $pairs=[];
            foreach ($batch as $id=>$sub) {
                ensure(is_int($id) && $id>0 && $id<Identity::LOCAL_MIN && self::hex($sub,32),self::DENIED,403);
                $pairs[]=$id.':'.$sub;
            }
            $data=$this->request('membership',$this->basic(),['purpose'=>'contacts','accounts'=>implode(',',$pairs)]);
            $rows=$data['bindings']??null;
            ensure(is_array($rows) && array_is_list($rows) && count($rows)<=count($batch) && !isset($data['error']),self::UNAVAILABLE,502);
            foreach ($rows as $item) {
                $sub=$item['sub']??null;
                ensure(self::hex($sub,32) && in_array($sub,$batch,true) && !isset($bindings[$sub])
                    && self::hex($item['version']??null,32) && is_string($item['role']??null)
                    && isset(Identity::ROLE_LABELS[$item['role']]),self::UNAVAILABLE,502);
                $bindings[$sub]=['version'=>$item['version'],'role'=>$item['role']];
            }
        }
        return $bindings;
    }

    /** Un lot borné et lié à une demande fraîche. Une absence dans l'annuaire n'est pas une suppression. */
    public function departures(#[\SensitiveParameter] array $subjects): array {
        ensure($subjects && count($subjects)<=64,self::UNAVAILABLE,502);
        $pairs=[];
        foreach ($subjects as $id=>$sub) {
            ensure(is_int($id) && $id>0 && $id<Identity::LOCAL_MIN && self::hex($sub,32),self::UNAVAILABLE,502);
            $pairs[]=$id.':'.$sub;
        }
        $challenge=bin2hex(random_bytes(32));
        $data=$this->request('membership',$this->basic(),[
            'purpose'=>'departures','accounts'=>implode(',',$pairs),'challenge'=>$challenge,
        ]);
        $list=$data['retired']??null;
        ensure(($data['challenge']??null)===$challenge && is_array($list) && array_is_list($list)
            && count($list)<=count($subjects),self::UNAVAILABLE,502);
        $result=[];
        foreach ($list as $sub) {
            $id=array_search($sub,$subjects,true);
            ensure($id!==false && !isset($result[$id]),self::UNAVAILABLE,502);
            $result[$id]=$sub;
        }
        return $result;
    }

    public function membership(int $wpId,#[\SensitiveParameter] string $sub,string $purpose): array {
        ensure($wpId>0 && $wpId<Identity::LOCAL_MIN && self::hex($sub,32)
            && in_array($purpose,['mcp','mcp_council','reminder'],true),self::DENIED,403);
        $form=['wp_id'=>$wpId,'sub'=>$sub,'purpose'=>$purpose];
        if ($purpose!=='reminder') $form['binding']='version';
        $data=$this->request('membership',$this->basic(),$form);
        if (is_string($data['copro_role']??null)) $data['copro_role']=ProfileIds::current($data['copro_role']);
        ensure(self::validAccount($data) && $wpId===$data['wp_id'] && hash_equals($sub,$data['sub'])
            && (($purpose!=='mcp_council' && $data['copro_role']==='administrator')
                || ($purpose!=='mcp' && $data['copro_role']===Identity::COUNCIL_ROLE)),
            self::DENIED,403);
        $member=['sub'=>$sub,'wp_id'=>$wpId,'copro_role'=>$data['copro_role']];
        if (isset($data['copro_authority'])) {
            ensure(in_array($data['copro_authority'],['principal','delegate','legacy'],true),self::DENIED,403);
            $member['authority']=$data['copro_authority'];
        }
        if ($purpose==='reminder') {
            $email=$data['email']??null;
            ensure(is_string($email) && filter_var($email,FILTER_VALIDATE_EMAIL),self::DENIED,403);
            $member['email']=$email;
        } else {
            ensure(self::hex($data['version']??null,32),self::DENIED,403);
            $member['version']=$data['version'];
        }
        return $member;
    }

    public function revoke(#[\SensitiveParameter] string $token,bool $renewal=false): void {
        ensure(self::hex($token),self::INVALID,401);
        $this->request('revoke',$this->basic(),['token'=>$token,'token_type_hint'=>$renewal?'refresh_token':'access_token']);
    }

    private static function base64url(#[\SensitiveParameter] string $data): string {
        return rtrim(strtr(base64_encode($data),'+/','-_'),'=');
    }

    private static function bytes(#[\SensitiveParameter] mixed $data): string {
        ensure(is_string($data) && $data!=='',self::INVALID,401);
        $bytes=base64_decode(strtr($data,'-_','+/'),true);
        ensure($bytes!==false && self::base64url($bytes)===$data,self::INVALID,401);
        return $bytes;
    }

    private function signedSubject(#[\SensitiveParameter] string $jwt,#[\SensitiveParameter] string $nonce,
        #[\SensitiveParameter] string $token): string {
        ensure(strlen($jwt)<=8192 && substr_count($jwt,'.')===2,self::INVALID,401);
        [$header,$payload,$signature]=explode('.',$jwt);
        $jose=json_decode(self::bytes($header),true,8);
        ensure(is_array($jose) && !array_diff(array_keys($jose),['alg','kid','typ']) && ($jose['alg']??null)==='RS256'
            && (!array_key_exists('typ',$jose) || $jose['typ']==='JWT') && is_string($jose['kid']??null)
            && preg_match('/^[A-Za-z0-9._-]{1,128}$/D',$jose['kid']),self::INVALID,401);
        $signature=self::bytes($signature);
        $key=$this->signingKey($jose['kid']);
        ensure(@openssl_verify($header.'.'.$payload,$signature,$key,OPENSSL_ALGO_SHA256)===1,self::INVALID,401);

        // Conserver la distinction entre un tableau d’audiences et un objet à clés numériques.
        $object=json_decode(self::bytes($payload),false,8);
        ensure(is_object($object),self::INVALID,401);
        $claims=(array)$object;
        $now=time();
        $id=$this->oidc['client_id'];
        ensure(($claims['iss']??null)===$this->oidc['issuer']
            && in_array($claims['aud']??null,[$id,[$id]],true)
            && (!array_key_exists('azp',$claims) || $claims['azp']===$id)
            && is_string($claims['nonce']??null) && hash_equals($nonce,$claims['nonce'])
            && self::hex($claims['sub']??null,32) && is_int($claims['iat']??null) && is_int($claims['exp']??null)
            && $claims['iat']<=$now+30 && $claims['exp']>$now && $claims['exp']>$claims['iat']
            && $claims['exp']<=$claims['iat']+300
            && (!array_key_exists('nbf',$claims) || (is_int($claims['nbf']) && $claims['nbf']<=$now))
            && (!array_key_exists('at_hash',$claims) || (is_string($claims['at_hash'])
                && hash_equals(self::base64url(substr(hash('sha256',$token,true),0,16)),$claims['at_hash']))),
            self::INVALID,401);
        return $claims['sub'];
    }

    private function signingKey(string $kid): \OpenSSLAsymmetricKey {
        $keys=$this->request('jwks')['keys']??null;
        ensure(is_array($keys) && array_is_list($keys) && count($keys)<=16,self::INVALID,401);
        $jwk=null;
        foreach ($keys as $candidate) {
            if (!is_array($candidate) || ($candidate['kid']??null)!==$kid) continue;
            ensure($jwk===null,self::INVALID,401);
            $jwk=$candidate;
        }
        ensure(($jwk['kty']??null)==='RSA' && ($jwk['alg']??null)==='RS256' && ($jwk['use']??null)==='sig'
            && (!array_key_exists('key_ops',$jwk) || $jwk['key_ops']===['verify'])
            && !array_intersect(['d','p','q','dp','dq','qi','oth'],array_keys($jwk))
            && ($jwk['e']??null)==='AQAB',self::INVALID,401);
        $n=self::bytes($jwk['n']??null);
        ensure(in_array(strlen($n),[256,384,512],true) && ord($n[0])>=128 && (ord($n[-1])&1)===1,self::INVALID,401);
        // Module positif et exposant 65537. Les tailles admises ci-dessus utilisent
        // toutes deux octets de longueur DER pour le module et les trois conteneurs.
        $integers="\x02\x82".pack('n',strlen($n)+1)."\x00".$n."\x02\x03\x01\x00\x01";
        $rsa="\x30\x82".pack('n',strlen($integers)).$integers;
        // PEM_read_bio_PUBKEY attend SubjectPublicKeyInfo, y compris sur OpenSSL 1.1.
        $algorithm=hex2bin('300d06092a864886f70d0101010500'); // rsaEncryption et NULL
        $spki=$algorithm."\x03\x82".pack('n',strlen($rsa)+1)."\x00".$rsa;
        $der="\x30\x82".pack('n',strlen($spki)).$spki;
        $key=@openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der),64,"\n")
            ."-----END PUBLIC KEY-----\n");
        ensure($key!==false,self::INVALID,401);
        return $key;
    }

    /** Le seul appel hors session est réservé à la reprise depuis le serveur du portail. */
    public function principal(int $id,?string $stamp=null,bool $resume=false): array {
        ensure(PHP_SAPI==='cli' && $id>0 && $id<Identity::LOCAL_MIN && ($stamp===null || self::hex($stamp)),self::DENIED,403);
        $out=$this->request('principal',$this->basic(),$stamp===null?['op'=>'inspect','id'=>$id]:['op'=>'recover','id'=>$id,'stamp'=>$stamp]);
        ensure(($out['id']??null)===$id,self::DENIED,403);
        if ($stamp!==null) {
            ensure(($out['applied']??null)==='recover' && ($out['profile']??null)==='administrator'
                && self::hex($out['sub']??null,32) && ($out['defaultProfile']??null)==='',self::DENIED,403);
            return ['id'=>$id,'sub'=>$out['sub']];
        }
        $current=$resume && ($out['current']??false)===true && self::hex($out['sub']??null,32);
        ensure((($out['available']??false)===true || $current) && self::hex($out['stamp']??null) && is_string($out['name']??null),
            'Le titulaire est encore actif ou ce compte ne peut pas reprendre le portail.',403);
        return ['name'=>plain($out['name'],300),'stamp'=>$out['stamp'],'current'=>$current,'sub'=>$current?$out['sub']:''];
    }

    /** L’annuaire n’est jamais incorporé à l’état général ni mis en cache dans la base du portail. */
    public function directory(#[\SensitiveParameter] string $token,#[\SensitiveParameter] array $p,?string $version=null): array {
        $op=$p['op']??'';
        $fields=match($op) {
            'roles'=>[], 'members'=>['page','search','role'], 'rules'=>['revision','changes'],
            'exception'=>['id','stamp','exclude'], 'apply'=>['review','confirm'],
            'claim'=>['revision'], 'adminProfile'=>['id','stamp','profile'],
            'adminPolicy'=>['revision','defaultProfile','notify'], 'transfer'=>['id','stamp'],
            default=>throw new Problem(400,'Opération inconnue.'),
        };
        ensure(self::hex($token) && !array_diff(array_keys($p),['op',...$fields])
            && ($op!=='apply' || (($p['confirm']??false)===true && self::hex($p['review']??''))),
            'Demande WordPress invalide.',400);
        if (in_array($op,WordPressAuthority::PROTECTED_OPS,true)) {
            ensure($version!==null && version_compare($version,'1.6.0','>='),'Mettez à jour Copro Finance Connect vers la version 1.6.0 ou ultérieure.',409);
            if ($op==='adminPolicy' || $op==='claim') ensure(self::hex($p['revision']??null));
            else ensure(is_int($p['id']??null) && $p['id']>0 && $p['id']<Identity::LOCAL_MIN && self::hex($p['stamp']??null));
            if ($op==='adminPolicy') ensure(WordPressAuthority::validDefault($p['defaultProfile']??null) && is_bool($p['notify']??null));
            if ($op==='adminProfile') ensure(WordPressAuthority::validChoice($p['profile']??null));
        }
        if ($op==='rules') {
            ensure(is_array($p['changes']??null) && array_is_list($p['changes']),'Liste des rôles invalide.',422);
            foreach ($p['changes'] as $i=>$entry) {
                ensure(is_string($entry['profile']??null),'Profil WordPress invalide.',422);
                $profile=ProfileIds::current($entry['profile']);
                $p['changes'][$i]['profile']=$version!==null && version_compare($version,'1.4.0','>=')
                    ? $profile : ProfileIds::previous($profile);
                if (($entry['slug']??null)!=='subscriber' || $profile==='') continue;
                ensure($profile===ProfileIds::OWNER && ($entry['unlock']??null)===true,
                    'Le rôle subscriber exige un déblocage explicite pour le profil Copropriétaire.',422);
            }
        }
        $form=['token'=>$token,'request'=>encode($p)];
        ensure(strlen(http_build_query($form,'','&',PHP_QUERY_RFC3986))<=32768,
            'Modifiez moins de rôles à la fois.',413);
        $out=$this->request('directory',$this->basic(),$form);
        $invalid='Réponse de Copro Finance Connect incohérente. Vérifiez la version de l’extension.';
        $list=static function(mixed $rows,array $keys) use($invalid):array {
            ensure(is_array($rows) && array_is_list($rows),$invalid,502);
            $result=[];
            foreach ($rows as $row) {
                ensure(is_array($row) && !array_diff($keys,array_keys($row)),$invalid,502);
                $entry=array_intersect_key($row,array_flip($keys));
                if (isset($entry['wpAdmin'])) {
                    ensure(is_bool($entry['wpAdmin']) && is_bool($entry['principal']) && is_bool($entry['canAssign'])
                        && WordPressAuthority::validChoice($entry['adminChoice']) && is_bool($row['formerAdmin']??false),$invalid,502);
                    $entry['formerAdmin']=$row['formerAdmin']??false;
                }
                foreach (['profile','next'] as $key) {
                    if (is_string($entry[$key]??null)) $entry[$key]=ProfileIds::current($entry[$key]);
                }
                if (($entry['dedicated']??false)===true && is_string($entry['slug']??null)) {
                    $entry['dedicatedProfile']=ProfileIds::current($entry['slug']);
                }
                $result[]=$entry;
            }
            return $result;
        };
        $roleKeys=['slug','label','count','profile','lock','dedicated'];
        $userKeys=['id','name','roles','profile','source','canEdit','stamp'];
        $managed=$version!==null && version_compare($version,'1.6.0','>=');
        if ($managed) $userKeys=[...$userKeys,'wpAdmin','principal','adminChoice','canAssign'];
        if ($op==='roles') {
            ensure(self::hex($out['revision']??'') && is_int($out['total']??null),$invalid,502);
            $result=['roles'=>$list($out['roles']??null,$roleKeys),'total'=>$out['total'],'revision'=>$out['revision']];
            if ($managed) {
                $authority=$out['authority']??null;
                ensure(is_array($authority) && in_array($authority['state']??null,['legacy','principal','delegate'],true)
                    && is_int($authority['self']??null) && $authority['self']>0 && $authority['self']<Identity::LOCAL_MIN
                    && WordPressAuthority::validDefault($authority['defaultProfile']??null)
                    && is_bool($authority['notify']??null) && self::hex($authority['revision']??null),$invalid,502);
                $result['authority']=array_intersect_key($authority,array_flip(['state','self','defaultProfile','notify','revision']));
            }
            // Les anciens connecteurs n’annoncent pas le contrôle des inscriptions.
            if (in_array($out['subscriber']??null,['closed','protected','review','network'],true)) $result['subscriber']=$out['subscriber'];
            return $result;
        }
        if ($op==='members') return ['members'=>$list($out['members']??null,$userKeys),'more'=>($out['more']??false)===true];
        if ($op==='apply') {
            if ($managed && in_array($out['applied']??null,WordPressAuthority::PROTECTED_OPS,true)) {
                ensure(is_int($out['id']??null) && $out['id']>0 && $out['id']<Identity::LOCAL_MIN
                    && (self::hex($out['sub']??null,32) || ($out['sub']??null)==='')
                    && WordPressAuthority::validDefault($out['defaultProfile']??null) && is_bool($out['notify']??null)
                    && WordPressAuthority::validChoice($out['profile']??null) && $out['profile']!=='inherit',$invalid,502);
                return array_intersect_key($out,array_flip(['applied','id','profile','sub','defaultProfile','notify']));
            }
            if (($out['applied']??'')==='rules' && is_int($out['count']??null)) return ['applied'=>'rules','count'=>$out['count']];
            ensure(in_array($out['applied']??'',['exclude','restore'],true) && is_int($out['id']??null),$invalid,502);
            return ['applied'=>$out['applied'],'id'=>$out['id']];
        }
        ensure(self::hex($out['review']??''),$invalid,502);
        if (in_array($op,WordPressAuthority::PROTECTED_OPS,true)) {
            ensure(($out['op']??null)===$op,$invalid,502);
            $preview=['op'=>$op,'review'=>$out['review']];
            if (isset($p['id'])) {
                ensure(($out['member']['id']??null)===$p['id'] && ($out['member']['stamp']??null)===$p['stamp'],$invalid,502);
                $preview['member']=$list([$out['member']],$userKeys)[0];
            }
            return $preview;
        }
        if ($op==='rules') return ['review'=>$out['review'],'changes'=>$list($out['changes']??null,[...$roleKeys,'next'])];
        ensure(($p['exclude']??null)===($out['exclude']??null) && is_bool($out['exclude']??null)
            && ($p['id']??null)===($out['member']['id']??null),$invalid,502);
        return ['review'=>$out['review'],'member'=>$list([$out['member']],$userKeys)[0],'exclude'=>$out['exclude']];
    }

    protected function request(string $endpoint,#[\SensitiveParameter] array $headers=[],
        #[\SensitiveParameter] ?array $form=null): array {
        ensure(extension_loaded('curl'),'L’extension PHP cURL est nécessaire pour OpenID Connect.',503);
        $host=strtolower(parse_url($this->oidc['issuer'],PHP_URL_HOST));
        $addresses=@gethostbynamel($host.'.');
        ensure(is_array($addresses) && $addresses!==[],self::UNAVAILABLE,502);
        foreach ($addresses as $address) {
            ensure(filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)
                && (int)$address<224 && !str_starts_with($address,'192.88.99.'),
                'L’émetteur WordPress doit utiliser une adresse IPv4 publique.',502);
        }
        // La résolution contrôlée reste épinglée, tout en vérifiant le certificat du nom d’origine.
        $handle=curl_init($this->url($endpoint));
        ensure($handle!==false,self::UNAVAILABLE,502);
        $body='';
        $options=defined('CURLOPT_PROTOCOLS_STR')?[CURLOPT_PROTOCOLS_STR=>'https']:[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS];
        if (PHP_OS_FAMILY==='Windows' && defined('CURLSSLOPT_NATIVE_CA')) $options[CURLOPT_SSL_OPTIONS]=CURLSSLOPT_NATIVE_CA;
        $headers[]='Accept: application/json';
        if (in_array($endpoint,['userinfo','directory','membership','principal'],true)) $headers[]='X-Copro-Finance-Profiles: 2';
        if ($form!==null) {
            $headers[]='Content-Type: application/x-www-form-urlencoded';
            $options[CURLOPT_POST]=true;
            $options[CURLOPT_POSTFIELDS]=http_build_query($form,'','&',PHP_QUERY_RFC3986);
        }
        ensure(@curl_setopt_array($handle,$options+[
            CURLOPT_RESOLVE=>[$host.':443:'.$addresses[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
            CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,
            CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,
            CURLOPT_WRITEFUNCTION=>static function($h,#[\SensitiveParameter] string $chunk) use (&$body): int {
                if (strlen($body)+strlen($chunk)>self::MAX_BODY) return 0;
                $body.=$chunk;
                return strlen($chunk);
            },
        ]),self::UNAVAILABLE,502);
        $ok=@curl_exec($handle)!==false;
        $status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
        if (str_starts_with($endpoint,'authorize&')) {
            if ($status===400 && (json_decode($body,true,4)['error']??null)==='invalid_request') {
                throw new Problem(409,'WordPress ne reconnaît pas cette liaison. Vérifiez l’adresse du portail et l’identifiant client dans Copro Finance Connect. Après une réinstallation, rétablissez la liaison.');
            }
            // Ne suivre aucune URL reçue. Le navigateur utilisera uniquement notre adresse construite localement.
            ensure($ok && in_array($status,[302,303],true),self::UNAVAILABLE,502);
            return [];
        }
        if ($endpoint==='configuration' && ($status===503 || $status===404 ||
            ($status===200 && !str_starts_with(strtolower((string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE)),'application/json')))) {
            throw new Problem(502,'Le connecteur WordPress est indisponible. Réessayez après la mise à jour. Si le problème persiste, faites vérifier la liaison par un administrateur.');
        }
        ensure($ok,self::UNAVAILABLE,502);
        if ($endpoint==='token' && $status===401) {
            throw new Problem(401,'WordPress n’a pas accepté les identifiants du portail. Faites vérifier la liaison par un administrateur.');
        }
        if ($endpoint==='directory') {
            if (in_array($status,[404,405],true)) throw new Problem(502,
                strtr(I18n::t('Mettez à jour Copro Finance Connect vers la version {version} ou ultérieure dans WordPress.'),['{version}'=>ConnectPlugin::VERSION]));
            if ($status===409) throw new Problem(409,'L’aperçu a expiré ou les droits ont changé. Actualisez la liste.');
            if ($status===403) throw new Problem(403,'La gestion de ces comptes nécessite les droits d’administration et de gestion des utilisateurs dans WordPress.');
            if ($status===400 || $status===422) throw new Problem(422,'Vérifiez les rôles et les paramètres sélectionnés.');
        }
        if ($status===401 || $status===403 || ($endpoint==='token' && $status===400)) {
            throw new Problem($status===403?403:401,self::DENIED);
        }
        if ($endpoint==='revoke' && in_array($status,[200,204],true) && $body==='') return [];
        $mime=strtolower(trim(explode(';',(string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE))[0]));
        ensure($status===200 && ($mime==='application/json' || ($endpoint==='jwks' && $mime==='application/jwk-set+json')),
            self::UNAVAILABLE,502);
        $data=json_decode($body,true,16);
        ensure(is_array($data) && str_starts_with(ltrim($body),'{') && !array_key_exists('error',$data),
            self::UNAVAILABLE,502);
        return $data;
    }
}
