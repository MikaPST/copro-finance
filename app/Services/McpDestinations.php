<?php
declare(strict_types=1);
namespace CoproFinance;

final class McpDestinations {
    private static function hasTable(Store $store): bool {
        return $store->hasTable('mcp_destinations');
    }

    public static function sandboxUrl(array $config): ?string {
        $url=$config['mcp_sandbox_url']??null;
        return PHP_SAPI==='cli-server' && is_string($url) && preg_match('~^http://127\.0\.0\.1:[1-9]\d{0,4}/mcp$~D',$url) ? $url : null;
    }

    public static function catalog(Store $store,array $config): array {
        $list=[];
        foreach (McpClient::destinations($config) as $id=>$item) $list[$id]=['id'=>$id,'label'=>$item['label']];
        if (self::hasTable($store)) {
            foreach ($store->all('SELECT id,label,url,secret IS NOT NULL hasToken,rev FROM mcp_destinations ORDER BY label,id') as $row) {
                $row['hasToken']=(bool)$row['hasToken'];
                $list[$row['id']]=$row;
            }
        }
        return $list;
    }

    public static function forRequest(Store $store,array $config,string $id): ?array {
        $configured=McpClient::destinations($config)[$id]??null;
        if ($configured!==null) return $configured;
        if (!self::hasTable($store)) return null;
        $row=$store->one('SELECT label,url,secret FROM mcp_destinations WHERE id=?',[$id]);
        if ($row===null) return null;
        $sandbox=$row['url']===self::sandboxUrl($config);
        return ['label'=>$row['label'],'url'=>$row['url'],'publicOnly'=>!$sandbox,'token'=>self::openSecret($store,$row['secret'])];
    }

    public static function save(Portal $portal,array $config,#[\SensitiveParameter] array $input): array {
        $portal->user->administrator();
        $label=trim(plain($input['label']??null,120));
        $url=trim(plain($input['url']??null,512));
        if ($url!==self::sandboxUrl($config)) $url=McpClient::publicUrl($url);
        $token=plain($input['token']??'',2048,false);
        ensure(!preg_match('/[^\x21-\x7e]/',$token),'Le jeton ne peut pas contenir d’espaces ni de caractères de contrôle.');
        $store=$portal->s;
        if (!self::hasTable($store)) {
            ensure((bool)$store->one("SELECT 1 FROM schema_migrations WHERE version='007.sql'"),
                'Mettez le schéma à jour avant la configuration du connecteur.',409);
            $store->schema();
        }
        $id=isset($input['id'])?plain($input['id'],40):'saved-'.identifier();
        $old=$store->one('SELECT * FROM mcp_destinations WHERE id=?',[$id]);
        if (isset($input['id'])) ensure($old && $old['rev']===($input['rev']??null),'La destination a changé ou est indisponible.',409);
        else ensure((int)$store->one('SELECT count(*) n FROM mcp_destinations')['n']<30,'Limite de 30 destinations enregistrées.',409);
        ensure(!$store->one('SELECT 1 FROM mcp_destinations WHERE url=? AND id<>?',[$url,$id]),
            'Cette adresse MCP est déjà enregistrée.',409);
        $remove=($input['removeToken']??false)===true;
        ensure(!$remove || $token==='','Choisissez entre le retrait du jeton et son remplacement.');
        $secret=$old && $old['url']===$url && !$remove?$old['secret']:null;
        if ($token!=='') $secret=self::sealSecret($store,$token);
        $rev=($old['rev']??0)+1;
        $store->run('INSERT INTO mcp_destinations VALUES(?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET
            label=excluded.label,url=excluded.url,secret=excluded.secret,rev=excluded.rev',[$id,$label,$url,$secret,$rev]);
        $store->run('UPDATE mcp_settings SET rev=rev+1 WHERE destination=?',[$id]);
        if ($old) $store->run('DELETE FROM mcp_previews WHERE settings_rev<>(SELECT rev FROM mcp_settings WHERE id=1)');
        $store->audit('',$portal->user,'destination MCP',$id,$rev);
        return ['id'=>$id,'label'=>$label,'url'=>$url,'hasToken'=>$secret!==null,'rev'=>$rev];
    }

    private static function sealSecret(Store $store,#[\SensitiveParameter] string $token): string {
        $key=self::key($store,true);
        try {
            $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return base64_encode($nonce.sodium_crypto_secretbox($token,$nonce,$key));
        } finally {sodium_memzero($key);}
    }

    private static function openSecret(Store $store,?string $secret): string {
        if ($secret===null) return '';
        $key=self::key($store,false);
        try {
            $blob=base64_decode($secret,true);
            $length=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            ensure(is_string($blob) && strlen($blob)>=$length+SODIUM_CRYPTO_SECRETBOX_MACBYTES,'Jeton MCP indisponible.',503);
            $token=sodium_crypto_secretbox_open(substr($blob,$length),substr($blob,0,$length),$key);
            ensure(is_string($token),'Jeton MCP indisponible.',503);
            return $token;
        } finally {sodium_memzero($key);}
    }

    private static function key(Store $store,bool $create): string {
        ensure(extension_loaded('sodium'),'Sodium est nécessaire pour protéger le jeton MCP.',503);
        $path=$store->root.'/.mcp.key';
        ensure(!is_link($path),'Clé MCP indisponible.',503);
        if ($create && !file_exists($path)) {
            $out=@fopen($path,'xb');
            ensure(is_resource($out),'Création de la clé MCP impossible.',503);
            $store->created($path);
            $key=random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
            try {ensure(fwrite($out,$key)===strlen($key),'Écriture de la clé MCP impossible.',503);}
            finally {fclose($out);sodium_memzero($key);}
        }
        ensure(file_exists($path),'Clé MCP indisponible.',503);
        $key=file_get_contents(Vault::child($store->root,'.mcp.key'));
        ensure(is_string($key) && strlen($key)===SODIUM_CRYPTO_SECRETBOX_KEYBYTES,'Clé MCP indisponible.',503);
        return $key;
    }
}
