<?php
declare(strict_types=1);
namespace CoproFinance;
// Aucun appel SMTP. PHPMailer assemble les messages en mémoire.
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
Smtp::loadMailer([]);
$tmp=sys_get_temp_dir().'/mail-'.identifier();
mkdir($tmp,0700);
try {
    $canvas=imagecreatetruecolor(120,120);
    imagealphablending($canvas,false);
    imagesavealpha($canvas,true);
    imagefill($canvas,0,0,imagecolorallocatealpha($canvas,0,0,0,127));
    $gold=imagecolorallocate($canvas,245,189,110);
    $paper=imagecolorallocate($canvas,241,255,247);
    $green=imagecolorallocate($canvas,20,87,75);
    imagefilledellipse($canvas,27,32,31,31,$gold);
    imagefilledpolygon($canvas,[46,100,46,22,78,9,108,25,108,100],$paper);
    imagefilledpolygon($canvas,[12,100,12,65,58,47,83,60,83,100],$gold);
    foreach ([27,44,61] as $x) foreach ([71,87] as $y) imagefilledrectangle($canvas,$x,$y,$x+8,$y+7,$green);
    foreach ([63,77,91] as $x) imagefilledrectangle($canvas,$x,30,$x+6,42,$green);
    imagefilledrectangle($canvas,5,103,114,108,$paper);
    ob_start();
    imagepng($canvas);
    $logo='data:image/png;base64,'.base64_encode(ob_get_clean());
    $event=['from'=>'1.5.5','to'=>'1.5.6','at'=>'2026-12-27T13:15:00Z'];
    $portal='https://portail.example.test';
    foreach (['foret','ocean','lavande','terracotta','ardoise'] as $palette) {
        foreach (['',$logo] as $image) {
            file_put_contents($tmp.'/branding.json',encode(['name'=>'Horizon Finance','residence'=>'Les Jardins','theme'=>$palette,'logo'=>$image,'rev'=>1]));
            Branding::load($tmp);
            $expected=$image?base64_decode(explode(',',Branding::squareLogo(120))[1]):file_get_contents(dirname(__DIR__).'/public/assets/brand/copro.png');
            $messages=['installed'=>UpdateMail::message($portal,'installed',$event),'available'=>UpdateMail::message($portal,'available',$event),
                'smtp'=>MailTemplate::test(),'reminder'=>Collaboration::reminder($portal)];
            foreach (['invitation','password'] as $kind) {
                $messages[$kind]=MailTemplate::render('Accès au portail','Les Jardins','Compte personnel','Message fictif','Essai',illustration:$kind);
            }
            foreach ($messages as $type=>$message) {
                $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->setFrom('portail@example.test','Horizon Finance');
                $mail->addAddress('admin@example.test');
                Smtp::message($mail,$message);
                $art=in_array($type,['installed','available'],true)?'maintenance':$type;
                $imgs=[];
                foreach ($mail->getAttachments() as $asset) $imgs[$asset[7]]=$asset[0];
                ensure(($imgs['copro-logo']??null)===$expected && count($imgs)===2 && !empty($imgs['copro-'.$art]),'Images absentes · '.$type);
                ensure(substr_count($mail->Body,'src="cid:')===2 && !preg_match('~(?:src="(?!cid:)|<script|url\()~i',$mail->Body)
                    && str_contains($mail->Body,'cid:copro-'.$art) && !str_contains($mail->AltBody,'cid:')
                    && $mail->AltBody===$message['text'] && $mail->preSend(),'Mise en forme du message');
                $mime=$mail->getSentMIMEMessage();
                ensure(substr_count($mime,'Content-ID: <copro-')===2 && substr_count($mime,'Content-Disposition: inline')===2
                    && !str_contains($mime,'Content-Disposition: attachment'),'Images MIME intégrées');
                if (($argv[1]??null)==='--preview' && $image && $palette==='foret') {
                    $html=$mail->Body;
                    foreach ($imgs as $cid=>$bytes) $html=str_replace('cid:'.$cid,'data:image/png;base64,'.base64_encode($bytes),$html);
                    $out=fopen($type.'.html','xb');
                    fwrite($out,$html);
                    fclose($out);
                }
            }
        }
    }
    echo "E-mails · 60 rendus MIME, 5 palettes, 6 messages, logo personnalisé ou fourni et deux images intégrées.\n";
} finally {
    if (is_file($tmp.'/branding.json')) unlink($tmp.'/branding.json');
    rmdir($tmp);
}
