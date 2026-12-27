<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\Palette;

require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/Palette.php';

/** Identité de l'installation. Aucun justificatif, compte ou paramètre privé n'est exposé. */
final class Branding {
    public const DEFAULTS=['name'=>'Copro Finance','residence'=>'Ma copropriété','logo'=>'','theme'=>'foret','rev'=>0];
    private const THEMES=Palette::THEMES;
    private static array $brand=self::DEFAULTS;
    public static function load(string $root): void {
        $path=$root.'/branding.json';
        self::$brand=self::DEFAULTS;
        if (!is_file($path) || is_link($path) || filesize($path)>750000) return;
        try {
            $b=decode((string)file_get_contents($path));
            if (is_array($b) && ($b['theme']??null)==='origine') $b['theme']='foret';
            if (is_array($b) && is_int($b['rev']??null) && is_string($b['theme']??null) && isset(self::THEMES[$b['theme']])
                && is_string($b['logo']??null) && ($b['logo']==='' || str_starts_with($b['logo'],'data:image/png;base64,'))) {
                self::$brand=['name'=>self::text($b['name']??null,40),'residence'=>self::text($b['residence']??null,60),
                    'theme'=>$b['theme'],'logo'=>$b['logo'],'rev'=>$b['rev']];
            }
        } catch (Problem) { /* La connexion reste accessible si un ancien fichier est illisible. */ }
    }
    public static function current(): array {
        return self::$brand+Palette::colors(self::$brand['theme']);
    }
    public static function filename(): string {
        if (self::$brand['name']===self::DEFAULTS['name']) return 'copro-finance';
        return trim(preg_replace('/[^a-z0-9]+/','-',strtolower((string)iconv('UTF-8','ASCII//TRANSLIT//IGNORE',self::$brand['name']))),'-')?:'finance';
    }
    private static function text(mixed $value,int $len): string {
        $v=trim(plain($value,4*$len));
        ensure(mb_strlen($v)<=$len && !preg_match('/[\p{Cc}\p{Cf}<>]/u',$v),'Nom trop long ou caractères non autorisés.');
        return $v;
    }
    private static function image(mixed $uri): string {
        if ($uri==='') return '';
        ensure(extension_loaded('gd'),'Activez GD dans PHP pour modifier le logo.',503);
        ensure(is_string($uri) && preg_match('~^data:image/(png|jpeg);base64,~D',$uri,$format),'Logo PNG ou JPEG attendu.');
        $data=base64_decode(substr($uri,strlen($format[0])),true);
        ensure(is_string($data) && strlen($data)<=524288,'Logo trop volumineux.');
        $size=@getimagesizefromstring($data);
        ensure($size && $size['mime']==='image/'.$format[1] && min($size[0],$size[1])>=1 &&
            max($size[0],$size[1])<=512,'Format de logo invalide ou dimensions supérieures à 512 px.');
        $source=@imagecreatefromstring($data);
        ensure((bool)$source,'Logo illisible.');
        return self::resize($source,256);
    }

    /** Le logo déjà enregistré reste la seule source, y compris sur les anciennes installations. */
    public static function favicon(): ?string {
        return self::squareLogo(64);
    }

    public static function mailLogo(): string {
        try {
            $custom=self::squareLogo(120);
            if ($custom) return base64_decode(substr($custom,strlen('data:image/png;base64,')),true)?:'';
        } catch (\Throwable) { /* Conserver un message lisible même si le logo est indisponible. */ }
        return @file_get_contents(dirname(__DIR__,2).'/public/assets/brand/copro.png')?:'';
    }

    public static function squareLogo(int $sizeLimit): ?string {
        $logo=self::$brand['logo'];
        if ($logo==='') return null;
        $data=base64_decode(substr($logo,strlen('data:image/png;base64,')),true);
        $size=$data?@getimagesizefromstring($data):false;
        if (!$size || $size[2]!==IMAGETYPE_PNG || min($size[0],$size[1])<1 || max($size[0],$size[1])>256) return null;
        if (!extension_loaded('gd')) return $logo;
        $source=@imagecreatefromstring($data);
        return $source?self::resize($source,$sizeLimit,true):null;
    }

    private static function resize(\GdImage $source,int $limit,bool $square=false): string {
        $scale=min(1,$limit/max(imagesx($source),imagesy($source)));
        $w=max(1,(int)round(imagesx($source)*$scale));
        $h=max(1,(int)round(imagesy($source)*$scale));
        $edge=max($w,$h);
        $img=imagecreatetruecolor($square?$edge:$w,$square?$edge:$h);
        imagealphablending($img,false);
        imagesavealpha($img,true);
        if ($square) imagefill($img,0,0,imagecolorallocatealpha($img,0,0,0,127));
        imagecopyresampled($img,$source,intdiv(imagesx($img)-$w,2),intdiv(imagesy($img)-$h,2),0,0,$w,$h,imagesx($source),imagesy($source));
        ob_start();
        try {ensure(imagepng($img,null,7),'Conversion du logo impossible.');$png=ob_get_contents();}
        finally {ob_end_clean();}
        return 'data:image/png;base64,'.base64_encode($png);
    }
    public static function save(Store $s,Identity $user,array $p): array {
        $user->administrator();
        $name=self::text($p['name']??null,40);
        $residence=self::text($p['residence']??null,60);
        $theme=$p['theme']??null;
        if ($theme==='origine') $theme='foret';
        ensure(is_string($theme) && isset(self::THEMES[$theme]),'Thème inconnu.');
        $newLogo=isset($p['logo'])?self::image($p['logo']):null;
        $path=$s->root.'/branding.json';
        ensure(!is_link($path) && !is_link($path.'.lock'),'Fichier de personnalisation indisponible.',503);
        $lock=fopen($path.'.lock','c');
        ensure($lock && flock($lock,LOCK_EX),'Modifications en cours.',409);
        $tmp=$path.'.'.identifier();
        try {
            clearstatcache();
            self::load($s->root);
            ensure(($p['rev']??null)===self::$brand['rev'],'La charte a changé. Rechargez les réglages.',409);
            $rev=self::$brand['rev']+1;
            $logo=$newLogo??self::$brand['logo'];
            $next=compact('name','residence','theme','logo','rev');
            $json=encode($next);
            ensure(file_put_contents($tmp,$json,LOCK_EX)===strlen($json) && rename($tmp,$path),'Enregistrement de la charte impossible.',503);
            self::$brand=$next;
            $s->audit('',$user,'personnalisation','identité visuelle',$rev);
            return self::$brand;
        } finally {
            if (is_file($tmp)) unlink($tmp);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
