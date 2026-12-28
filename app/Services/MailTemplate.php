<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\MailLayout;

/** Le modèle est chargé à la composition, après le remplacement vérifié des fichiers en maintenance. */
final class MailTemplate {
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

    public static function embed(object $mailer,array $parts): string {
        require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/MailLayout.php';
        $assets=dirname(__DIR__,2).'/public/assets/brand/';
        return MailLayout::embed($mailer,$parts,Branding::mailLogo(),$assets);
    }

    public static function render(string $topic,string $section,string $title,string $copy,string $note,
        string $context='',array $versions=[],string $hint='',string $link='',string $action='',string $illustration='smtp'): array {
        if ($link!=='') {
            ensure(preg_match('~\A(https?://[^/]+)/(?:\?maintenance=updates#admin|\?action=redeem#(?:activation|recuperation)=[0-9a-f]{64})?\z~i',$link,$parts)===1
                && (preg_match('~\A(?:https://[a-z0-9.-]+(?::[0-9]{1,5})?|http://127\.0\.0\.1:[0-9]{1,5})\z~i',$parts[1])
                    || $parts[1]===Environment::lanOrigin()),
                'Adresse du portail invalide.');
        }
        require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/MailLayout.php';
        $brand=Branding::current();
        return MailLayout::render($brand['name'],$brand['theme'],$topic,$section,$title,$copy,$note,
            $context,$versions,$hint,$link,$action,$illustration);
    }
}
