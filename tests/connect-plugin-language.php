<?php
declare(strict_types=1);

use CoproFinance\Connect\{Access, Admin, AdminNotice, I18n, Link, ProfileIds};

// Test de Connect inclus depuis connect-plugin.php. Les courriels restent en mémoire.
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(1);
(static function () {
    global $connectUser, $connectUsers, $connectLocales, $connectSiteLocale, $connectMail, $brandRequests;
    $original = Link::settings();
    $messages = $connectMail ?? [];
    $requests = $brandRequests ?? [];
    $strings = require dirname(__DIR__).'/wordpress-integration/copro-finance-connect/includes/translations.php';
    $parameters = static function(string $value): array {
        preg_match_all('/\{[a-z]+\}/', $value, $matches);
        sort($matches[0]);
        return $matches[0];
    };
    foreach ($strings as $key => $row) {
        check(is_string($key) && array_is_list($row) && count($row) === 5, 'Cinq traductions par libellé de Connect');
        foreach ($row as $value) {
            check(is_string($value) && trim($value)!=='' && !preg_match('/[\p{Cc}<>]/u', $value)
                && $parameters($key)===$parameters($value), 'Texte brut et paramètres inchangés dans Connect');
        }
    }
    $connectSiteLocale = 'it_IT';
    check(I18n::language()==='it', 'La langue du site s’applique sans préférence personnelle');
    foreach (['nl_NL','français','en_US<script>','de_DE/../../x','','../pt',null,[],false] as $bad) {
        check(I18n::code($bad)==='fr', 'Repli français sans chemin de langue dynamique');
    }
    $cases = [
        ['fr_FR','fr','Renouveler le secret','Copropriétaire','Nouvel administrateur WordPress'],
        ['en-GB','en','Renew secret','Co-owner','New WordPress administrator'],
        ['it_IT','it','Rinnova il segreto','Condomino','Nuovo amministratore WordPress'],
        ['es_MX','es','Renovar secreto','Copropietario','Nuevo administrador de WordPress'],
        ['de_DE_formal','de','Geheimnis erneuern','Miteigentümer','Neuer WordPress-Administrator'],
        ['pt_BR','pt','Renovar segredo','Condómino','Novo administrador WordPress'],
    ];
    foreach ($cases as [$locale,$code,$renew,$role,$topic]) {
        $connectLocales = [1=>$locale, 6=>$code==='en'?'de_DE':'en_US'];
        $html = screen();
        check(str_contains($html, 'lang="'.$code.'"') && str_contains($html, '>'.$renew.'</button>')
            && !str_contains($html, 'id="cfc-secret"'), 'Réglages localisés et secret non réaffiché');
        ob_start();
        Admin::profile($connectUsers[2]);
        $profile = ob_get_clean();
        check(str_contains($profile, 'value="'.ProfileIds::OWNER.'"') && str_contains($profile, '>'.$role.'</option>'),
            'Profil traduit et identifiant WordPress conservé');
        $label = Access::ROLES[ProfileIds::OWNER];
        check(apply_filters('gettext_with_context',$label,$label,'User role','default')===$role
            && apply_filters('gettext_with_context',$label,$label,'User role','tiers')===$label
            && apply_filters('gettext_with_context','Ma résidence',$label,'User role','default')==='Ma résidence',
            'Isolation des traductions de rôles');
        $connectUser = 6;
        check(!str_contains(screen(),'id="cfc-client"'), 'Le changement de langue ne donne aucun droit');
        check(AdminNotice::send('compte1@example.test',6,$original,1), 'Envoi en mémoire');
        $last = end($connectMail);
        check(str_ends_with($last['subject'],' · '.$topic) && str_contains($last['message'],'<html lang="'.$code.'">')
            && str_contains($last['alt'],'6') && str_contains($last['alt'],PORTAL.'/#admin')
            && !str_contains($last['alt'],'{id}') && !str_contains($last['message'],$original['client_id']),
            'Le message HTML et sa version texte suivent la langue du destinataire');
        check(I18n::language()!==$code && Link::settings()===$original, 'La langue active et la liaison ne changent pas');
        $connectUser = 1;
    }
    $connectMail = $messages;
    $brandRequests = $requests;
    $connectLocales = [];
    $connectSiteLocale = 'fr_FR';
})();
