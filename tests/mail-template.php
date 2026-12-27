<?php
declare(strict_types=1);
namespace CoproFinance;
// Aucun appel SMTP. PHPMailer assemble les messages en mémoire.
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
define('ABSPATH',__DIR__.'/fictif/');
$plugin=dirname(__DIR__).'/'.ConnectPlugin::DIR;
require_once $plugin.'includes/Link.php';
require_once $plugin.'includes/AdminNotice.php';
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
    $event=['from'=>'1.5.6','to'=>'1.5.7','at'=>'2026-12-27T13:15:00Z'];
    $portal='https://portail.example.test';
    $css=strtolower(file_get_contents(dirname(__DIR__).'/public/assets/branding.css'));
    $drawings=[];
    foreach (['foret','ocean','lavande','terracotta','ardoise'] as $palette) {
        $header=null;
        foreach (['',$logo] as $image) {
            file_put_contents($tmp.'/branding.json',encode(['name'=>'Horizon Finance','residence'=>'Les Jardins','theme'=>$palette,'logo'=>$image,'rev'=>1]));
            Branding::load($tmp);
            $expected=$image?base64_decode(explode(',',Branding::squareLogo(120))[1]):file_get_contents(dirname(__DIR__).'/public/assets/brand/copro.png');
            $brand=Branding::current();
            $colors=array_map('strtolower',Connect\Palette::colors($palette));
            ensure(str_contains($css,'[data-palette="'.$palette.'"]){--brand-deep:'.$colors['primary'].';--brand-tone:'
                .$colors['secondary'].';--brand-light:'.$colors['accent'].'}'),'Palette du portail · '.$palette);
            $messages=['installed'=>UpdateMail::message($portal,'installed',$event),'available'=>UpdateMail::message($portal,'available',$event),
                'smtp'=>MailTemplate::test(),'reminder'=>Collaboration::reminder($portal),
                'invitation'=>LocalLinks::message($portal.'/?action=redeem#activation='.str_repeat('0',64),true),
                'password'=>LocalLinks::message($portal.'/?action=redeem#recuperation='.str_repeat('0',64),false),
                'access'=>Connect\AdminNotice::message($brand['name'],$brand['theme'],42,$portal)];
            foreach ($messages as $type=>$message) {
                $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->setFrom('portail@example.test','Horizon Finance');
                $mail->addAddress('admin@example.test');
                $assetDir=dirname(__DIR__).'/public/assets/brand/';
                if ($type==='access') {
                    $assetDir=$plugin.'images/';
                    $mail->isHTML();
                    $mail->CharSet='UTF-8';
                    $mail->Subject=$message['subject'];
                    $mail->AltBody=$message['text'];
                    $mail->Body=Connect\MailLayout::embed($mail,$message,$image?$expected:file_get_contents($assetDir.'copro.png'),$assetDir);
                } else Smtp::message($mail,$message);
                $art=in_array($type,['installed','available'],true)?'maintenance':$type;
                $imgs=[];
                foreach ($mail->getAttachments() as $asset) $imgs[$asset[7]]=$asset[0];
                ensure(($imgs['copro-logo']??null)===$expected && count($imgs)===2 && !empty($imgs['copro-'.$art]),'Images absentes · '.$type);
                $drawing=$imgs['copro-'.$art];
                ensure($drawing===file_get_contents($assetDir.'mail-'.$art.($palette==='foret'?'':'-'.$palette).'.png'),'Illustration du thème');
                $drawings[$art][$palette]=hash('sha256',$drawing);
                $shell=explode('<div style="font-size:13px;line-height:20px;color:#ffffff">',strstr($mail->Body,'<body '),2);
                $header??=$shell[0];
                ensure(count($shell)===2 && $header===$shell[0] && str_contains($header,Connect\Palette::wordmark('Horizon Finance',$palette))
                    && str_contains($header,'bgcolor="'.$brand['primary'].'"') && str_contains($header,$brand['secondary'])
                    && str_contains($header,'color:'.$brand['accent'].'">Finance</span>'),'Entête et couleurs communs · '.$type);
                ensure($type==='smtp' || (substr_count($mail->Body,'href=')===1 && str_contains($mail->Body,'align="center" style="padding:22px')
                    && str_contains($mail->Body,'bgcolor="'.$brand['secondary'].'" style="border-radius:9px;text-align:center;mso-padding-alt:')),
                    'Bouton centré dans la couleur du thème · '.$type);
                ensure(substr_count($mail->Body,'src="cid:')===2 && !preg_match('~(?:src="(?!cid:)|<script|url\()~i',$mail->Body)
                    && str_contains($mail->Body,'cid:copro-'.$art) && !str_contains($mail->AltBody,'cid:')
                    && $mail->AltBody===$message['text'] && $mail->preSend(),'Mise en forme du message');
                $mime=$mail->getSentMIMEMessage();
                ensure(substr_count($mime,'Content-ID: <copro-')===2 && substr_count($mime,'Content-Disposition: inline')===2
                    && !str_contains($mime,'Content-Disposition: attachment'),'Images MIME intégrées');
                if (($argv[1]??null)==='--preview' && $image) {
                    $html=$mail->Body;
                    foreach ($imgs as $cid=>$bytes) $html=str_replace('cid:'.$cid,'data:image/png;base64,'.base64_encode($bytes),$html);
                    $out=fopen($type.($palette==='foret'?'':'-'.$palette).'.html','xb');
                    fwrite($out,$html);
                    fclose($out);
                }
            }
        }
    }
    foreach ($drawings as $art=>$variants) ensure(count(array_unique($variants))===5,'Illustrations distinctes · '.$art);
    echo "E-mails · 70 rendus MIME, 5 palettes, 7 messages, logo personnalisé ou fourni et deux images intégrées.\n";
} finally {
    if (is_file($tmp.'/branding.json')) unlink($tmp.'/branding.json');
    rmdir($tmp);
}
