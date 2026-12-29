<?php
declare(strict_types=1);
// Répertoires isolés. Vérifier les redémarrages et les codes externes des anciennes installations.
if (PHP_SAPI!=='cli') exit(1);
$root=sys_get_temp_dir().'/copro-boot-'.bin2hex(random_bytes(6));
mkdir($root,0700);
mkdir($root.'/storage',0700);
$config=$root.'/local.php';
$key=$root.'/installation.key';
function bootTest(string $arg,bool $success=true): string {
    $cmd=[PHP_BINARY,'docker/prepare.php',$arg];
    $env=[];
    foreach (['SystemRoot','TEMP','TMP','PATH','COPRO_FINANCE_DOCKER','COPRO_FINANCE_CONFIG','COPRO_FINANCE_STORAGE','COPRO_FINANCE_INSTALL_TOKEN_FILE','COPRO_FINANCE_DB_HOST'] as $name) {
        if (getenv($name)!==false) $env[$name]=getenv($name);
    }
    $proc=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),$env);
    if (!$proc) throw new RuntimeException('Processus indisponible');
    $output=stream_get_contents($pipes[1]);
    $error=stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) fclose($pipe);
    if ((proc_close($proc)===0)!==$success || ($success && $error!=='') || ($arg!=='--code' && $output!=='') ||
        (!$success && $output!=='') || preg_match('/[a-f0-9]{64}/',$error)) throw new RuntimeException('Préparation Docker · '.$arg);
    return trim($output);
}
try {
    putenv('COPRO_FINANCE_DOCKER=1');
    putenv('COPRO_FINANCE_CONFIG='.$config);
    putenv('COPRO_FINANCE_STORAGE='.$root.'/storage');
    putenv('COPRO_FINANCE_INSTALL_TOKEN_FILE='.$key);
    putenv('COPRO_FINANCE_DB_HOST=db');
    bootTest('--start',false);
    if (file_exists($key)) throw new RuntimeException('Paramètres SQL incomplets acceptés');
    putenv('COPRO_FINANCE_DB_HOST');
    file_put_contents($root.'/storage/example','test');
    bootTest('--start',false);
    unlink($root.'/storage/example');
    foreach (['.installed','.pending',''] as $suffix) {
        file_put_contents($config.$suffix,'test');
        bootTest('--start');
        bootTest('--code',false);
        if (file_exists($key)) throw new RuntimeException('Code créé sur une installation existante');
        unlink($config.$suffix);
    }
    bootTest('--start');
    $value=bootTest('--code');
    bootTest('--start');
    if (!preg_match('/^[0-9a-f]{64}$/D',$value) || $value!==bootTest('--code') ||
        (PHP_OS_FAMILY!=='Windows' && (fileperms($key)&0777)!==0600)) throw new RuntimeException('Code non conservé');
    file_put_contents($config,'test');
    bootTest('--code',false);
    unlink($config);
    unlink($key);
    putenv('COPRO_FINANCE_INSTALL_TOKEN_FILE='.$root.'/external');
    bootTest('--start');
    bootTest('--code',false);
    file_put_contents($root.'/external',$value);
    bootTest('--start');
    if (bootTest('--code')!==$value || file_exists($key)) throw new RuntimeException('Code externe modifié');
    echo "Docker · premier démarrage, code privé stable, installation terminée, secrets externes et reprise contrôlés.\n";
} finally {
    foreach (['storage/example','installation.key','local.php','local.php.installed','local.php.pending','external'] as $f) {
        if (is_file($root.'/'.$f)) unlink($root.'/'.$f);
    }
    rmdir($root.'/storage');
    rmdir($root);
}
