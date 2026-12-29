<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une autorisation porte sur une action et une version exacte de sa photo. */
final class ActionSharePhotos {
    /** Aucun identifiant du coffre ne sort dans le tableau partagé. */
    private static function sources(Store $s,string $year): array {
        $files=[];
        $restricted=DocumentLibrary::restricted($s,$year);
        foreach ($s->all("SELECT f.id,f.document,f.sha256 FROM files f JOIN records r
            ON r.exercise=f.exercise AND r.id=f.document
            WHERE f.exercise=? AND r.kind='document' AND r.deleted=0
            AND f.id=json_extract(r.data,'$.file') AND json_extract(r.data,'$.source')='Actions'
            AND json_extract(r.data,'$.category')='Pièce jointe à une action'",[$year]) as $file) {
            if (!isset($restricted[$file['id']])) $files[$file['id']]=$file;
        }
        if (!$files) return [];
        $sources=[];
        foreach ($s->run("SELECT id,json_extract(data,'$.title') AS title,json_extract(data,'$.references') AS refs
            FROM records WHERE kind='action' AND exercise=? AND deleted=0 ORDER BY id",[$year]) as $task) {
            foreach (decode($task['refs']??'[]')??[] as $ref) {
                $file=$files[$ref['file']??'']??null;
                if (!$file || ($ref['document']??null)!==$file['document'] || ($ref['page']??null)!==1) continue;
                $key=hash('sha256',encode([$year,$task['id'],$file['id'],$file['sha256']]));
                $sources[$key]=['action'=>$task['id'],'title'=>$task['title'],'file'=>$file];
            }
        }
        return $sources;
    }

    /**
     * Reconnaît exclusivement la page image produite par photoPdf / imagePdf(1).
     * Ne jamais extraire une image d'un PDF quelconque (masques, recadrage, calques).
     */
    private static function format(string $header): ?array {
        if (!preg_match('~5 0 obj\n<< /Type /XObject /Subtype /Image /Width ([1-9]\d{0,3}) /Height ([1-9]\d{0,3}) /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ([1-9]\d{0,7}) >>\nstream\n~D',$header,$match)) return null;
        $width=(int)$match[1];
        $height=(int)$match[2];
        $length=(int)$match[3];
        if (max($width,$height)>2800 || $length>Vault::MAX) return null;
        $unit=842/max($width,$height);
        $w=sprintf('%.4F',$width*$unit);
        $h=sprintf('%.4F',$height*$unit);
        $draw="q\n$w 0 0 $h 0 0 cm\n/Im Do\nQ\n";
        $prefix="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $xref="xref\n0 6\n0000000000 65535 f \n";
        foreach ([
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Count 1 /Kids [3 0 R] >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $w $h] /Resources << /XObject << /Im 5 0 R >> >> /Contents 4 0 R >>\nendobj\n",
            "4 0 obj\n<< /Length ".strlen($draw)." >>\nstream\n".$draw."endstream\nendobj\n",
            $match[0]
        ] as $object) {
            $xref.=sprintf("%010d 00000 n \n",strlen($prefix));
            $prefix.=$object;
        }
        if (!str_starts_with($header,$prefix."\xff\xd8")) return null;
        $offset=strlen($prefix);
        $suffix="\nendstream\nendobj\n";
        $start=$offset+$length+strlen($suffix);
        $suffix.=$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
        return compact('width','height','length','offset','suffix');
    }

    private static function inspect(Store $s,array $file): ?array {
        try {
            $path=Vault::child(Vault::child($s->root,'vault',true),$file['id']);
            $format=self::format((string)file_get_contents($path,false,null,0,1024));
            if (!$format || filesize($path)>Vault::MAX || filesize($path)!==$format['offset']+$format['length']+strlen($format['suffix']) ||
                file_get_contents($path,false,null,$format['offset']+$format['length'])!==$format['suffix']) return null;
            return $format;
        } catch (Problem) {
            return null;
        }
    }

    /** Liste privée, sans octets d'image. Le navigateur charge les aperçus à la demande. */
    public static function choices(Store $s,string $year): array {
        ensure(function_exists('imagejpeg'),'Activez GD avec JPEG dans PHP pour partager des photos.',503);
        $items=[];
        foreach (self::sources($s,$year) as $key=>$source) {
            if (self::inspect($s,$source['file'])) $items[]=['key'=>$key,'title'=>$source['title']];
        }
        return $items;
    }

    /** Contrôle des versions à chaque consultation, même pour un tableau figé. */
    public static function allowed(Store $s,string $year,array $keys,bool $approve=false): array {
        if (!$keys) return [];
        $sources=self::sources($s,$year);
        // Conserver l’ordre des pièces de la tâche, indépendamment de celui des clics.
        $allowed=array_intersect_key($sources,array_fill_keys($keys,true));
        if ($approve) {
            $error='Une photo a changé ou n’est plus disponible. Rouvrez l’aperçu.';
            ensure(count($allowed)===count($keys) && function_exists('imagejpeg'),$error,409);
            foreach ($allowed as $item) ensure(self::inspect($s,$item['file'])!==null,$error,409);
        }
        return array_map(static fn(array $item)=>$item['action'],$allowed);
    }

    /** Retourne uniquement une copie JPEG redimensionnée sans métadonnées ni nom de fichier. */
    public static function image(Store $s,string $year,string $key,bool $thumbnail=false): array {
        $error='Photo indisponible.';
        $file=self::sources($s,$year)[$key]['file']??null;
        ensure($file && function_exists('imagejpeg') && ($format=self::inspect($s,$file))!==null,$error,404);
        $path=Vault::verified($s,$file);
        $jpeg=file_get_contents($path,false,null,$format['offset'],$format['length']);
        $size=@getimagesizefromstring($jpeg);
        ensure($size && $size[2]===IMAGETYPE_JPEG && $size[0]===$format['width'] && $size[1]===$format['height'],$error,404);
        $source=@imagecreatefromstring($jpeg);
        ensure((bool)$source,$error,404);
        $ratio=min(1,($thumbnail?320:1280)/max($size[0],$size[1]));
        $w=max(1,(int)round($size[0]*$ratio));
        $h=max(1,(int)round($size[1]*$ratio));
        $image=imagecreatetruecolor($w,$h);
        ensure(imagecopyresampled($image,$source,0,0,0,0,$w,$h,$size[0],$size[1]),$error,404);
        ob_start();
        try {
            ensure(imagejpeg($image,null,85),$error,404);
            return ['image'=>'data:image/jpeg;base64,'.base64_encode(ob_get_contents())];
        } finally {
            ob_end_clean();
        }
    }
}
