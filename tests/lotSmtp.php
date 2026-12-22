<?php
namespace CoproFinance;

$smtpRoot=$root.'/smtp';
mkdir($smtpRoot,0700);
$smtpStore=new Store($smtpRoot,true);
$smtpStore->tx(fn()=>$smtpStore->schema());
$smtpAdmin=new Portal($smtpStore,new Identity(Identity::LOCAL_MIN+1,['administrator'],'Admin Test',local:true));
$smtpEditor=new Portal($smtpStore,new Identity(2,['copro_finance_conseil_syndical']));
$smtpForm=['enabled'=>true,'host'=>'smtp.example.test','port'=>587,'security'=>'starttls',
    'username'=>'smoke@example.test','fromEmail'=>'smoke@example.test','fromName'=>'Dossier fictif',
    'password'=>'Secret SMTP de test','rev'=>0];
rejects(403,fn()=>Smtp::save($smtpEditor,$smtpForm),'SMTP réservé à l’administrateur');
$configured=$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$smtpForm));
$stored=$smtpStore->one('SELECT secret,config FROM smtp_settings');
ok($configured['hasPassword'] && !isset($configured['password']) && !isset($configured['secret']) &&
    $stored['secret']!==$smtpForm['password'] && !str_contains($stored['config'],$smtpForm['password']),
    'mot de passe SMTP chiffré et masqué');
rejects(409,fn()=>$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$smtpForm)),'concurrence des paramètres SMTP');
$mailer=new class extends \stdClass {
    public function isSMTP(): void {$this->transport='smtp';}
    public function setFrom(string $email,string $name): void {$this->sender=[$email,$name];}
};
ok(Smtp::configure($smtpStore,false,static fn(callable $configure)=>$configure($mailer))
    && $mailer->transport==='smtp' && $mailer->Host===$smtpForm['host'] && $mailer->Port===587
    && $mailer->SMTPSecure==='tls' && $mailer->SMTPAuth
    && $mailer->Password===$smtpForm['password'] && $mailer->sender===[$smtpForm['fromEmail'],$smtpForm['fromName']],
    'réglages appliqués au transport des rappels simulés');
$disabled=array_replace($smtpForm,['enabled'=>false,'password'=>'','removePassword'=>true,'rev'=>1]);
$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$disabled));
ok(!Smtp::settings($smtpStore)['hasPassword'] && !Smtp::configure($smtpStore,true,static fn()=>throw new \RuntimeException('Activation inattendue')),
    'effacement du mot de passe et désactivation des courriels');
