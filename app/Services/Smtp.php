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

    public static function loadMailer(array $cfg): void {
        $path=$cfg['mailer_autoload']??'';
        if ($path!=='') {
            ensure(is_string($path) && is_file($path) && is_readable($path),'Chargeur PHPMailer indisponible.',503);
            require_once $path;
        } elseif (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            foreach (['Exception','SMTP','PHPMailer'] as $name) {
                require_once dirname(__DIR__).'/ThirdParty/PHPMailer/'.$name.'.php';
            }
        }
        ensure(class_exists(\PHPMailer\PHPMailer\PHPMailer::class),'PHPMailer indisponible.',503);
    }

    private static function validate(Store $s,#[\SensitiveParameter] array $input,bool $test): array {
        $keys=['enabled','host','port','security','username','fromEmail','fromName','password','removePassword','rev'];
        if ($test) $keys[]='recipient';
        ensure(!array_diff(array_keys($input),$keys) && is_bool($input['enabled']??false)
            && is_bool($input['removePassword']??false),'Paramètres SMTP invalides.');
        foreach (['host','username','fromEmail','fromName','recipient'] as $field) {
            ensure(!isset($input[$field]) || (is_string($input[$field]) && !preg_match('/[\r\n\x00]/',$input[$field])),
                'Utilisez une seule ligne par champ SMTP.');
        }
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
        ensure(($host==='' && !$enabled && !$test) || filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)!==false ||
            filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false,'Indiquez un seul serveur SMTP valide.');
        ensure(is_int($port) && $port>=1 && $port<=65535 && in_array($security,['starttls','smtps'],true),
            'Port ou chiffrement SMTP invalide.');
        ensure(($fromEmail==='' && !$enabled && !$test) || filter_var($fromEmail,FILTER_VALIDATE_EMAIL)!==false,'Adresse d’expédition invalide.');
        $password=plain($input['password']??'',1024,false);
        $secret=$old['secret']??null;
        if (($input['removePassword']??false)===true) $secret=null;
        if ($secret!==null && $password==='') {
            $stored=decode($old['config']);
            ensure(strcasecmp($host,$stored['host'])===0 && $username===$stored['username'],
                'Le serveur ou l’identifiant a changé. Saisissez de nouveau le mot de passe ou cochez son effacement.');
        }
        ensure(!($enabled || $test) || $username==='' || $password!=='' || $secret!==null,
            'Renseignez le mot de passe du compte SMTP.');
        $config=compact('enabled','host','port','security','username','fromEmail','fromName');
        return [$config,$secret,$password,$rev];
    }

    public static function save(Portal $portal,#[\SensitiveParameter] array $input): array {
        $portal->user->administrator();
        $s=$portal->s;
        [$config,$secret,$password,$rev]=self::validate($s,$input,false);
        if ($password!=='') {
            $key=self::key($s,true);
            try {
                $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                $secret=base64_encode($nonce.sodium_crypto_secretbox($password,$nonce,$key));
            } finally {sodium_memzero($key);}
        }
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
        $hook(self::transport($config,$config['username']===''?'':self::password($s,$row['secret'])));
        return true;
    }

    private static function password(Store $s,#[\SensitiveParameter] ?string $secret): string {
        $blob=base64_decode($secret??'',true);
        $length=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        ensure(is_string($blob) && strlen($blob)>=$length+SODIUM_CRYPTO_SECRETBOX_MACBYTES,'Secret SMTP indisponible',503);
        $key=self::key($s,false);
        try {$password=sodium_crypto_secretbox_open(substr($blob,$length),substr($blob,0,$length),$key);}
        finally {sodium_memzero($key);}
        ensure(is_string($password),'Secret SMTP indisponible',503);
        return $password;
    }

    private static function transport(array $config,#[\SensitiveParameter] string $password): \Closure {
        return static function(object $mailer) use ($config,$password): void {
            $mailer->isSMTP();
            $mailer->Host=$config['host'];
            $mailer->Port=$config['port'];
            $mailer->SMTPSecure=$config['security']==='smtps'?'ssl':'tls';
            $mailer->SMTPAutoTLS=false;
            $mailer->SMTPDebug=0;
            $mailer->XMailer='Copro Finance';
            $mailer->SMTPOptions=[];
            $mailer->SMTPAuth=$config['username']!=='';
            $mailer->Username=$config['username'];
            $mailer->Password=$password;
            $mailer->setFrom($config['fromEmail'],$config['fromName']);
        };
    }

    /** Essai ponctuel. Aucun réglage ni destinataire n’est enregistré. */
    public static function test(Portal $portal,#[\SensitiveParameter] array $input,array $cfg): array {
        $portal->user->administrator();
        $s=$portal->s;
        $recipient=trim(plain($input['recipient']??'',254,false));
        ensure(!strpbrk($recipient,',;') && filter_var($recipient,FILTER_VALIDATE_EMAIL)!==false,
            'Indiquez une seule adresse de test valide.');
        $setup=$s->tx(static function() use ($portal,$s,$input) {
            [$config,$secret,$password]=self::validate($s,$input,true);
            $count=$s->one("SELECT COUNT(*) AS n FROM audit WHERE action='smtp.test' AND author=? AND changed>=?",
                [$portal->user->id,gmdate('c',time()-60)]);
            ensure((int)$count['n']<3,'Trois essais par minute maximum. Patientez avant de réessayer.',429);
            if ($config['username']!=='' && $password==='') $password=self::password($s,$secret);
            $s->audit('',$portal->user,'smtp.test','messagerie',null,'demandé');
            return self::transport($config,$password);
        });
        // La transaction est terminée avant toute connexion au relais.
        try {
            self::loadMailer($cfg);
            $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
            $setup($mail);
            $mail->CharSet='UTF-8';
            $mail->Timeout=8;
            $mail->getSMTPInstance()->Timelimit=12;
            $mail->addAddress($recipient);
            $mail->isHTML(true);
            $mail->Subject='Copro Finance · Test SMTP';
            $body='Vous avez reçu ce message parce qu’un administrateur a testé l’envoi d’e-mails depuis Copro Finance.';
            $note='Cet essai ne modifie ni les réglages ni vos abonnements aux notifications.';
            $mail->AltBody="Test SMTP réussi\n\n$body\n\n$note";
            $mail->Body='<div lang="fr" style="background:#edf5f1;padding:24px;font:16px/1.5 Arial,sans-serif;color:#153b34">'
                .'<div style="max-width:540px;margin:auto;background:#fff;border-radius:12px;padding:24px">'
                .'<strong style="color:#146655">Copro Finance</strong><h1 style="font-size:23px">Test SMTP réussi</h1>'
                .'<p>'.$body.'</p><p style="font-size:14px;color:#526960">'.$note.'</p></div></div>';
            $sent=$mail->send();
        } catch (\Throwable) {$sent=false;}
        ensure($sent,'Envoi impossible. Vérifiez le serveur, le port, le chiffrement, les identifiants et les adresses SMTP.',502);
        return ['sent'=>true];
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
