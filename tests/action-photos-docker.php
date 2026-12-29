<?php
declare(strict_types=1);
namespace CoproFinance;

// Sans variable, utiliser uniquement une base SQLite neuve. En CI, vérifier les deux jeux
// fictifs précédents avant toute écriture et annuler la transaction, même en cas de succès.
if (PHP_SAPI!=='cli') exit(1);
$driver=getenv('TEST_COPRO_PHOTOS');
require ($driver===false?dirname(__DIR__):getcwd()).'/app/bootstrap.php';
if ($driver!==false) {
    ensure(__FILE__==='Standard input code' && getenv('COPRO_FINANCE_DOCKER')==='1'
        && in_array($driver,['sqlite','mariadb'],true),'Entrée standard du conteneur de recette attendue.');
    $cfg=configuration();
    ensure($cfg['portal']==='http://127.0.0.1:8589' && $cfg['auth_mode']==='local'
        && $cfg['storage']===realpath(Environment::get('STORAGE')) && $cfg['database']['driver']===$driver,
        'Installation de test Docker attendue.');
    $s=new Store($cfg['storage'],database:$cfg['database']);
    new LocalAccounts($s);
    ensure(array_column($s->all('SELECT email FROM accounts.users'),'email')===['admin@example.test']
        && array_column($s->all('SELECT id FROM exercises ORDER BY id'),'id')===['2040-2041','2050-2051']
        && (int)$s->one("SELECT COUNT(*) AS n FROM oidc_accounts WHERE issuer='https://login.example.test'")['n']===65
        && array_column($s->all('SELECT kind FROM records'),'kind')===['expense']
        && !$s->one('SELECT 1 FROM files LIMIT 1') && !$s->one('SELECT 1 FROM action_shares LIMIT 1'),
        'Recettes du carnet et des départs WordPress attendues.');
}

