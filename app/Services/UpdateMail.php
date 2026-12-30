<?php
declare(strict_types=1);
namespace CoproFinance;

/** Notifications de maintenance avec lien de consultation et images intégrées. */
final class UpdateMail {
    public static function readiness(Store $s,array $cfg): string {
        try {
            if (!Smtp::settings($s)['enabled']) return 'off';
            Smtp::loadMailer($cfg);
            return 'ready';
        } catch (\Throwable) {return 'missing';}
    }

    /** Le rôle enregistré sert à sélectionner les candidats. Connect confirme ensuite chaque compte. */
    private static function administrators(Store $s,array $cfg): iterable {
        if (Access::mode($cfg)==='local') {
            new LocalAccounts($s);
            foreach ($s->all("SELECT id,email FROM accounts.users WHERE enabled=1 AND temporary_until=0 AND role='administrator'") as $row) {
                yield (int)$row['id']=>$row['email'];
            }
            return;
        }
        if (Access::mode($cfg)!=='wordpress_oidc') return;
        $issuer=OidcClient::settings($cfg['oidc'])['issuer'];
        foreach ($s->all('SELECT id FROM oidc_accounts WHERE issuer=? AND last_role=?',[$issuer,'administrator']) as $row) {
            try {
                $member=OidcAuth::membership($s,$cfg,(int)$row['id'],'reminder');
                if ($member['copro_role']==='administrator') yield (int)$row['id']=>$member['email'];
            } catch (Problem $e) {
                if ($e->getCode()!==403) yield null;
            }
        }
    }

    public static function send(Store $s,array $cfg,string $type,array $event): string {
        $configure=null;
        if (!Smtp::configure($s,false,static function(callable $setup) use (&$configure) {$configure=$setup;})) return 'failed';
        Smtp::loadMailer($cfg);
        $messages=[];
        $seen=[];
        $sent=0;
        $failed=false;
        foreach (self::administrators($s,$cfg) as $id=>$address) {
            if (!is_string($address) || !filter_var($address,FILTER_VALIDATE_EMAIL)) {$failed=true;continue;}
            $key=strtolower($address);
            if (isset($seen[$key])) continue;
            $seen[$key]=true;
            try {
                $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
                $configure($mail);
                $mail->Timeout=8;
                $mail->addAddress($address);
                $locale=Language::forUser($s->root,$id);
                $messages[$locale]??=self::message($cfg['portal'],$type,$event,$locale);
                Smtp::message($mail,$messages[$locale]);
                if ($mail->send()) $sent++;
                else $failed=true;
            } catch (\Throwable) {$failed=true;}
        }
        return $sent?($failed?'partial':'sent'):'failed';
    }

    /** Un seul modèle, également utilisable hors ligne pour la recette visuelle. */
    public static function message(string $portal,string $type,array $event,?string $locale=null): array {
        ensure(in_array($type,['available','installed'],true)
            && (preg_match('~\A(?:https://[a-z0-9.-]+|http://127\.0\.0\.1:[0-9]{1,5})\z~i',$portal)
                || $portal===Environment::lanOrigin())
            && ConnectPlugin::release($event['from']??null) && ConnectPlugin::release($event['to']??null),
            'Notification invalide.');
        $installed=$type==='installed';
        ['from'=>$from,'to'=>$to]=$event;
        $when=new \DateTimeImmutable($event['at']);
        $site=parse_url($portal,PHP_URL_HOST);
        $link=$portal.'/?maintenance=updates#admin';
        $subject=$installed?'Version {version} installée':'Version {version} disponible';
        $title=$installed?'Mise à jour réussie':'Une mise à jour est disponible';
        $left=$installed?'Version précédente':'Version actuelle';
        $right=$installed?'Version installée':'Version disponible';
        $copy=$installed
            ?'Le portail utilise désormais la version {version}. Une sauvegarde des exercices a été créée avant l’installation.'
            :(Updates::compatible($from,$to)
                ?'Consultez les nouveautés et lancez la mise à jour depuis le portail. Une sauvegarde des exercices sera créée avant l’installation.'
                :(Updates::manualCompatible($from,$to)
                    ?'Cette nouvelle série demande votre confirmation dans Administration → Maintenance. Le portail vérifiera la compatibilité puis sauvegardera les exercices et les pièces avant le remplacement des fichiers.'
                    :'Cette version majeure demande une intervention manuelle. Consultez le guide de mise à jour.'));
        $cta=$installed?'Voir le suivi de la mise à jour':'Consulter la mise à jour';
        if (!$installed && Updates::docker()) {
            $subject='Image Docker {version} disponible';
            $title='Une nouvelle image Docker est disponible';
            $copy='Sauvegardez vos données, puis récupérez {image} sur l’hôte Docker. Recréez le conteneur avec les mêmes volumes et réglages.';
            $cta='Voir les instructions Docker';
        }
        $date=$installed?'Installation terminée le {date} à {time} (heure de Paris) · {site}'
            :'Version détectée le {date} à {time} (heure de Paris) · {site}';
        $footer='Vous recevez ce message en tant qu’administrateur. Gérez ces e-mails dans Administration → Maintenance → Mises à jour.';
        return MailTemplate::render(
            topic:$subject,section:'Maintenance du portail',title:$title,copy:$copy,note:$footer,
            context:$date,versions:[$left=>$from,$right=>$to],link:$link,action:$cta,illustration:'maintenance',
            locale:$locale,date:$when,values:['{version}'=>$to,'{site}'=>$site,'{image}'=>'ghcr.io/mikapst/copro-finance:'.$to]
        );
    }
}
