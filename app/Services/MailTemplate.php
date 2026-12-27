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

    /** Les images font partie du message MIME. Aucun téléchargement chez le destinataire. */
    public static function embed(object $mailer,array $parts): string {
        $html=$parts['html'];
        if (!method_exists($mailer,'addStringEmbeddedImage')) return $html;
        $assets=dirname(__DIR__,2).'/public/assets/brand/';
        $kind=$parts['illustration']??'';
        if (in_array($kind,['smtp','maintenance','reminder','invitation','password'],true)) {
            try {
                $art=@file_get_contents($assets.'mail-'.$kind.'.png');
                if ($art && $mailer->addStringEmbeddedImage($art,'copro-'.$kind,$kind.'.png','base64','image/png')) {
                    $cell='<td class="drawing" width="104" align="right" valign="middle" aria-hidden="true">'
                        .'<img width="104" height="68" src="cid:copro-'.$kind.'" alt="" style="border:0;display:block"></td>';
                    $html=str_replace('<!--illustration-->',$cell,$html);
                }
            } catch (\Throwable) { /* Message utilisable sans illustration. */ }
        }
        try {
            $custom=Branding::squareLogo(120);
            $png=$custom===null ? @file_get_contents($assets.'copro.png')
                : base64_decode(substr($custom,strlen('data:image/png;base64,')),true);
            if ($png && $mailer->addStringEmbeddedImage($png,'copro-logo','logo.png','base64','image/png')) {
                $logo='<img src="cid:copro-logo" width="48" height="48" alt="" style="display:block;border:0">';
                $html=preg_replace('~<!--logo-->.*?<!--/logo-->~s',$logo,$html,1)??$html;
            }
        } catch (\Throwable) { /* Conserver les initiales si le logo est illisible. */ }
        return $html;
    }

    private static function row(string $content,int $space,int $size,int $line,string $color): string {
        return '<tr><td class="body-cell" style="padding:'.$space.'px 28px 0;color:'.$color.';font-size:'.$size
            .'px;line-height:'.$line.'px;word-break:break-word;overflow-wrap:anywhere">'.$content.'</td></tr>';
    }

    public static function render(string $topic,string $section,string $title,string $copy,string $note,
        string $context='',array $versions=[],string $hint='',string $link='',string $action='',string $illustration='smtp'): array {
        ['name'=>$name,'primary'=>$primary,'secondary'=>$secondary,'accent'=>$accent]=Branding::current();
        $subject=$name.' · '.$topic;
        $text="$name\n$section\n\n$title\n\n$copy";
        $outer=self::tint($primary,.055);
        $light=self::tint($secondary,.075);
        $border=self::tint($primary,.15);
        $muted=self::tint($primary,.74);
        $parts=preg_split('/[^\p{L}\p{N}]+/u',$name,-1,PREG_SPLIT_NO_EMPTY);
        $letters=mb_substr($parts[0]??'',0,1).mb_substr($parts[1]??'',0,1);
        $mark=self::escape(mb_strtoupper($letters?:mb_substr($name,0,1)));
        $details=self::row('<h1 style="margin:0;font-size:25px;line-height:31px;color:'.$primary.'">'.self::escape($title).'</h1>',26,25,31,$primary);
        $details.=self::row(self::escape($copy),12,16,24,'#25323b');
        if ($versions) {
            $cells='';
            foreach ($versions as $label=>$version) {
                $text.="\n$label · $version";
                $divider=$cells===''?'':'border-left:2px solid #ffffff;';
                $cells.='<td width="50%" valign="top" style="'.$divider.'padding:15px 16px;font-size:13px;line-height:20px;color:'.$primary.'">'
                    .self::escape($label).'<br><strong style="font-size:21px;line-height:28px;overflow-wrap:anywhere">'.self::escape($version).'</strong></td>';
            }
            $details.=self::row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="'
                .$light.'" style="border-radius:12px;table-layout:fixed"><tr>'.$cells.'</tr></table>',20,14,20,$primary);
        }
        if ($hint!=='') {
            $text.="\n\n$hint";
            $details.=self::row('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="'
                .$light.'" style="padding:14px 16px;font-size:15px;line-height:22px;border-radius:0 10px 10px 0;border-left:4px solid '
                .$accent.';color:'.$primary.'">'.self::escape($hint).'</td></tr></table>',20,15,22,$primary);
        }
        if ($context!=='') {
            $text.="\n\n$context";
            $details.=self::row(str_replace(' · ','<br>',self::escape($context)),16,13,20,$muted);
        }
        if ($link!=='') {
            ensure(preg_match('~\A(?:https://[a-z0-9.-]+(?::[0-9]{1,5})?|http://127\.0\.0\.1:[0-9]{1,5})/(?:\?maintenance=updates#admin|\?action=redeem#(?:activation|recuperation)=[0-9a-f]{64})?\z~i',$link)===1,
                'Adresse du portail invalide.');
            $text.="\n\n$action\n$link";
            $url=self::escape($link);
            $button=self::escape($action);
            // Outlook classique gère l'espacement des cellules mieux que les marges des tables.
            $details.=<<<HTML
<tr><td align="center" style="padding:22px 16px 0">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;border-collapse:separate">
<tr><td align="center" valign="middle" bgcolor="$secondary" style="border-radius:9px;text-align:center;mso-padding-alt:13px 22px">
<a href="$url" style="display:block;padding:13px 22px;color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:20px;mso-line-height-rule:exactly;font-weight:bold;text-decoration:none;text-align:center">$button</a>
</td></tr></table></td></tr>
HTML;
        }
        $text.="\n\n$note";
        [$heading,$name,$section,$note]=array_map(self::escape(...),[$subject,$name,$section,$note]);
        $html=<<<HTML
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>$heading</title>
<style>table,td{mso-table-lspace:0pt;mso-table-rspace:0pt}td{font-family:Arial,Helvetica,sans-serif}
@media screen and (max-width:480px){.drawing{width:62px!important}.drawing img{width:62px!important;height:auto!important}.body-cell{padding-left:16px!important;padding-right:16px!important}.brand{font-size:18px!important;line-height:22px!important}.shell{padding:10px 5px!important}}</style></head>
<body bgcolor="$outer" style="margin:0;padding:0;background-color:$outer;color:$primary;font-family:Arial,Helvetica,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="$outer"><tr><td class="shell" align="center" style="padding:28px 12px">
<!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;table-layout:fixed;text-align:left;background-color:#ffffff;border:1px solid $border;border-radius:18px;font-family:Arial,Helvetica,sans-serif">
<tr><td class="body-cell" bgcolor="$primary" style="border-radius:17px 17px 0 0;border-bottom:4px solid $accent;padding:16px 28px;background-color:$primary;background-image:linear-gradient(115deg,$primary,$secondary)">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="table-layout:fixed;color:#ffffff"><tr>
<td width="48" valign="middle" align="left" aria-hidden="true" style="width:48px;color:$accent;font-size:20px;font-weight:bold"><!--logo-->$mark<!--/logo--></td>
<td valign="middle" style="padding:0 8px 0 12px;word-break:break-word;overflow-wrap:anywhere;color:#ffffff">
<div class="brand" style="font-size:21px;line-height:26px;font-weight:bold;letter-spacing:-.4px">$name</div>
<div style="font-size:13px;line-height:20px;color:#ffffff">$section</div>
</td><!--illustration--></tr></table></td></tr>
$details
<tr><td height="26" style="font-size:0;line-height:26px">&nbsp;</td></tr>
<tr><td class="body-cell" style="border-top:1px solid $border;padding:17px 28px 20px;color:$muted;font-size:13px;line-height:20px">$note</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
HTML;
        return compact('subject','html','text','illustration');
    }
}
