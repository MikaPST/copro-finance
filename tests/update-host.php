<?php
declare(strict_types=1);
namespace CoproFinance;

// auto_prepend_file réservé au test isolé. GitHub et la boîte aux lettres restent sur disque.
$testRoot=realpath(getenv('TEST_UPDATE_SITE')?:'');
if (!in_array(PHP_SAPI,['cli','cli-server'],true) || !$testRoot
    || dirname($testRoot)!==realpath(sys_get_temp_dir())
    || !preg_match('/^cf-updates-[A-Za-z0-9_-]+$/D',basename($testRoot))) exit(1);
if (PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    $mode=$argv[1]??'';
    $storage=$testRoot.'/cf-contacts-test';
    $configPath=$storage.'/config.php';
    if (!in_array($mode,['web','worker','verify'],true) || is_link($storage) || is_link($configPath)
        || !is_file($configPath) || realpath($configPath)!==realpath(getenv('COPRO_FINANCE_CONFIG')?:'')) exit(1);
    if ($mode==='verify') {
        require $testRoot.'/site/app/bootstrap.php';
        $s=new Store($storage);
        $job=decode(file_get_contents($storage.'/portal-updates.json'))['job'];
        ensure($job['status']==='installed' && $job['to']===Updates::current(),'Version installée incohérente.');
        $restored=Backups::restore($s,$job['backup']);
        $copy=new Store($storage.'/'.$restored['directory']);
        ensure($copy->year('2040-2041')['title']==='Résidence fictive' && !$copy->one('SELECT 1 FROM smtp_settings')
            && !file_exists($copy->root.'/accounts.sqlite'),'Restauration de la sauvegarde incomplète.');
        exit;
    }
    $from=require dirname(__DIR__).'/app/version.php';
    [$major,$minor,$patch]=explode('.',$from);
    $to="$major.$minor.".((int)$patch+1);
    $zip=new \ZipArchive();
    $old=dirname(__DIR__)."/dist/Copro-Finance-$from.zip";
    if (file_exists("$testRoot/site") || $zip->open($old)!==true || !$zip->extractTo("$testRoot/site")) exit(1);
    $zip->close();
    if (!copy($old,"$testRoot/$from.zip") || !copy($old,"$testRoot/$to.zip")
        || $zip->open("$testRoot/$to.zip")!==true) exit(1);
    $zip->addFromString('app/version.php',"<?php\ndeclare(strict_types=1);\nreturn '$to';\n");
    $zip->addFromString('public/assets/new/test.js',"// fichier de recette\n");
    if (!$zip->close()) exit(1);
    file_put_contents("$testRoot/versions.json",json_encode([$from,$to]));
    if ($mode==='web') {
        require $testRoot.'/site/app/bootstrap.php';
        $cfg=require $configPath;
        ensure(realpath($cfg['storage'])===realpath($storage),'Stockage de test attendu.');
        $s=new Store($storage);
        $accounts=new LocalAccounts($s);
        $admin=LocalAccounts::identity($accounts->user($s->one("SELECT id FROM accounts.users WHERE role='administrator'")['id']));
        $s->tx(fn()=>Smtp::save(new Portal($s,$admin),[
            'enabled'=>true,'host'=>'smtp.example.test','port'=>587,'security'=>'starttls','username'=>'',
            'fromEmail'=>'portail@example.test','fromName'=>'Résidence fictive','rev'=>0,
        ]));
        // Ce substitut de PHPMailer ne sait qu'ajouter des lignes dans le dossier privé de la recette.
        $loader=<<<'PHP'
            <?php
            namespace PHPMailer\PHPMailer;
            final class PHPMailer extends \stdClass {
                private bool $smtp=false,$html=false;
                private array $recipients=[];
                public function __construct(bool $exceptions=false) {}
                public function isSMTP(): void {$this->smtp=true;}
                public function isHTML(bool $html=true): void {$this->html=$html;}
                public function setFrom(string $email,string $name=''): bool {$this->From=$email;return true;}
                public function addAddress(string $address,string $name=''): bool {$this->recipients[]=$address;return true;}
                public function addCC(string $address,string $name=''): bool {return $this->addAddress($address);}
                public function addBCC(string $address,string $name=''): bool {return $this->addAddress($address);}
                public function send(): bool {
                    $mail=['smtp'=>$this->smtp,'host'=>$this->Host,'from'=>$this->From,'recipients'=>$this->recipients,
                        'subject'=>$this->Subject,'html'=>$this->html,'body'=>$this->Body,'alt'=>$this->AltBody,
                        'charset'=>$this->CharSet];
                    return file_put_contents(__DIR__.'/outbox.jsonl',json_encode($mail,JSON_THROW_ON_ERROR)."\n",FILE_APPEND|LOCK_EX)!==false;
                }
            }
            PHP;
        $cfg['mailer_autoload']=$testRoot.'/mailer.php';
        ensure(file_put_contents($cfg['mailer_autoload'],$loader)===strlen($loader)
            && file_put_contents($configPath,'<?php return '.var_export($cfg,true).';')!==false,'Messagerie de test indisponible.');
    }
    exit;
}

function curl_init(string $url): object {return (object)['url'=>$url];}
function curl_setopt(object $ch,int $key,mixed $value): bool {return true;}
function curl_setopt_array(object $ch,array $options): bool {$ch->options=$options;return true;}
function curl_getinfo(object $ch,int $key): int|string {return $key===CURLINFO_RESPONSE_CODE?200:'';}
function curl_exec(object $ch): bool {
    $dir=getenv('TEST_UPDATE_SITE');
    [$from,$to]=json_decode(file_get_contents("$dir/versions.json"),true);
    $api='https://api.github.com/repos/MikaPST/copro-finance/releases/';
    $repo='https://github.com/MikaPST/copro-finance/releases/download/';
    file_put_contents("$dir/network.log","appel\n",FILE_APPEND);
    foreach ([$from,$to] as $v) {
        $name="Copro-Finance-$v.zip";
        $url=$repo."v$v/$name";
        $path="$dir/$v.zip";
        if ($ch->url===$api.($v===$from?"tags/v$from":'latest')) {
            $body=json_encode(['tag_name'=>"v$v",'draft'=>false,'prerelease'=>false,'assets'=>[[
                'name'=>$name,'size'=>filesize($path),'browser_download_url'=>$url,
                'state'=>'uploaded','digest'=>'sha256:'.hash_file('sha256',$path),
            ]]]);
        } elseif ($ch->url===$url) $body=file_get_contents($path);
        else continue;
        return ($ch->options[CURLOPT_WRITEFUNCTION])($ch,$body)===strlen($body);
    }
    throw new \LogicException('Requête imprévue dans la recette.');
}
