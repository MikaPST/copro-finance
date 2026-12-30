<?php
declare(strict_types=1);
namespace CoproFinance;

// Exécution autonome sur données fictives. Le transport ne connaît ni socket ni serveur.
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
final class MemoryMail extends \stdClass {
    public static array $sent=[];
    public function __construct(bool $exceptions) {}
    public function isSMTP(): void {}
    public function setFrom(string $email,string $name): void {}
    public function addAddress(string $address): void {$this->address=$address;}
    public function isHTML(bool $html): void {}
    public function getSMTPInstance(): object {return $this;}
    public function send(): bool {
        self::$sent[$this->address][]=['subject'=>$this->Subject,'html'=>$this->Body,'text'=>$this->AltBody];
        return true;
    }
}
ensure(!class_exists(\PHPMailer\PHPMailer\PHPMailer::class,false)
    && class_alias(MemoryMail::class,\PHPMailer\PHPMailer\PHPMailer::class),'Transport fictif obligatoire');

function testMailLanguages(string $root): void {
    $portal='https://portail.example.test';
    $event=['from'=>'1.5.1','to'=>'1.5.2','at'=>'2026-07-14T08:03:00Z'];
    $locales=['fr','en','it','es','de','pt'];
    $catalogue=decode(file_get_contents(dirname(__DIR__).'/app/Locales/mail.json'));
    foreach ($locales as $locale) {
        I18n::use($locale);
        $default=Collaboration::reminder($portal);
        ensure(str_contains($default['text'],"\n".I18n::t('Ma copropriété')."\n")
            && str_contains($default['html'],'<html lang="'.$locale.'">'),'Résidence par défaut · '.$locale);
    }
    $brand=['name'=>'Rappel & {version}','residence'=>'Mise à jour réussie','theme'=>'ocean','logo'=>'','rev'=>1];
    file_put_contents($root.'/branding.json',encode($brand));
    Branding::load($root);
    $token=str_repeat('a',64);
    $url=$portal.'/?action=redeem#';
    $docker=getenv('COPRO_FINANCE_DOCKER');
    $count=count($locales);
    try {
        putenv('COPRO_FINANCE_DOCKER=0');
        foreach ($locales as $index=>$locale) {
            $messages=[
                'smtp'=>MailTemplate::test($locale),
                'reminder'=>Collaboration::reminder($portal,$locale),
                'invite'=>LocalLinks::message($url.'activation='.$token,true,$locale),
                'reset'=>LocalLinks::message($url.'recuperation='.$token,false,$locale),
                'old'=>LocalLinks::addressMessage('12345678',false,$locale),
                'new'=>LocalLinks::addressMessage('87654321',true,$locale),
                'patch'=>UpdateMail::message($portal,'available',$event,$locale),
                'series'=>UpdateMail::message($portal,'available',['to'=>'1.6.0']+$event,$locale),
                'major'=>UpdateMail::message($portal,'available',['to'=>'2.0.0']+$event,$locale),
                'installed'=>UpdateMail::message($portal,'installed',$event,$locale),
            ];
            putenv('COPRO_FINANCE_DOCKER=1');
            $messages['docker']=UpdateMail::message($portal,'available',$event,$locale);
            putenv('COPRO_FINANCE_DOCKER=0');
            $surface='';
            foreach ($messages as $kind=>$parts) {
                ++$count;
                ensure(str_contains($parts['html'],'<html lang="'.$locale.'">')
                    && str_starts_with($parts['subject'],$brand['name'].' · ')
                    && str_contains($parts['html'],'Rappel &amp; {version}')
                    && str_contains($parts['text'],$brand['name']),'Identité ou langue · '.$kind.' · '.$locale);
                ensure(!str_contains(str_replace($brand['name'],'',$parts['text']),'{')
                    && !str_contains($parts['subject'],"\n"),'Paramètre non résolu · '.$kind.' · '.$locale);
                $surface.=$parts['subject']."\n".$parts['text']."\n";
            }
            ensure(str_contains($messages['reminder']['text'],"\n".$brand['residence']."\n")
                && str_contains($messages['invite']['text'],$url.'activation='.$token)
                && str_contains($messages['reset']['html'],$url.'recuperation='.$token)
                && str_contains($messages['old']['text'],'12345678') && str_contains($messages['new']['html'],'87654321')
                && str_contains($messages['docker']['text'],'ghcr.io/mikapst/copro-finance:1.5.2'),
                'Aucune traduction de la résidence, des codes ou des liens · '.$locale);
            $timestamp=match ($locale) {'fr'=>'14/07/2026 à 10h03','de'=>'14.07.2026 um 10:03','en'=>'14 Jul 2026 at 10:03',
                'it'=>'14/07/2026 alle 10:03','es'=>'14/07/2026 a las 10:03','pt'=>'14/07/2026 às 10:03'};
            ensure(str_contains($messages['installed']['text'],$timestamp),'Heure de Paris · '.$locale);
            foreach ($catalogue as $source=>$forms) {
                $expected=$index===0?$source:$forms[$index-1];
                ensure(count($forms)===5 && $expected!=='' && I18n::t($source,$locale)===$expected,'Catalogue incomplet · '.$source);
                if ($source==='Ma copropriété') continue;
                $strings=preg_split('/\{[a-z]+\}/',$expected);
                $pattern=implode('[^\n]+?',array_map(static fn($v)=>preg_quote($v,'~'),$strings));
                ensure(preg_match('~'.$pattern.'~u',$surface)===1,'Texte absent · '.$locale.' · '.$source);
            }
        }
        ensure(str_contains(MailTemplate::test('de" onclick="')['html'],'<html lang="fr">'),'Repli français sans attribut injecté');
        echo "Courriels · $count rendus · six langues, textes, paramètres, dates, codes et liens.\n";
    } finally {putenv($docker===false?'COPRO_FINANCE_DOCKER':'COPRO_FINANCE_DOCKER='.$docker);}
}

