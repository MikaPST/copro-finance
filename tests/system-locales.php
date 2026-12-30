<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('zend.exception_ignore_args','1');
require_once dirname(__DIR__).'/app/bootstrap.php';

// Toujours une configuration privée neuve. La synchronisation est refusée avant le réseau.
(static function(): void {
    $assert=static function(bool $ok,string $why): void {
        if (!$ok) throw new \RuntimeException('Langue CLI · '.$why);
    };
    $catalogue=decode(file_get_contents(dirname(__DIR__).'/app/Locales/system.json'));
    foreach ($catalogue as $source=>$entries) {
        $assert(count($entries)===5 && array_is_list($entries),'catalogue');
        $tokens=static function(string $value): array {
            preg_match_all('/\{[a-z]+\}|--[a-z-]+|CONFIRMER|REPRENDRE|php bin\/[\w-]+\.php/',$value,$matches);
            sort($matches[0]);
            return $matches[0];
        };
        foreach (['en','it','es','de','pt'] as $i=>$code) {
            $value=I18n::t($source,$code);
            $assert($value!=='' && $value===$entries[$i] && $tokens($value)===$tokens($source),$source.' · '.$code);
        }
    }

    $tmp=sys_get_temp_dir().'/cf-system-'.identifier();
    $assert(mkdir($tmp,0700),'création temporaire');
    $dir=$tmp.'/storage';
    $env=['COPRO_FINANCE_CONFIG'=>$tmp.'/local.php','COPRO_FINANCE_STORAGE'=>$dir];
    foreach (['SystemRoot','PATH','TEMP','TMP','TMPDIR'] as $name) {
        if (getenv($name)!==false) $env[$name]=getenv($name);
    }
    $php=[PHP_BINARY];
    if (PHP_OS_FAMILY==='Windows' && php_ini_loaded_file()) {
        // Le sous-processus n’hérite pas du PHPRC temporaire de la recette.
        array_push($php,'-c',php_ini_loaded_file());
    } elseif (PHP_OS_FAMILY==='Windows') {
        // PHP portable de recette sans php.ini.
        array_push($php,'-n','-d','extension_dir='.ini_get('extension_dir'));
        foreach (['pdo_sqlite','mbstring','sodium','openssl'] as $ext) array_push($php,'-d','extension='.$ext);
    }
    $run=static function(string $script,array $args,?string $locale=null,int $want=1,string $input='') use ($php,$assert,$env): array {
        if ($locale!==null) $env['COPRO_FINANCE_LANG']=$locale;
        $cmd=[...$php,'bin/'.$script.'.php',...$args];
        $proc=proc_open($cmd,[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__),$env);
        $assert(is_resource($proc),'lancement · '.$script);
        fwrite($pipes[0],$input);
        fclose($pipes[0]);
        $out=trim(stream_get_contents($pipes[1]));
        $err=trim(stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $assert(proc_close($proc)===$want && ($want || $err===''),'code retour · '.$script);
        return [$out,$err];
    };
    try {
        [$output]=$run('install',['prepare'],'es',0);
        $lines=preg_split('/\R/',$output);
        $assert(count($lines)===3 && $lines[0]===I18n::t('Code privé pour la première installation','es')
            && preg_match('/^[a-f0-9]{48}$/D',$lines[1])===1
            && $lines[2]===I18n::t('Ouvrez le portail. Gardez ce code confidentiel jusqu’à la fin de l’installation.','es'),'préparation');
        $assert($run('install',[])[1]==='Utilisation : php bin/install.php prepare','français sans configuration');
        $config=['auth_mode'=>'local','storage'=>$dir,'portal'=>'https://portail.example.test'];
        file_put_contents($tmp.'/local.php','<?php return '.var_export($config,true).';');
        $store=new Store($dir,true);
        $store->installSchema();
        $id=LocalAccounts::installAdmin($store,'admin@example.test','Admin local',identifier());
        Language::install($dir,'it',$id);
        unset($store);
        $assert($run('finance',['inconnu'])[1]===I18n::t('Commande inconnue','it'),'langue du portail');
        $assert($run('finance',['inconnu'],'xx')[1]===I18n::t('Commande inconnue','it'),'langue non reconnue');
        $assert($run('copy-v3',[])[1]===I18n::t('Utiliser --inspect ou --copy suivi du chemin de la copie d’origine','it'),'copie');
        $assert($run('wordpress',['sync'])[1]===I18n::t('Portail WordPress requis.','it'),'synchronisation refusée');
        $assert($run('wordpress',['prepare'])[1]===I18n::t('Ce portail utilise des comptes locaux.','it'),'réparation refusée');
        $assert($run('annual-import',[],'de')[1]===I18n::t('Lot JSON indisponible ou supérieur à 8 Mio','de'),'import');
        $assert($run('decrypt',[],'pt')[1]===I18n::t('Échec du déchiffrement ou de la vérification de l’archive.','pt'),'déchiffrement');
        $assert($run('update',['--invalide'],'en')[1]===I18n::t('Utilisez --scheduled, --check, --apply ou --worker.','en'),'mise à jour sans requête');
        $expected=decode($run('finance',['check'],'fr',0)[0]);
        foreach (array_keys(I18n::names()) as $code) {
            $assert(decode($run('finance',['check'],$code,0)[0])===$expected,'JSON invariant · '.$code);
            [$out,$err]=$run('owner',['language',(string)$id],$code,1,"NON\n");
            $assert(str_contains($out,'CONFIRMER '.$id) && !str_contains($out,'{id}') &&
                $err===I18n::t('Confirmation annulée.',$code),'confirmation explicite · '.$code);
        }
        echo "Commandes · 8 scripts, 6 langues, choix du portail, confirmations et JSON invariants OK\n";
    } finally {
        unset($store);
        $items=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tmp,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        unset($items);
        rmdir($tmp);
    }
})();
