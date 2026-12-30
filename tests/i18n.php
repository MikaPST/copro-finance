<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';

function checkLocale(bool $ok,string $label): void {
    if (!$ok) throw new \RuntimeException('Langues · '.$label);
}
function markers(string $s): array {
    preg_match_all('/\{[a-zA-Z0-9_]+\}/',$s,$matches);
    sort($matches[0]);
    return $matches[0];
}
function pageDictionary(bool $wizard,string $scope): array {
    $html=I18n::scripts($wizard,$scope);
    checkLocale(substr_count($html,'</script>')===2 && str_contains($html,'i18n-runtime.js?v='),'chargement versionné');
    preg_match('~<script[^>]+>(.*?)</script>~s',$html,$matches);
    return decode($matches[1])['dict'];
}

$codes=array_keys(I18n::names());
checkLocale($codes===['fr','en','it','es','de','pt'],'ordre des traductions');
foreach (['de-AT,fr;q=0.1'=>'de','pt-BR;q=0.8, it;q=0.9'=>'it','ja-JP, es;q=0.8, de;q=0.8'=>'es',
    'en-US;q=0,fr;q=0.1'=>'fr','de;q=1.1, pt-PT'=>'pt','FR-ca'=>'fr','en-AU'=>'en','xx, *'=>'fr'] as $header=>$expected) {
    checkLocale(I18n::detect($header)===$expected,'négociation');
}
foreach (['',null,['it'],0,'EN','en_US','../en'] as $bad) checkLocale(!I18n::valid($bad),'code non autorisé');
$keys=[];
foreach (['installation','mail','settings','portal','shared','errors','technical','documents','system','mcp','exports'] as $domain) {
    // Le vocabulaire des rapports est indépendant de la navigation.
    $messages=decode(file_get_contents(dirname(__DIR__).'/app/Locales/'.$domain.'.json'));
    checkLocale(count($messages)>0,$domain);
    foreach ($messages as $key=>$row) {
        checkLocale(is_string($key) && $key!=='' && array_is_list($row) && count($row)===5,$domain.' · structure');
        $id=($domain==='exports'?'export:':'ui:').$key;
        checkLocale(!isset($keys[$id]) || $keys[$id]===$row,$domain.' · conflit · '.$key);
        $keys[$id]=$row;
        foreach ($row as $i=>$text) {
            checkLocale(is_string($text) && trim($text)!=='' && !preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/',$text),
                $domain.' · texte invalide · '.$key);
            checkLocale(markers($key)===markers($text),$domain.' · paramètres · '.$key);
            I18n::use($codes[$i+1]);
            checkLocale(($domain==='exports'?I18n::export($key):I18n::t($key))===$text,$domain.' · résolution · '.$key);
        }
    }
}
checkLocale(count(pageDictionary(true,'login'))===5,'dictionnaires de l’assistant');
foreach ($codes as $code) {
    I18n::use($code);
    checkLocale(I18n::t('Texte hors catalogue')==='Texte hors catalogue','repli');
    $portal=pageDictionary(false,'portal');
    $public=pageDictionary(false,'shared');
    $login=pageDictionary(false,'login');
    if ($code==='fr') {
        checkLocale(!$portal && !$login && !$public,'français sans copie du dictionnaire');
        continue;
    }
    checkLocale(array_keys($portal)===[$code] && array_keys($public)===[$code] && array_keys($login)===[$code],'langue active uniquement');
    checkLocale(isset($portal[$code]['Vue d’ensemble'],$portal[$code]['Langue d’affichage']),'navigation');
    checkLocale(isset($public[$code]['À faire'],$public[$code]['En cours'],$public[$code]['Terminé']),'colonnes');
    checkLocale(!isset($public[$code]['Langue d’affichage']) && !isset($public[$code]['Vue d’ensemble'])
        && !isset($login[$code]['Vue d’ensemble']),'isolation des pages sans session');
}
I18n::use('inconnu');
checkLocale(I18n::code()==='fr','langue de secours');
echo count($keys)." libellés, six langues, paramètres et périmètre des dictionnaires OK\n";
