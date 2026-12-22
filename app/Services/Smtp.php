<?php
declare(strict_types=1);
namespace CoproFinance;

final class Smtp {
    public static function settings(Store $s): array {
        $row=$s->one('SELECT config,secret,rev FROM smtp_settings WHERE id=1');
        return $row?decode($row['config'])+['hasPassword'=>$row['secret']!==null,'rev'=>$row['rev']]:
            ['enabled'=>false,'host'=>'','port'=>587,'security'=>'starttls','username'=>'',
             'fromEmail'=>'','fromName'=>Branding::current()['name'],'hasPassword'=>false,'rev'=>0];
    }

    public static function save(Portal $portal,#[\SensitiveParameter] array $input): array {
        $portal->user->administrator();
        $s=$portal->s;
        $old=$s->one('SELECT config,secret,rev FROM smtp_settings WHERE id=1');
        $rev=$old['rev']??0;
        ensure(($input['rev']??null)===$rev,'Paramètres modifiés. Rouvrez l’écran SMTP.',409);
        $enabled=($input['enabled']??false)===true;
        $host=trim(plain($input['host']??'',253,false));
        $port=$input['port']??null;
        $security=$input['security']??null;
        $username=trim(plain($input['username']??'',255,false));
        $fromEmail=trim(plain($input['fromEmail']??'',254,false));
        $fromName=trim(plain($input['fromName']??'',100,false));
        ensure(($host==='' && !$enabled) || filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false ||
            filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false,'Indiquez un seul serveur SMTP valide.');
        ensure(is_int($port) && $port>=1 && $port<=65535 && in_array($security,['starttls','smtps'],true),
            'Port ou chiffrement SMTP invalide.');
        ensure(($fromEmail==='' && !$enabled) || filter_var($fromEmail,FILTER_VALIDATE_EMAIL)!==false,'Adresse d’expédition invalide.');
        $password=plain($input['password']??'',1024,false);
        $secret=$old['secret']??null;
        if (($input['removePassword']??false)===true) $secret=null;
        if ($password!=='') {
            $key=self::key($s,true);
            try {
                $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                $secret=base64_encode($nonce.sodium_crypto_secretbox($password,$nonce,$key));
            } finally {sodium_memzero($key);}
        }
        ensure(!$enabled || $username==='' || $secret!==null,'Renseignez le mot de passe du compte SMTP.');
        $config=compact('enabled','host','port','security','username','fromEmail','fromName');
        $s->run('INSERT INTO smtp_settings(id,config,secret,rev) VALUES(1,?,?,?)
            ON CONFLICT(id) DO UPDATE SET config=excluded.config,secret=excluded.secret,rev=excluded.rev',
            [encode($config),$secret,$rev+1]);
        $s->audit('', $portal->user,'paramètres SMTP','messagerie');
        return $config+['hasPassword'=>$secret!==null,'rev'=>$rev+1];
    }

    public static function configure(Store $s, bool $fallback,callable $hook): bool {
        $row=$s->one('SELECT config,secret FROM smtp_settings WHERE id=1');
        if ($row===null) return $fallback;
        $config=decode($row['config']);
        if (!$config['enabled']) return false;
        $password='';
        if ($config['username']!=='') {
            $blob=base64_decode($row['secret']??'',true);
            $length=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            ensure(is_string($blob) && strlen($blob)>=$length+SODIUM_CRYPTO_SECRETBOX_MACBYTES,'Secret SMTP indisponible',503);
            $key=self::key($s,false);
            try {$password=sodium_crypto_secretbox_open(substr($blob,$length),substr($blob,0,$length),$key);}
            finally {sodium_memzero($key);}
            ensure(is_string($password),'Secret SMTP indisponible',503);
        }
        $hook(static function(object $mailer) use ($config,$password): void {
            $mailer->isSMTP();
            $mailer->Host=$config['host'];
            $mailer->Port=$config['port'];
            $mailer->SMTPSecure=$config['security']==='smtps'?'ssl':'tls';
            $mailer->SMTPAutoTLS=false;
            $mailer->SMTPDebug=0;
            $mailer->SMTPOptions=[];
            $mailer->SMTPAuth=$config['username']!=='';
            $mailer->Username=$config['username'];
            $mailer->Password=$password;
            $mailer->setFrom($config['fromEmail'],$config['fromName']);
        });
        return true;
    }

    private static function key(Store $s,bool $create): string {
        $path=$s->root.'/.smtp.key';
        ensure(!is_link($path),'Clé SMTP indisponible',503);
        if ($create && !file_exists($path)) {
            $out=@fopen($path,'xb');
            ensure(is_resource($out),'Création de la clé SMTP impossible',503);
            $key=random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
            try {ensure(fwrite($out,$key)===strlen($key),'Écriture de la clé SMTP impossible',503);}
            finally {fclose($out); sodium_memzero($key);}
        }
        $key=file_get_contents(Vault::child($s->root,'.smtp.key'));
        ensure(is_string($key) && strlen($key)===SODIUM_CRYPTO_SECRETBOX_KEYBYTES,'Clé SMTP indisponible',503);
        return $key;
    }
}
