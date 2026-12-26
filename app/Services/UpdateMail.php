<?php
declare(strict_types=1);
namespace CoproFinance;

/** Notifications transactionnelles sans pièce jointe, adresse externe ni lien d’action. */
final class UpdateMail {
    public static function readiness(Store $s,array $cfg): string {
        try {
            if (!Smtp::settings($s)['enabled']) return 'off';
            $path=$cfg['mailer_autoload']??null;
            return is_string($path) && is_file($path) && is_readable($path)?'ready':'missing';
        } catch (\Throwable) {return 'missing';}
    }

    /** Le rôle enregistré sert à sélectionner les candidats. Connect confirme ensuite chaque compte. */
    private static function administrators(Store $s,array $cfg): iterable {
        if (Access::mode($cfg)==='local') {
            new LocalAccounts($s);
            foreach ($s->all("SELECT email FROM accounts.users WHERE enabled=1 AND temporary_until=0 AND role='administrator'") as $row) {
                yield $row['email'];
            }
            return;
        }
        if (Access::mode($cfg)!=='wordpress_oidc') return;
        $issuer=OidcClient::settings($cfg['oidc'])['issuer'];
        foreach ($s->all('SELECT id FROM oidc_accounts WHERE issuer=? AND last_role=?',[$issuer,'administrator']) as $row) {
            try {
                $member=OidcAuth::membership($s,$cfg,(int)$row['id'],'reminder');
                if ($member['copro_role']==='administrator') yield $member['email'];
            } catch (Problem $e) {
                if ($e->getCode()!==403) yield null;
            }
        }
    }

    public static function send(Store $s,array $cfg,string $type,array $event): string {
        $configure=null;
        if (!Smtp::configure($s,false,static function(callable $setup) use (&$configure) {$configure=$setup;})) return 'failed';
        require_once $cfg['mailer_autoload'];
        $message=self::message($cfg['portal'],$type,$event);
        $seen=[];
        $sent=0;
        $failed=false;
        foreach (self::administrators($s,$cfg) as $address) {
            if (!is_string($address) || !filter_var($address,FILTER_VALIDATE_EMAIL)) {$failed=true;continue;}
            $key=strtolower($address);
            if (isset($seen[$key])) continue;
            $seen[$key]=true;
            try {
                $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
                $configure($mail);
                $mail->CharSet='UTF-8';
                $mail->Timeout=8;
                $mail->isHTML(true);
                $mail->addAddress($address);
                $mail->Subject=$message['subject'];
                $mail->Body=$message['html'];
                $mail->AltBody=$message['text'];
                if ($mail->send()) $sent++;
                else $failed=true;
            } catch (\Throwable) {$failed=true;}
        }
        return $sent?($failed?'partial':'sent'):'failed';
    }

    /** Un seul modèle, également utilisable hors ligne pour la recette visuelle. */
    public static function message(string $portal,string $type,array $event): array {
        ensure(in_array($type,['available','installed'],true)
            && preg_match('~\A(?:https://[a-z0-9.-]+|http://127\.0\.0\.1:[0-9]{1,5})\z~i',$portal)
            && ConnectPlugin::release($event['from']??null) && ConnectPlugin::release($event['to']??null),
            'Notification invalide.');
        $installed=$type==='installed';
        ['from'=>$from,'to'=>$to]=$event;
        $when=(new \DateTimeImmutable($event['at']))->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y à H\hi');
        $site=parse_url($portal,PHP_URL_HOST);
        $link=$portal.'/?maintenance=updates#admin';
        $subject=$installed?"Copro Finance $to a été installé":"Copro Finance $to est disponible";
        $title=$installed?'Mise à jour réussie':'Une mise à jour est disponible';
        $label='Maintenance du portail';
        $left=$installed?'Version précédente':'Version actuelle';
        $right=$installed?'Version installée':'Version disponible';
        $copy=$installed
            ?"Le portail utilise désormais la version $to. Une sauvegarde des exercices a été créée avant l’installation."
            :(Updates::compatible($from,$to)
                ?'Consultez les nouveautés et lancez la mise à jour depuis le portail. Une sauvegarde des exercices sera créée avant l’installation.'
                :(Updates::manualCompatible($from,$to)
                    ?'Cette nouvelle série demande votre confirmation dans Administration → Maintenance. Le portail vérifiera la compatibilité puis sauvegardera les exercices et les pièces avant le remplacement des fichiers.'
                    :'Cette version majeure demande une intervention manuelle. Consultez le guide de mise à jour.'));
        $cta=$installed?'Voir le suivi de la mise à jour':'Consulter la mise à jour';
        $date=($installed?'Installation terminée':'Version détectée')." le $when (heure de Paris)";
        $footer='Vous recevez ce message en tant qu’administrateur. Gérez ces e-mails dans Administration → Maintenance → Mises à jour.';
        $text="$title\n$site\n\n$left · $from\n$right · $to\n$date\n\n$copy\n\n$cta\n$link\n\n$footer";
        $badge=$installed?'#b9efd9':'#ffdfae';
        $html=<<<HTML
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>$subject</title></head>
<body style="margin:0;padding:0;background:#f0f5f2;color:#182f2c;font:16px/1.5 Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f0f5f2"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;text-align:left;background:#ffffff;border-radius:18px;border:1px solid #d6e5df">
<tr><td style="border-radius:17px 17px 0 0;background:#103e36;padding:23px 6% 25px;color:#ffffff">
<div style="font-size:21px;font-weight:bold;letter-spacing:-.7px">Copro <span style="color:#eaba83">Finance</span></div>
<div style="margin-top:24px;font-size:12px;letter-spacing:1.6px;text-transform:uppercase;font-weight:bold;color:$badge">$label</div>
<h1 style="font-size:27px;line-height:1.18;letter-spacing:-.7px;margin:6px 0 8px">$title</h1>
<div style="color:#d2ede4;font-size:14px;overflow-wrap:anywhere">$site</div></td></tr>
<tr><td style="padding:26px 6% 27px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#ebf5f0;color:#19483d;border-radius:12px"><tr>
<td width="50%" style="padding:15px 5%;font-size:13px">$left<br><strong style="font-size:22px;color:#47665e;overflow-wrap:anywhere">$from</strong></td>
<td width="50%" style="padding:15px 5%;font-size:13px;border-left:2px solid #ffffff">$right<br><strong style="font-size:22px;overflow-wrap:anywhere">$to</strong></td>
</tr></table>
<p style="color:#546961;font-size:13px;margin:11px 0 21px">$date</p>
<p style="line-height:1.55;margin:0 0 22px">$copy</p>
<table role="presentation" border="0" cellspacing="0" cellpadding="0"><tr><td align="center" style="border-radius:9px;background:#105446;padding:13px 20px"><a style="color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold" href="$link">$cta</a></td></tr></table>
</td></tr><tr><td style="border-top:1px solid #e1ebe6;padding:17px 6% 21px;font-size:13px;color:#526960">$footer</td></tr>
</table></td></tr></table></body></html>
HTML;
        return compact('subject','html','text');
    }
}
