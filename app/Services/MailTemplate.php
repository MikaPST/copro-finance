<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\MailLayout;

/** Le modèle est chargé à la composition, après le remplacement vérifié des fichiers en maintenance. */
final class MailTemplate {
    public static function test(?string $locale=null): array {
        return self::render(
            topic:'Test SMTP',section:'Messagerie',title:'Test SMTP réussi',
            copy:'Un administrateur a testé l’envoi d’e-mails depuis {name}. Ce message confirme que l’envoi fonctionne pour cette adresse.',
            note:'Cet essai ne modifie ni les réglages enregistrés ni vos abonnements aux notifications.',
            context:'Test effectué le {date} à {time} (heure de Paris)',
            hint:'Si vous avez modifié les réglages SMTP, cliquez sur « Enregistrer » dans le portail pour les conserver.',
            locale:$locale,date:new \DateTimeImmutable()
        );
    }

    public static function embed(object $mailer,array $parts): string {
        require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/MailLayout.php';
        $assets=dirname(__DIR__,2).'/public/assets/brand/';
        return MailLayout::embed($mailer,$parts,Branding::mailLogo(),$assets);
    }

    /** Traduire le modèle avant d’insérer les données. Une section nulle reprend le nom de la résidence. */
    public static function render(string $topic,?string $section,string $title,string $copy,string $note,
        string $context='',array $versions=[],string $hint='',string $link='',string $action='',string $illustration='smtp',
        ?string $locale=null,?\DateTimeImmutable $date=null,array $values=[]): array {
        if ($link!=='') {
            ensure(preg_match('~\A(https?://[^/]+)/(?:\?maintenance=updates#admin|\?action=redeem#(?:activation|recuperation)=[0-9a-f]{64})?\z~i',$link,$parts)===1
                && (preg_match('~\A(?:https://[a-z0-9.-]+(?::[0-9]{1,5})?|http://127\.0\.0\.1:[0-9]{1,5})\z~i',$parts[1])
                    || $parts[1]===Environment::lanOrigin()),
                'Adresse du portail invalide.');
        }
        require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/MailLayout.php';
        $brand=Branding::current();
        $locale??=I18n::code();
        if (!I18n::valid($locale)) $locale='fr';
        $values['{name}']=$brand['name'];
        if ($date) {
            $paris=$date->setTimezone(new \DateTimeZone('Europe/Paris'));
            $values['{date}']=$paris->format(match ($locale) {'de'=>'d.m.Y','en'=>'j M Y',default=>'d/m/Y'});
            $values['{time}']=$paris->format($locale==='fr'?'H\hi':'H:i');
        }
        $t=static fn(string $text): string=>$text===''?'':strtr(I18n::t($text,$locale),$values);
        $labels=[];
        foreach ($versions as $label=>$version) $labels[$t($label)]=$version;
        if ($section!==null) $section=$t($section);
        elseif ($brand['rev']===0 && $brand['residence']===Branding::DEFAULTS['residence']) $section=$t('Ma copropriété');
        else $section=$brand['residence'];
        $message=MailLayout::render($brand['name'],$brand['theme'],$t($topic),$section,$t($title),$t($copy),$t($note),
            $date?$t($context):$context,$labels,$t($hint),$link,$t($action),$illustration);
        // Le modèle partagé avec l’extension WordPress autonome est en français par défaut.
        $message['html']=str_replace('<html lang="fr">','<html lang="'.$locale.'">',$message['html']);
        return $message;
    }
}
