<?php
declare(strict_types=1);
namespace CoproFinance;
use ZipArchive;

final class Sheets {
    private static function xml(string $text): \SimpleXMLElement {
        ensure(preg_match('//u',$text) && !str_contains($text,"\0") && !preg_match('/<!DOCTYPE|<!ENTITY/i',$text),'XML non autorisé');
        $xml=simplexml_load_string($text,\SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        ensure($xml!==false,'XML invalide');
        return $xml;
    }
    public static function read(string $path,string $format): array {
        if ($format==='csv') {
            $fp=fopen($path,'rb');
            $first=(string)fgets($fp);
            $sep=substr_count($first,';')>=substr_count($first,',')?';':',';
            // Retirer le BOM avant fgetcsv pour que le guillemet du premier champ soit reconnu.
            fseek($fp,str_starts_with($first,"\xEF\xBB\xBF")?3:0);
            $rows=[];
            while (($line=fgetcsv($fp,0,$sep,'"',''))!==false) {
                ensure(count($rows)<2001 && count($line)<=64,'Maximum 2 000 lignes et 64 colonnes');
                if ($line!==[null]) $rows[]=$line;
            }
            ensure($rows && mb_check_encoding($rows,'UTF-8'),'CSV UTF-8 attendu');
            return $rows;
        }
        ensure($format==='xlsx','Format de tableau inconnu');
        $z=new ZipArchive();
        ensure($z->open($path,ZipArchive::RDONLY)===true && $z->numFiles<=128,'Classeur illisible ou trop complexe');
        $size=0;
        $strings=$rows=$seen=[];
        for ($i=0;$i<$z->numFiles;$i++) {
            $info=$z->statIndex($i);
            $name=$info['name'];
            $size+=$info['size'];
            ensure($size<=12582912 && $info['size']<=6291456 && $info['encryption_method']===0
                && !isset($seen[$name]) && !preg_match('~(?:\.\.|^/|\\\\|:|vba|macro|external|embeddings|\.bin$|activex)~i',$name),'Contenu ZIP non autorisé');
            $seen[$name]=1;
            if (!preg_match('/\.(xml|rels)$/i',$name)) continue;
            $raw=$z->getFromIndex($i);
            ensure(is_string($raw),'Entrée ZIP illisible');
            $xml=self::xml($raw);
            ensure(!$xml->xpath('//*[local-name()="f" or local-name()="formula" or local-name()="externalLink" or @TargetMode="External"]')
                && !preg_match('/macroEnabled|vbaProject/i',$raw),'Formules, macros ou liens externes interdits');
            if ($name==='xl/sharedStrings.xml') {
                foreach ($xml->si as $si) $strings[]=implode('',array_map('strval',$si->xpath('.//*[local-name()="t"]')));
            }
        }
        ensure(isset($seen['xl/worksheets/sheet1.xml'],$seen['xl/workbook.xml'],$seen['[Content_Types].xml']),'Classeur XLSX attendu');
        $xml=self::xml($z->getFromName('xl/worksheets/sheet1.xml'));
        foreach ($xml->sheetData->row as $row) {
            ensure(count($rows)<2001,'Maximum 2 000 lignes');
            $line=[];
            foreach ($row->c as $cell) {
                ensure((bool)preg_match('/^([A-Z]{1,2})\d+$/D',(string)$cell['r'],$m),'Adresse de cellule non valide');
                $n=0;
                foreach (str_split($m[1]) as $l) $n=$n*26+ord($l)-64;
                ensure($n<=64,'Maximum 64 colonnes');
                $line[$n-1]=match ((string)$cell['t']) {
                    's'=>$strings[(int)$cell->v]??throw new Problem(422,'Chaîne manquante'),
                    'inlineStr'=>implode('',array_map('strval',$cell->xpath('.//*[local-name()="t"]'))),
                    '','str','n','d','b'=>(string)$cell->v,
                    default=>throw new Problem(422,'Cellule non prise en charge')
                };
            }
            if ($line) $rows[]=array_replace(array_fill(0,max(array_keys($line))+1,''),$line);
        }
        $z->close();
        return $rows;
    }
    private static function safe(string $value): string {
        return preg_match('/^[\s\p{Z}\x{FEFF}]*[=+@\-＝＋－＠]/u',$value) && !preg_match('/^-\d+([.,]\d+)?$/D',$value)?"'".$value:$value;
    }
    public static function csv(array $rows): string {
        $fp=fopen('php://temp','w+');
        fwrite($fp,"\xEF\xBB\xBF");
        foreach ($rows as $row) fputcsv($fp,array_map(self::safe(...),$row),';','"','');
        rewind($fp);
        return stream_get_contents($fp);
    }
    public static function archive(callable $build): string {
        $path=tempnam(sys_get_temp_dir(),'of-');
        try {
            $zip=new ZipArchive();
            ensure($zip->open($path,ZipArchive::OVERWRITE)===true,'Archive indisponible',500);
            $build($zip);
            ensure($zip->close() && filesize($path)<=100*1024*1024,'Archive trop volumineuse',413);
            return file_get_contents($path);
        } finally {if (is_file($path)) unlink($path);}
    }
    public static function xlsx(array $rows,array $widths=[]): string {
        return self::archive(function($z)use($rows,$widths){
            // Excel limite le nom d’onglet à 31 unités UTF-16 et réserve certains signes.
            $sheet=trim(str_replace(['\\','/',':','?','*','[',']',"\r","\n","\t"],' ',Branding::current()['name'])," '");
            $sheet=mb_substr($sheet,0,31,'UTF-8');
            while (strlen(mb_convert_encoding($sheet,'UTF-16LE','UTF-8'))>62) $sheet=mb_substr($sheet,0,-1,'UTF-8');
            $sheet=rtrim($sheet," '");
            if ($sheet==='' || in_array(mb_strtolower($sheet,'UTF-8'),['history','historique'],true)) $sheet=I18n::export('Finances');
            $sheet=htmlspecialchars($sheet,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            $main='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $rels='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $pack='http://schemas.openxmlformats.org/package/2006/relationships';
            $styles=$widths?'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>':'';
            $z->addFromString('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'.$styles.'</Types>');
            $z->addFromString('_rels/.rels',"<Relationships xmlns=\"$pack\"><Relationship Id=\"rId1\" Type=\"$rels/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
            $z->addFromString('xl/workbook.xml',"<workbook xmlns=\"$main\" xmlns:r=\"$rels\"><sheets><sheet name=\"$sheet\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
            $styleRef=$widths?"<Relationship Id=\"rId2\" Type=\"$rels/styles\" Target=\"styles.xml\"/>":'';
            $z->addFromString('xl/_rels/workbook.xml.rels',"<Relationships xmlns=\"$pack\"><Relationship Id=\"rId1\" Type=\"$rels/worksheet\" Target=\"worksheets/sheet1.xml\"/>$styleRef</Relationships>");
            $body="<worksheet xmlns=\"$main\">";
            if ($widths) {
                ensure(count($widths)<=26 && count($widths)===count($rows[0]),'Largeurs de colonnes invalides.');
                $ink=substr(Branding::current()['primary'],1);
                $z->addFromString('xl/styles.xml',"<styleSheet xmlns=\"$main\">".
                    '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'.
                    '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'.
                    '<fill><patternFill patternType="solid"><fgColor rgb="FF'.$ink.'"/><bgColor indexed="64"/></patternFill></fill></fills>'.
                    '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'.
                    '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'.
                    '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf></cellXfs>'.
                    '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
                $body.='<sheetViews><sheetView workbookViewId="0"><pane xSplit="2" ySplit="1" topLeftCell="C2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews><cols>';
                foreach ($widths as $i=>$width) {
                    $k=$i+1;
                    $body.='<col min="'.$k.'" max="'.$k.'" width="'.(int)$width.'" customWidth="1"/>';
                }
                $body.='</cols>';
            }
            $body.='<sheetData>';
            foreach (array_values($rows) as $i=>$row) {
                $idx=$i+1;
                $style=$widths && $i===0?' s="1"':'';
                $body.="<row r=\"$idx\"".($style?' ht="24" customHeight="1"':'').'>';
                foreach (array_values($row) as $col=>$value) {
                    $ref=chr($col+65).$idx;
                    if ($widths && is_int($value)) {
                        $body.='<c r="'.$ref.'" t="n"><v>'.$value.'</v></c>';
                        continue;
                    }
                    if (!$widths && $col===3 && preg_match('/^-?\d+[.,]\d{2}$/D',(string)$value)) {
                        $body.='<c r="'.$ref.'" t="n"><v>'.str_replace(',','.',$value).'</v></c>';
                        continue;
                    }
                    $value=htmlspecialchars(self::safe((string)$value),ENT_XML1|ENT_QUOTES,'UTF-8');
                    $body.="<c r=\"$ref\"$style t=\"inlineStr\"><is><t xml:space=\"preserve\">$value</t></is></c>";
                }
                $body.='</row>';
            }
            $body.='</sheetData>';
            if ($widths) $body.='<autoFilter ref="A1:'.chr(64+count($widths)).count($rows).'"/>';
            $z->addFromString('xl/worksheets/sheet1.xml',$body.'</worksheet>');
        });
    }
}
