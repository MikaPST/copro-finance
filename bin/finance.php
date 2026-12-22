<?php
declare(strict_types=1);
namespace CoproFinance;
if (PHP_SAPI!=='cli') exit(1);
ini_set('display_errors','0');
require dirname(__DIR__).'/app/bootstrap.php';
try {
    $cfg=configuration();
    $cmd=$argv[1]??'help';
    $root=$cfg['storage'];
    $lock=fopen($root.'/.maintenance.lock','c');
    ensure($lock && flock($lock,LOCK_EX|LOCK_NB),'Maintenance déjà en cours',409);
    $s=new Store($root,$cmd==='init',database:$cfg['database']??null);
    $result=match ($cmd) {
        'init'=> initializeStore($s),
        'local-admin','local-recover'=>provisionLocal($s,$cfg,$cmd,$argv),
        'revoke-access'=>Access::revoke($s,$argv),
        'migrate'=>match ($argv[2]??'--dry-run') {
            '--dry-run'=>Migration::run($s,true),
            '--apply'=>Migration::run($s,false),
            default=>throw new Problem(400,'Utiliser --dry-run ou --apply')
        },
        'check'=>['php'=>PHP_VERSION]+($s->isMaria()?MariaSnapshot::check($s):
            ['sqlite'=>$s->version(),'integrity'=>$s->db->query('PRAGMA integrity_check')->fetchColumn(),'foreignKeys'=>count($s->all('PRAGMA foreign_key_check'))]),
        'notify'=> reminders($s,$cfg),
        'backup'=>Backups::create($s,$cfg['backup_public_key']??null),
        'export-exercices'=>Backups::create($s,$cfg['backup_public_key']??null,array_slice($argv,2)),
        'import-exercices'=>importExercises($s,$argv),
        'restore'=>Backups::restore($s,$argv[2]??''),
        'purge'=>Backups::purge($s),
        'documents'=>$s->all('SELECT exercise,document,id AS version,sha256,size FROM files ORDER BY exercise,document,changed'),
        default=>throw new Problem(400,'Commande inconnue')
    };
    echo encode($result),PHP_EOL;
} catch (\Throwable $e) {
    if (isset($s)) {
        try {$s->audit('',null,'maintenance','',null,'échec');} catch (\Throwable) {}
    }
    fwrite(STDERR,$e instanceof Problem?$e->getMessage().PHP_EOL:"Erreur technique. Vérifier la configuration et les extensions.\n");
    exit(1);
}
function initializeStore(Store $s): array {
    if (!$s->isMaria()) $s->tx(fn()=>$s->schema());
    elseif (!$s->hasTable('schema_migrations')) $s->installSchema();
    else $s->schema();
    return ['schema'=>'prêt'];
}
function provisionLocal(Store $s,array $cfg,string $cmd,array $args): array {
    ensure(Access::mode($cfg)==='local','Choisissez d’abord le mode local dans la configuration privée.',403);
    $initial=$cmd==='local-admin';
    ensure(count($args)===($initial?4:3),$initial?'Indiquez l’adresse et le nom du premier administrateur.':'Indiquez son adresse e-mail.');
    $accounts=new LocalAccounts($s,$initial);
    return $accounts->provision($args[2],$initial?$args[3]:null)+['validHours'=>24];
}
function reminders(Store $s,array $cfg): array {
    $oidc=Access::mode($cfg)==='wordpress_oidc';
    if ($oidc) {
        $candidates=$s->all('SELECT id FROM oidc_accounts WHERE issuer=? AND last_role IN (?,?)',
            [OidcClient::settings($cfg['oidc']??[])['issuer'],'administrator',Identity::COUNCIL_ROLE]);
        $emails=array_fill_keys(array_map('intval',array_column($candidates,'id')),null);
    } else $emails=array_column((new LocalAccounts($s))->recipients(),'email','id');
    $configure=null;
    $cfg['mail']=Smtp::configure($s,false,static function(callable $setup) use (&$configure) {$configure=$setup;});
    if ($cfg['mail']) {
        $autoload=$cfg['mailer_autoload']??'';
        ensure(is_string($autoload) && is_file($autoload),'Configurez PHPMailer pour les rappels SMTP.',503);
        require_once $autoload;
        ensure(class_exists(\PHPMailer\PHPMailer\PHPMailer::class),'PHPMailer indisponible',503);
    }
    return Collaboration::cron($s,$cfg,static fn()=>array_keys($emails),static function($id) use ($emails,$configure,$cfg,$s,$oidc) {
        try {$email=$oidc?OidcAuth::membership($s,$cfg,$id,'reminder')['email']:$emails[$id];}
        catch (Problem $e) {
            if ($e->getCode()===403) return null;
            throw $e;
        }
        $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
        $configure($mail);
        $mail->CharSet='UTF-8';
        $mail->addAddress($email);
        $reminder=Collaboration::reminder();
        $mail->Subject=$reminder['subject'];
        $mail->Body=$reminder['body'].' '.$cfg['portal'].'/';
        return $mail->send();
    });
}
function importExercises(Store $s,array $args): array {
    ensure(count($args)===3 || (count($args)===5 && $args[3]==='--confirmer' &&
        preg_match('/^[0-9a-f]{64}$/D',$args[4])===1),
        'Indiquer l’archive, puis éventuellement --confirmer et l’empreinte de l’aperçu');
    ensure(is_file($args[2]) && !is_link($args[2]),'Archive chiffrée indisponible',404);
    $key=Backups::credential($args[2],rtrim(fgets(STDIN,2048)?:'',"\r\n"));
    try {return ExerciseTransfer::import($s,$args[2],$key,$args[4]??null);}
    finally {sodium_memzero($key);}
}
