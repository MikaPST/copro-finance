<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

defined('ABSPATH') || exit;
require_once __DIR__.'/I18n.php';

/** Seule l’alerte de Connect emprunte la présentation du portail. WordPress garde son transport. */
final class AdminNotice {
    private const LIMIT=710000;

    private static function identity(mixed $value): ?array {
        if (!is_array($value) || !is_string($value['name']??null) || trim($value['name'])===''
            || !preg_match('/\A[^\p{Cc}\p{Cf}<>]{1,40}\z/u',$value['name'])
            || !is_string($value['theme']??null) || !isset(Palette::THEMES[$value['theme']])) return null;
        $logo=$value['logo']??'';
        $bytes=is_string($logo) && strlen($logo)<self::LIMIT ? base64_decode($logo,true) : false;
        $size=$bytes ? @getimagesizefromstring($bytes) : false;
        $valid=$size && $size[2]===IMAGETYPE_PNG && min($size[0],$size[1])>=1 && max($size[0],$size[1])<=256;
        return ['name'=>$value['name'],'theme'=>$value['theme'],'logo'=>$valid?$logo:''];
    }

    private static function appearance(string $portal,string $client): array {
        $key='cfc_mail_'.hash('sha256',$portal."\n".$client);
        try {
            // Aucun identifiant, cookie, secret ou contenu de l’alerte ne quitte WordPress.
            $response=wp_safe_remote_get($portal.'/?action=wordpressMailBrand',[
                'redirection'=>0,'timeout'=>3,'sslverify'=>true,'cookies'=>[],'limit_response_size'=>self::LIMIT+1,
                'headers'=>['Accept'=>'application/json','Cache-Control'=>'no-cache'],'user-agent'=>'Copro-Finance-Connect',
            ]);
            if (!is_wp_error($response) && (int)wp_remote_retrieve_response_code($response)===200) {
                $body=wp_remote_retrieve_body($response);
                $brand=strlen($body)<=self::LIMIT ? self::identity(json_decode($body,true,4)) : null;
                if ($brand) {
                    set_transient($key,$brand,7*86400);
                    return $brand;
                }
            }
        } catch (\Throwable) { /* Une indisponibilité du portail ne doit pas supprimer une alerte. */ }
        return self::identity(get_transient($key))??['name'=>'Copro Finance','theme'=>'foret','logo'=>''];
    }

    public static function message(string $name,string $theme,int $id,string $portal,string $locale='fr'): array {
        $locale=I18n::code($locale);
        $t=static fn(string $key): string=>I18n::t($key,$locale);
        return MailLayout::render(
            name:$name,theme:$theme,topic:$t('Nouvel administrateur WordPress'),section:$t('Accès WordPress'),
            title:$t('Nouveaux droits d’administration'),
            copy:strtr($t('Le compte n° {id} dispose désormais des droits d’administration sur WordPress.'),['{id}'=>(string)$id]),
            hint:$t('Vérifiez son profil dans Administration → Utilisateurs et connexion → Accès WordPress.'),
            note:$t('Vous recevez cette alerte de Copro Finance Connect en tant qu’administrateur principal du portail.'),
            link:Link::address($portal).'/#admin',action:$t('Ouvrir l’administration'),illustration:'access',locale:$locale
        );
    }

    public static function send(string $recipient,int $id,array $settings,int $recipientId=0): bool {
        $portal=Link::address($settings['portal']);
        $brand=self::appearance($portal,$settings['client_id']);
        $parts=self::message($brand['name'],$brand['theme'],$id,$portal,I18n::language($recipientId));
        $configure=static function(object $mailer) use ($parts,$brand): void {
            if (($mailer->Body??null)!==$parts['html']) return;
            $dir=__DIR__.'/../images/';
            $logo=base64_decode($brand['logo'],true)?:@file_get_contents($dir.'copro.png');
            $mailer->AltBody=$parts['text'];
            $mailer->Body=MailLayout::embed($mailer,$parts,$logo?:'',$dir);
        };
        add_action('phpmailer_init',$configure);
        try {
            return wp_mail($recipient,$parts['subject'],$parts['html'],['Content-Type: text/html; charset=UTF-8']);
        } finally {
            remove_action('phpmailer_init',$configure);
        }
    }
}
