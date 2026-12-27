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
rejects(403,fn()=>Smtp::test($smtpEditor,$smtpForm,[]),'Essai SMTP réservé à l’administrateur');
foreach (['','a@example.test,b@example.test',"a@example.test\r\nBcc: b@example.test"] as $bad) {
    rejects(422,fn()=>Smtp::test($smtpAdmin,$smtpForm+['recipient'=>$bad],[]),'Adresse de test invalide');
}
rejects(422,fn()=>Smtp::test($smtpAdmin,$smtpForm+['recipient'=>'a@example.test','subject'=>'autre'],[]),'Corps et sujet fixes');
ok(!is_file($smtpRoot.'/.smtp.key') && Smtp::settings($smtpStore)['rev']===0,'Pas de secret créé par les essais');
$configured=$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$smtpForm));
$stored=$smtpStore->one('SELECT secret,config FROM smtp_settings');
ok($configured['hasPassword'] && !isset($configured['password']) && !isset($configured['secret']) &&
    $stored['secret']!==$smtpForm['password'] && !str_contains($stored['config'],$smtpForm['password']),
    'mot de passe SMTP chiffré et masqué');
rejects(409,fn()=>$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$smtpForm)),'concurrence des paramètres SMTP');
$smtpTest=array_replace($smtpForm,['recipient'=>'test@example.test','password'=>'']);
rejects(409,fn()=>Smtp::test($smtpAdmin,$smtpTest,[]),'Essai interdit sur une révision périmée');
$smtpTest['rev']=1;
foreach (['host','username'] as $field) {
    $changed=array_replace($smtpTest,[$field=>'autre.example.test']);
    rejects(422,fn()=>Smtp::test($smtpAdmin,$changed,[]),'Ne jamais rediriger le secret enregistré');
    unset($changed['recipient']);
    rejects(422,fn()=>$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$changed)),'Pas de redirection par enregistrement intermédiaire');
}
rejects(422,fn()=>$smtpStore->tx(fn()=>Smtp::save($smtpAdmin,$smtpTest)),'Adresse de test interdite dans les réglages');
ok(UpdateMail::readiness($smtpStore,[])==='ready','PHPMailer intégré disponible sans configuration');
ok(UpdateMail::readiness($smtpStore,['mailer_autoload'=>$smtpRoot.'/absent.php'])==='missing','Pas de substitution du chargeur privé invalide');
for ($i=0;$i<3;$i++) $smtpStore->audit('',$smtpAdmin->user,'smtp.test','messagerie',null,'demandé');
rejects(429,fn()=>Smtp::test($smtpAdmin,$smtpTest,[]),'Limite d’essais SMTP');
ok(Smtp::settings($smtpStore)['rev']===1,'Essais sans incidence sur la révision');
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

// Identité fictive, relue depuis le stockage comme dans une requête ou la tâche de rappels.
$mailBrand=['name'=>'Jardins & Lumière','residence'=>'Résidence témoin','rev'=>1,'logo'=>''];
$mailEvent=['from'=>'1.5.1','to'=>'1.5.2','at'=>'2026-07-14T08:03:00Z'];
foreach (['foret','ocean','lavande','terracotta','ardoise'] as $palette) {
    file_put_contents($smtpRoot.'/branding.json',encode($mailBrand+['theme'=>$palette]));
    Branding::load($smtpRoot);
    $colors=Branding::current();
    $messages=[
        'Test SMTP'=>MailTemplate::test(),
        'Rappel'=>Collaboration::reminder('https://portail.example.test'),
        'Version disponible'=>UpdateMail::message('https://portail.example.test','available',$mailEvent),
        'Installation'=>UpdateMail::message('https://portail.example.test','installed',$mailEvent),
    ];
    foreach ($messages as $kind=>$parts) {
        ok(str_starts_with($parts['subject'],$mailBrand['name'].' · ')
            && str_contains($parts['text'],$mailBrand['name']) && str_contains($parts['html'],'Jardins &amp; Lumière')
            && !str_contains(implode(' ',$parts),'Copro Finance') && !str_contains($parts['html'],'src=')
            && str_contains($parts['html'],$colors['primary']) && str_contains($parts['html'],$colors['secondary'])
            && str_contains($parts['html'],$colors['accent'])
            && substr_count($parts['html'],'href=')===($kind==='Test SMTP'?0:1),
            "Nom, couleurs et liens du message · $palette · $kind");
    }
}
rejects(422,fn()=>Collaboration::reminder('javascript:alert(1)'),'Pas de lien de rappel externe au format inattendu');
file_put_contents($smtpRoot.'/branding.json',encode(['name'=>"Nom\r\nBcc: autre@example.test"]+$mailBrand+['theme'=>'ocean']));
Branding::load($smtpRoot);
ok(MailTemplate::test()['subject']==='Copro Finance · Test SMTP','Nom par défaut si une identité invalide tente d’ajouter un en-tête');
Branding::load($root);