function testMailRecipients(string $root): void {
    // La requête courante ne doit pas imposer sa langue à d’autres destinataires.
    I18n::use('es');
    $s=new Store($root,true);
    $s->tx(fn()=>$s->schema());
    new LocalAccounts($s,true);
    $cfg=['portal'=>'https://portail.example.test','auth_mode'=>'local'];
    $primary=Identity::LOCAL_MIN+1;
    $admin=new Identity($primary,['administrator'],'Test',local:true);
    foreach (['main','other','new'] as $i=>$name) {
        $s->run('INSERT INTO accounts.users(id,name,email,role,password_hash,temporary_until) VALUES(?,?,?,?,?,?)',
            [$primary+$i,$name,$name.'@example.test','administrator','indisponible',$i===2?time()+86400:0]);
    }
    Language::install($root,'it',$primary);
    Language::save($s,$admin,['locale'=>'pt']);
    $p=new Portal($s,$admin);
    $settings=['enabled'=>true,'host'=>'smtp.example.test','port'=>587,'security'=>'starttls','username'=>'',
        'fromEmail'=>'test@example.test','fromName'=>'Dossier fictif','rev'=>0];
    $s->tx(fn()=>Smtp::save($p,$settings));
    Smtp::test($p,['rev'=>1,'recipient'=>'test@example.test']+$settings,$cfg);
    $event=['from'=>'1.5.1','to'=>'1.5.2','at'=>'2026-07-14T08:03:00Z'];
    ensure(UpdateMail::send($s,$cfg,'installed',$event)==='sent','Annonce individuelle');
    $links=new LocalLinks($s);
    foreach (['main'=>false,'new'=>true] as $name=>$activation) {
        $address=$name.'@example.test';
        $user=$s->one('SELECT id,email,rev FROM accounts.users WHERE email=?',[$address]);
        $token=$links->issue($user,$activation);
        ensure($links->deliver($s,$cfg,$address,$token,$activation),'Remise simulée');
        if (!$activation) {
            $_COOKIE['__Host-CoproFinance']=bin2hex(random_bytes(32));
            $links->sendAddressCodes($s,$cfg,$user,'changed@example.test');
            unset($_COOKIE['__Host-CoproFinance']);
        }
    }
    foreach (['test'=>['it'],'main'=>['pt','pt','pt'],'changed'=>['pt'],'other'=>['it'],'new'=>['it']] as $name=>$locales) {
        $messages=MemoryMail::$sent[$name.'@example.test']??[];
        ensure(count($messages)===count($locales),'Comptage des messages · '.$name);
        foreach ($messages as $i=>$message) {
            ensure(str_contains($message['html'],'<html lang="'.$locales[$i].'">'),'Langue du destinataire · '.$name);
        }
    }
    ensure(count(MemoryMail::$sent)===5,'Aucun autre destinataire');
    ensure(I18n::code()==='es','La langue active doit rester inchangée');
    echo "Courriels · préférences individuelles, langue commune, comptes provisoires et 7 remises simulées.\n";
}

$root=sys_get_temp_dir().'/mail-locales-'.identifier();
ensure(mkdir($root,0700),'Répertoire temporaire indisponible');
try {
    testMailLanguages($root);
    testMailRecipients($root);
} finally {
    gc_collect_cycles();
    foreach (glob($root.'/.languages/*.json') as $path) unlink($path);
    if (is_dir($root.'/.languages')) rmdir($root.'/.languages');
    foreach (['branding.json','local-access.sqlite','accounts.sqlite','finance.sqlite'] as $name) {
        if (is_file($root.'/'.$name)) unlink($root.'/'.$name);
    }
    rmdir($root);
}