// Une page produite au format imagePdf(1), sans fichier de résidence ni dépendance réseau.
function syntheticPhoto(): string {
    $img=imagecreatetruecolor(16,16);
    ob_start();
    imagejpeg($img);
    $jpg=ob_get_clean();
    $draw="q\n842.0000 0 0 842.0000 0 0 cm\n/Im Do\nQ\n";
    $pdf="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
    $xref="xref\n0 6\n0000000000 65535 f \n";
    foreach ([
        1=>'<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842.0000 842.0000] /Resources << /XObject << /Im 5 0 R >> >> /Contents 4 0 R >>',
        '<< /Length '.strlen($draw)." >>\nstream\n".$draw.'endstream',
        '<< /Type /XObject /Subtype /Image /Width 16 /Height 16 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
            .strlen($jpg)." >>\nstream\n".$jpg."\nendstream",
    ] as $id=>$body) {
        $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf.="$id 0 obj\n$body\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}

final class PhotoTestComplete extends \RuntimeException {}
$tmp=sys_get_temp_dir().'/action-photos-'.identifier();
ensure(mkdir($tmp,0700),'Répertoire temporaire neuf attendu.');
try {
    if ($driver===false) {
        $s=new Store($tmp,true);
        $s->installSchema();
    }
    ensure(function_exists('imagejpeg') && file_put_contents($tmp.'/photo.pdf',syntheticPhoto())>0,'GD avec JPEG requis.');
    $s->tx(static function() use ($s,$tmp): void {
        $year='2060-2061';
        $admin=new Portal($s,new Identity(1,['administrator']));
        $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
        $admin->create(['id'=>$year,'title'=>'Recette photos','start'=>'2060-09-01','end'=>'2061-08-31']);
        $rev=static fn()=>$s->year($year)['rev'];
        $denied=static function(int $code,callable $call): void {
            try { $call(); } catch (Problem $e) { if ($e->getCode()===$code) return; throw $e; }
            throw new \LogicException("Refus $code attendu.");
        };
        ActionFiles::save($cs,$year,['kind'=>'action','destination'=>$year,'exerciseRev'=>$rev(),'confirm'=>true,
            'attachments'=>[['title'=>'Image interne']],'rev'=>0,'data'=>['title'=>'Éclairage du hall','owner'=>'Groupe interne',
                'priority'=>'Normale','status'=>'À faire','description'=>'Changer les lampes','labels'=>'Éclairage']],[$tmp.'/photo.pdf']);
        $manage=static fn(array $p)=>ActionShare::manage($admin,$year,$p);
        $denied(403,fn()=>ActionShare::manage($cs,$year,['mode'=>'photoChoices']));
        $items=$manage(['mode'=>'photoChoices'])['items'];
        if (Environment::separateDocuments($s->root)) {
            ensure(Vault::folder($s->root)===dirname($s->root).'/documents'
                && !file_exists($s->root.'/vault'),'Pièce hors du dossier documents.');
        }
        ensure(count($items)===1 && $items[0]['title']==='Éclairage du hall','Sélection incorrecte.');
        $key=$items[0]['key'];
        $settings=['previous'=>'','scope'=>'board','exerciseRev'=>$rev(),'hours'=>1,'photos'=>[$key]];
        $denied(422,fn()=>$manage(['mode'=>'preview']+$settings));
        $settings['embedOrigin']='https://residence.example.test';
        $proof=$manage(['mode'=>'preview']+$settings)['proof'];
        $link=$manage(['mode'=>'create','confirm'=>true,'proof'=>$proof]+$settings);
        $read=static fn(?string $photo=null)=>ActionShare::read($s,$link['embedToken'],$link['linkId'],$photo);
        $simple=static fn()=>ActionShare::read($s,$link['token'])['snapshot'];
        $card=$read()['snapshot']['cards'][0];
        ensure($card['photos']===[$key] && $card['labels'][0]['name']==='Éclairage' && !str_contains(encode($card),'interne')
            && !str_contains(encode($simple()),$key),'Projection des cartes incorrecte.');
        $denied(404,fn()=>ActionShare::read($s,$link['token'],null,$key));
        ensure(str_starts_with($read($key)['image'],'data:image/jpeg;base64,/9j/'),'Copie JPEG attendue.');
        $update=static function(array $changes) use ($manage,$rev,$link): void {
            $args=$changes+['scope'=>'board','previous'=>$link['linkId'],'exerciseRev'=>$rev(),
                'version'=>$manage(['mode'=>'status'])['version']];
            $proof=$manage(['mode'=>'previewUpdate']+$args)['proof'];
            $manage(['mode'=>'update','confirm'=>true,'proof'=>$proof]+$args);
        };
        $update(['embedSwitch'=>false,'embedView'=>'dashboard']);
        ensure(!isset($read()['snapshot']['cards']) && !str_contains(encode($simple()),$key),'Photo conservée dans le bilan.');
        $denied(404,fn()=>$read($key));
        $update(['embedView'=>'board','photos'=>[$key]]);
        ensure(isset($read($key)['image']),'Réautorisation sur le même code attendue.');
        $doc=$admin->view($year)['records']['document'][0];
        DocumentLibrary::restrict($admin,$year,['destination'=>$year,'confirm'=>true,'exerciseRev'=>$rev(),
            'id'=>$doc['id'],'file'=>$doc['data']['file'],'rev'=>$doc['rev']]);
        $denied(404,fn()=>$read($key));
        ensure(!str_contains(encode($read()),$key) && !$manage(['mode'=>'photoChoices'])['items'],'Version restreinte visible.');
        throw new PhotoTestComplete();
    });
} catch (PhotoTestComplete) {
    ensure(!$s->one("SELECT 1 FROM exercises WHERE id='2060-2061'"),'Transaction non annulée.');
    echo 'Photos des actions · '.($driver?:'sqlite').' · sélection, lien, iframe, bilan seul et retrait vérifiés.',PHP_EOL;
} finally {
    unset($s);
    foreach (['photo.pdf','finance.sqlite'] as $name) if (is_file($tmp.'/'.$name)) unlink($tmp.'/'.$name);
    if (is_dir($tmp.'/vault')) rmdir($tmp.'/vault');
    rmdir($tmp);
}
