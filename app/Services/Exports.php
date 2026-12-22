<?php
declare(strict_types=1);
namespace CoproFinance;

final class Exports {
    public static function effective(array $view): array {
        $base=$view['initial'];
        foreach ($base['items'] as &$item) {
            foreach (['answer','notes','status'] as $k) {
                $val=$view['fields'][$item['id'].':'.$k]??null;
                if ($val!==null) $item[$k]=$val['value'];
            }
        }
        unset($item);
        if (isset($view['fields']['general'])) {
            $base['generalNotes']=$view['fields']['general']['value'];
            foreach ($base['documents'] as $i=>$label) $base['documentChecks'][$i]=$view['fields']['doc:'.$i]['value'];
        }
        return $base;
    }
    public static function rows(array $view): array {
        $rows=[['Module','Libellé','Poste','Montant EUR','Date','Source','Détail']];
        $totals=Finance::totals($view);
        foreach ($totals['byCategory'] as $line) {
            foreach (['Initial','Réalisé','Révisé','Proposé','Voté'] as $i=>$label) {
                $value=$line['values'][$i];
                if (isset($totals['aliases'][$i])) continue;
                if ($i===0 && isset($totals['evidence']['initialVote'])) $label='Initial voté';
                if ($i===2 && isset($totals['evidence']['revisionVote'])) $label='Révisé voté';
                if ($i===4 && isset($totals['evidence']['voteInitial'])) $label='Initial voté';
                if ($i===3 && isset($totals['evidence']['proposalVote'])) $label='Initial voté';
                if ($value!==null) $rows[]=['Synthèse',$label,$line['category'],number_format($value/100,2,',',''),'','Synthèse du dossier',''];
            }
        }
        foreach ($view['records'] as $kind=>$records) {
            foreach ($records as $r) {
                $d=$r['data'];
                unset($d['file'],$d['restrictedFiles'],$d['originalPages'],$d['originalCount']);
                $details=[];
                foreach ($d as $k=>$v) {
                    if ($k==='references') {
                        foreach ($v as $ref) $details[]='Pièce '.$ref['document'].' p. '.$ref['page'];
                        continue;
                    }
                    if (in_array($k,['amount','title','category','date','source','share'],true)) continue;
                    $details[]=(Records::schema()[$kind][$k][0]??$k).' '.(is_bool($v)?($v?'Oui':'Non'):$v);
                }
                $rows[]=[$kind,$d['title']??$d['supplier']??$d['version']??'',$d['category']??'',isset($d['amount'])?number_format($d['amount']/100,2,',',''):'',$d['date']??'',$d['source']??'',implode(' · ',$details)];
            }
        }
        foreach ($view['fields'] as $key=>$f) $rows[]=['Revue',$key,'','','','',(is_bool($f['value'])?($f['value']?'Oui':'Non'):$f['value'])];
        foreach ($view['initial']['items'] as $item) $rows[]=['Analyse',$item['title'],$item['category'],'','',$item['source']??'',$item['finding'].' · '.$item['question']];
        return $rows;
    }
    public static function generate(Portal $portal,string $year,string $format): array {
        if (in_array($format,['tasksPdf','tasksCsv','tasksXlsx'],true)) {
            $portal->user->editor();
            Modules::check($portal->s,'action');
            $view=$portal->view($year);
            $summary=TaskReport::summary($view);
            $file=match ($format) {
                'tasksPdf'=>['pdf',TaskReport::generate($summary,self::logo(true))],
                'tasksCsv'=>['csv',Sheets::csv(TaskReport::rows($summary))],
                'tasksXlsx'=>['xlsx',Sheets::xlsx(TaskReport::rows($summary),TaskReport::WIDTHS)]
            };
            $portal->s->audit($year,$portal->user,'export',$format,$view['exercise']['rev']);
            return $file;
        }
        if (in_array($format,['annual','annualPublic'],true)) {
            $internal=$portal->user->edit && $format==='annual';
            $source=$internal?$portal->view($year):$portal->published($year);
            $view=Modules::visible($source,Modules::settings($portal->s));
            $body=ExerciseReport::generate($view,$internal,self::logo(true));
            $portal->s->audit($year,$portal->user,'export',$internal?'annual':'annualPublic',$view['exercise']['rev']);
            return ['pdf',$body];
        }
        // Les exports de consultation suivent les réglages de la résidence.
        // Les sauvegardes chiffrées utilisent Backups et conservent les fiches masquées.
        $modules=Modules::settings($portal->s);
        if ($format==='minutes') ensure($modules['enabled']['meeting'] || $modules['enabled']['review'],
            'Le mode réunion et la revue des comptes sont désactivés.',403);
        $view=Modules::visible($format==='summary'?$portal->published($year):$portal->view($year),$modules);
        $scope=($portal->user->edit && $format!=='summary')?'Conseil · interne':'Copropriétaires';
        $title=$year.' · '.$view['exercise']['state'].' · '.$scope.' · '.(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Paris')))->format('d/m/Y');
        $brand=Branding::current();
        $exportTitle=$title.' · '.$brand['name'].' · '.$brand['residence'];
        $rows=self::rows($view);
        $extra=isset($view['financialSummary'])?['financialSummary'=>$view['financialSummary']]:[];
        $json=encode(array_replace(self::effective($view),['exercise'=>$view['exercise'],'records'=>$view['records'],'fields'=>$view['fields'],'export'=>$exportTitle],$extra));
        $ext=$format;
        switch ($format) {
            case 'csv': $body=Sheets::csv([[$exportTitle],...$rows]);break;
            case 'xlsx': $body=Sheets::xlsx([[$exportTitle],...$rows]);break;
            case 'json': $body=$json;break;
            case 'zip':
                $body=Sheets::archive(function($z)use($portal,$year,$view,$json,$rows,$exportTitle){
                    $z->addFromString('dossier.json',$json);
                    $z->addFromString('tableau.csv',Sheets::csv([[$exportTitle],...$rows]));
                    $total=0;
                    foreach ($view['records']['document']??[] as $r) {
                        $path=Vault::resolve($portal->s,$year,$view,$r['id'],null,$portal->user->edit);
                        $total+=filesize($path);
                        ensure($total<=67108864,'Sélection ZIP trop volumineuse',413);
                        $z->addFile($path,'documents/'.$r['id'].'.pdf');
                    }
                });
                break;
            case 'summary': case 'report': case 'minutes':
                $ext='pdf';
                $label=['report'=>'Rapport d’analyse','minutes'=>'Compte rendu de revue','summary'=>'Synthèse copropriétaires'][$format];
                $totals=Finance::totals($view);
                $lines=[$view['exercise']['title'],$view['initial']['summary']??'',$totals['origin'],'Nature du réalisé · '.$view['exercise']['actual_status']];
                foreach (['Budget initial','Réalisé','Budget révisé','Budget proposé','Budget voté'] as $i=>$k) {
                    $v=$totals['budgets'][$i];
                    $missing=match(true) {
                        $i===2 && isset($totals['evidence']['noRevision'])=>'Aucune révision identifiée',
                        $i===3 && isset($totals['evidence']['proposalOptions'])=>'Plusieurs estimations',
                        default=>'Non renseigné'
                    };
                    $lines[]=$k.'   '.($v===null?$missing:number_format($v/100,2,',',' ').' EUR');
                }
                if (isset($totals['evidence']['noWorks'])) $lines[]='Travaux hors budget courant   Sans objet';
                $lines[]='Budget de référence · '.($totals['referenceVersion']??'Absent');
                if ($totals['delta']!==null) $lines[]='Écart · '.number_format($totals['delta']/100,2,',',' ').' EUR · '.($totals['percent']===null?'Taux non applicable':$totals['percent'].' %');
                $topics=$view['initial']['items'];
                $names=[];
                foreach ($view['records']['document']??[] as $r) $names[$r['id']]=$r['data']['title'];
                foreach ($view['records']['question']??[] as $r) $topics[]=$r['data']+['id'=>$r['id']];
                foreach ($topics as $q) {
                    $f=$view['fields'];$id=$q['id'];
                    array_push($lines,'',$q['title'].' · '.$f[$id.':status']['value'],$q['finding']??'',$q['question']??'','Réponse · '.$f[$id.':answer']['value'],'Source · '.($q['source']??'à préciser'));
                    foreach ($q['references']??[] as $ref) {
                        $name=$names[$ref['document']??'']??$ref['label']??$ref['file'];
                        $lines[]='Pièce · '.$name.(isset($ref['page'])?' · p. '.$ref['page']:'');
                    }
                    if ($format==='minutes' && isset($f[$id.':notes'])) $lines[]='Notes internes · '.$f[$id.':notes']['value'];
                }
                if ($format==='minutes') foreach ($view['initial']['documents']??[] as $i=>$text) $lines[]=($view['fields']['doc:'.$i]['value']?'Reçu':'Attendu').' · '.$text;
                if ($format==='minutes' && isset($view['fields']['general'])) $lines[]='Notes générales · '.$view['fields']['general']['value'];
                foreach (array_slice($rows,1) as $row) {
                    if (in_array($row[0],['Revue','Analyse','question'],true)) continue;
                    if ($format!=='minutes' && in_array($row[0],['meeting','comment'],true)) continue;
                    $lines[]=implode(' · ',array_filter($row,fn($v)=>$v!==''));
                }
                $body=self::pdf($label,$title,$lines);
                break;
            default: throw new Problem(422,'Format inconnu');
        }
        $portal->s->audit($year,$portal->user,'export',$format,$view['exercise']['rev']);
        return [$ext,$body];
    }
    public static function pdfColor(string $hex,float $tint=0): string {
        ensure((bool)preg_match('/^#[a-f0-9]{6}$/iD',$hex),'Couleur de document invalide',500);
        $channels=str_split(substr($hex,1),2);
        return implode(' ',array_map(static fn($v)=>sprintf('%.3F',$tint+(1-$tint)*hexdec($v)/255),$channels));
    }

    // Rendu du logo normalisé sur le fond réel de l’en-tête, sans déformation
    // ni pièces jointes, métadonnées ou lien externe dans le PDF.
    private static function customLogo(string $data,string $background): string {
        $prefix='data:image/png;base64,';
        ensure(str_starts_with($data,$prefix) && function_exists('imagecreatefromstring'),
            'Le logo personnalisé du PDF nécessite GD et une image PNG.',503);
        $png=base64_decode(substr($data,strlen($prefix)),true);
        $info=is_string($png)?@getimagesizefromstring($png):false;
        ensure($info && $info[2]===IMAGETYPE_PNG && $info[0]>0 && $info[1]>0 &&
            max($info[0],$info[1])<=256,'Logo du document invalide.',500);
        $source=@imagecreatefromstring($png);
        ensure($source!==false,'Logo du document illisible.',500);
        $size=256;
        $target=imagecreatetruecolor($size,$size);
        imagefill($target,0,0,(int)hexdec(substr($background,1)));
        $scale=$size/max($info[0],$info[1]);
        $w=max(1,(int)round($info[0]*$scale));
        $h=max(1,(int)round($info[1]*$scale));
        imagecopyresampled($target,$source,intdiv($size-$w,2),intdiv($size-$h,2),0,0,$w,$h,$info[0],$info[1]);
        $pixels='';
        for ($y=0;$y<$size;$y++) {
            for ($x=0;$x<$size;$x++) $pixels.=substr(pack('N',imagecolorat($target,$x,$y)),1);
        }
        $stream=gzcompress($pixels,6);
        ensure($stream!==false,'Encodage du logo impossible.',500);
        return "<< /Type /XObject /Subtype /Image /Width $size /Height $size /BitsPerComponent 8 ".
            '/ColorSpace /DeviceRGB /Filter /FlateDecode /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
    }

    private static function logo(bool $annual=false): string {
        $brand=Branding::current();
        if ($brand['logo']!=='') return self::customLogo($brand['logo'],$annual?$brand['primary']:'#FFFFFF');
        // Le PNG officiel indexé reste incorporé directement, avec sa palette et sa transparence.
        $public=PHP_SAPI==='cli'?dirname(__DIR__,2).'/public':$_SERVER['DOCUMENT_ROOT'];
        $png=file_get_contents($public.'/assets/brand/copro.png');
        ensure(is_string($png) && hash('sha256',$png)==='f00864be9aff8768a1cd3c156c5f9d494c88b1deb5afb06972deb215c0ff88b0',
            'Logo officiel manquant ou différent',500);
        $palette=$pixels='';
        for ($offset=8;$offset<strlen($png);$offset+=12+$length) {
            $length=unpack('N',substr($png,$offset,4))[1];
            $type=substr($png,$offset+4,4);
            if ($type==='PLTE') $palette=bin2hex(substr($png,$offset+8,$length));
            if ($type==='IDAT') $pixels.=substr($png,$offset+8,$length);
        }
        return '<< /Type /XObject /Subtype /Image /Width 2138 /Height 2138 /BitsPerComponent 4 '.
            '/ColorSpace [/Indexed /DeviceRGB 11 <'.$palette.'>] /Mask [0 0] /Filter /FlateDecode '.
            '/DecodeParms << /Predictor 15 /Colors 1 /Columns 2138 /BitsPerComponent 4 >> /Length '.
            strlen($pixels)." >>\nstream\n".$pixels."\nendstream";
    }
    private static function pdf(string $label,string $title,array $lines): string {
        $brand=Branding::current();
        $literal=static fn(string $text)=>strtr(iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text),
            ['\\'=>'\\\\','('=>'\(',')'=>'\)',"\r"=>' ',"\n"=>' ']);
        $heading=$brand['name'].'   /   '.$label;
        $scale=sprintf('%.2F',min(100,100*450/max(1,ExerciseReport::width($heading,15,true))));
        $footer=mb_strimwidth($brand['residence'],0,72,'…','UTF-8');
        $ink=self::pdfColor($brand['primary']);
        $rule=self::pdfColor($brand['accent']);
        $wrap=[];
        foreach ($lines as $line) {
            $text=iconv('UTF-8','Windows-1252//TRANSLIT',str_replace(["\r","\t"],['',' '],$line));
            foreach (explode("\n",wordwrap($text,80,"\n",true)) as $part) $wrap[]=$part;
        }
        $pages=array_chunk($wrap,46);
        $objs=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
        $objs[4]=self::logo();
        $objs[5]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids=[];
        foreach ($pages as $i=>$page) {
            $id=count($objs)+1;
            $kids[]="$id 0 R";
            $stream="q 34 0 0 34 48 776 cm /Logo Do Q\n$ink rg\n".
                "BT /F2 15 Tf $scale Tz 94 795 Td (".$literal($heading).") Tj\n".
                "/F1 9 Tf 100 Tz 0 -17 Td (".$literal($title).") Tj ET\n".
                "$rule RG 48 763 m 547 763 l S\n0.23 0.23 0.23 rg\nBT /F1 10 Tf 48 751 Td 14 TL\n";
            foreach ($page as $line) $stream.='T* ('.strtr($line,['\\'=>'\\\\','('=>'\(',')'=>'\)']).") Tj\n";
            $stream.="ET\n$ink rg\nBT /F1 9 Tf 48 40 Td (".$literal($footer)."    |    ".($i+1).' / '.count($pages).") Tj ET\n";
            $objs[$id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 5 0 R >> /XObject << /Logo 4 0 R >> >> /Contents '.($id+1).' 0 R >>';
            $objs[$id+1]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        $objs[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        $pdf="%PDF-1.4\n";
        $xref="xref\n0 ".(count($objs)+1)."\n0000000000 65535 f \n";
        foreach ($objs as $id=>$obj) {
            $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
            $pdf.="$id 0 obj\n$obj\nendobj\n";
        }
        return $pdf.$xref.'trailer << /Size '.(count($objs)+1)." /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
