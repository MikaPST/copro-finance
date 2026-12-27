<?php
declare(strict_types=1);
namespace CoproFinance;

/** Modèle des courriels du portail, lisible sans images ni ressources distantes. */
final class MailTemplate {
    private static function escape(string $value): string {
        return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    /** Teinte claire issue de la palette enregistrée, y compris dans les clients sans CSS moderne. */
    private static function tint(string $hex,float $amount): string {
        $color='#';
        foreach (str_split(substr($hex,1),2) as $component) {
            $color.=sprintf('%02x',(int)round(255-(255-hexdec($component))*$amount));
        }
        return $color;
    }

    public static function test(): array {
        $brand=Branding::current();
        $date=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Paris')))->format('d/m/Y à H\hi');
        return self::render(
            topic:'Test SMTP',section:'Messagerie',title:'Test SMTP réussi',
            copy:"Un administrateur a testé l’envoi d’e-mails depuis {$brand['name']}. Ce message confirme que l’envoi fonctionne pour cette adresse.",
            note:'Cet essai ne modifie ni les réglages enregistrés ni vos abonnements aux notifications.',
            context:"Test effectué le $date (heure de Paris)",
            hint:'Si vous avez modifié les réglages SMTP, cliquez sur « Enregistrer » dans le portail pour les conserver.'
        );
    }

    public static function render(string $topic,string $section,string $title,string $copy,string $note,
        string $context='',array $versions=[],string $hint='',string $link='',string $action='',bool $embeddedLogo=false): array {
        ['name'=>$name,'primary'=>$primary,'secondary'=>$secondary,'accent'=>$accent]=Branding::current();
        $subject=$name.' · '.$topic;
        $text="$name\n$section\n\n$title\n\n$copy";
        $outer=self::tint($primary,.055);
        $light=self::tint($secondary,.075);
        $border=self::tint($primary,.15);
        $muted=self::tint($primary,.72);
        $parts=preg_split('/[^\p{L}\p{N}]+/u',$name,-1,PREG_SPLIT_NO_EMPTY);
        $letters=mb_substr($parts[0]??'',0,1).mb_substr($parts[1]??'',0,1);
        $mark=self::escape(mb_strtoupper($letters?:mb_substr($name,0,1)));
        if ($embeddedLogo) $mark='<img alt="" src="cid:copro-logo" width="44" height="44" style="display:block;border:0">';
        $details='';
        if ($versions) {
            $cells='';
            foreach ($versions as $label=>$version) {
                $text.="\n$label · $version";
                $cells.='<td width="50%" valign="top" style="padding:14px 5%;font-size:13px;border-right:2px solid #ffffff">'
                    .self::escape($label).'<br><strong style="font-size:22px;overflow-wrap:anywhere">'.self::escape($version).'</strong></td>';
            }
            $details=<<<HTML
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="$light" style="margin-top:20px;border-radius:12px;color:$primary;table-layout:fixed"><tr>$cells</tr></table>
HTML;
        }
        if ($hint!=='') {
            $text.="\n\n$hint";
            $details.='<p style="margin:20px 0 0;padding:14px 18px;font-size:15px;line-height:1.55;border-radius:0 10px 10px 0;'
                ."border-left:4px solid $accent;background-color:$light;color:$primary".'">'.self::escape($hint).'</p>';
        }
        if ($context!=='') {
            $text.="\n\n$context";
            $details.='<p style="margin:16px 0 0;font-size:13px;line-height:1.5;overflow-wrap:anywhere;color:'.$muted.'">'.self::escape($context).'</p>';
        }
        if ($link!=='') {
            ensure(preg_match('~\A(?:https://[a-z0-9.-]+(?::[0-9]{1,5})?|http://127\.0\.0\.1:[0-9]{1,5})/(?:\?maintenance=updates#admin|\?action=redeem#(?:activation|recuperation)=[0-9a-f]{64})?\z~i',$link)===1,
                'Adresse du portail invalide.');
            $text.="\n\n$action\n$link";
            $url=self::escape($link);
            $button=self::escape($action);
            $details.='
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px"><tr>
<td align="center" bgcolor="'.$secondary.'" style="border-radius:9px;mso-padding-alt:13px 20px">
<a href="'.$url.'" style="display:inline-block;padding:13px 20px;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none">'.$button.'</a>
</td></tr></table>';
        }
        $text.="\n\n$note";
        [$heading,$name,$section,$title,$copy,$note]=array_map(self::escape(...),[$subject,$name,$section,$title,$copy,$note]);
        $html=<<<HTML
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>$heading</title></head>
<body bgcolor="$outer" style="margin:0;padding:0;background-color:$outer;color:$primary;font-family:Arial,Helvetica,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="$outer"><tr><td align="center" style="padding:28px 12px">
<!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;table-layout:fixed;text-align:left;background-color:#ffffff;border:1px solid $border;border-radius:18px;font-family:Arial,Helvetica,sans-serif">
<tr><td bgcolor="$primary" style="border-radius:17px 17px 0 0;border-bottom:4px solid $accent;padding:25px 6%;background-color:$primary;background-image:linear-gradient(115deg,$primary,$secondary)">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="table-layout:fixed;color:#ffffff"><tr>
<td aria-hidden="true" bgcolor="$accent" width="48" height="48" align="center" style="width:48px;height:48px;color:$primary;border-radius:13px;font-size:19px;font-weight:bold">$mark</td>
<td style="padding-left:15px;word-break:break-word;overflow-wrap:anywhere">
<div style="font-size:21px;line-height:1.2;font-weight:bold;letter-spacing:-.4px">$name</div>
<div style="margin-top:4px;font-size:13px;line-height:1.4">$section</div>
</td></tr></table></td></tr>
<tr><td style="padding:28px 6%;overflow-wrap:anywhere">
<h1 style="margin:0 0 14px;font-size:26px;line-height:1.23;letter-spacing:-.6px;color:$primary">$title</h1>
<p style="margin:0;color:#25323b;line-height:1.6;font-size:16px">$copy</p>
$details
</td></tr>
<tr><td style="border-top:1px solid $border;padding:17px 6% 20px;color:$muted;font-size:13px;line-height:1.55">$note</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
        return compact('subject','html','text');
    }
}
