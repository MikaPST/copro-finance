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
    /** Filtrer sur les identifiants internes avant de traduire les noms de modules. */
    public static function rows(array $view,array $excluded=[]): array {
        $rows=[array_map(I18n::export(...),['Module','Libellé','Poste','Montant EUR','Date','Source','Détail'])];
        $totals=Finance::totals($view);
        foreach ($totals['byCategory'] as $line) {
            foreach (Finance::VERSIONS as $i=>$label) {
                $value=$line['values'][$i];
                if ($value===null || isset($totals['aliases'][$i])) continue;
                if ($i===0 && isset($totals['evidence']['initialVote'])) $label='Initial voté';
                if ($i===2 && isset($totals['evidence']['revisionVote'])) $label='Révisé voté';
                if ($i===4 && isset($totals['evidence']['voteInitial'])) $label='Initial voté';
                if ($i===3 && isset($totals['evidence']['proposalVote'])) $label='Initial voté';
                $rows[]=[I18n::export('Synthèse'),I18n::export($label),$line['category'],ExportLocale::cell($value),'',I18n::export('Synthèse du dossier'),''];
            }
        }
        $modules=['question'=>'Question','action'=>'Action','check'=>'Contrôle','meeting'=>'Réunion','comment'=>'Commentaire interne',
            'contract'=>'Contrat','price'=>'Tarif','work'=>'Chantier','quote'=>'Devis','saving'=>'Économie','assembly'=>'Point d’AG',
            'budget'=>'Budget','expense'=>'Dépense','document'=>'Document'];
        $schema=Records::schema();
        foreach ($view['records'] as $kind=>$records) {
            if (in_array($kind,$excluded,true)) continue;
            foreach ($records as $r) {
                $d=$r['data'];
                $details=[];
                foreach ($d as $k=>$v) {
                    if ($k==='references') {
                        foreach ($v as $ref) $details[]=ExportLocale::text('Pièce {document} p. {page}',
                            ['{document}'=>$ref['document'],'{page}'=>$ref['page']]);
                        continue;
                    }
                    if (!isset($schema[$kind][$k]) || in_array($k,['amount','title','category','date','source','share'],true)) continue;
                    [$label,$type]=$schema[$kind][$k];
                    $value=match (true) {
                        is_bool($v)=>I18n::export($v?'Oui':'Non'),
                        is_array($type)=>I18n::export($v),
                        $type==='date'=>ExportLocale::date($v),
                        default=>$v
                    };
                    $details[]=I18n::export($label).' '.$value;
                }
                $rows[]=[I18n::export($modules[$kind]),$d['title']??$d['supplier']??I18n::export($d['version']??''),
                    $d['category']??'',isset($d['amount'])?ExportLocale::cell($d['amount']):'',ExportLocale::date($d['date']??''),
                    $d['source']??'',implode(' · ',$details)];
            }
        }
        if (!in_array('review',$excluded,true)) {
            foreach ($view['fields'] as $key=>$f) {
                $value=$f['value'];
                if (is_bool($value)) $value=I18n::export($value?'Oui':'Non');
                elseif (str_ends_with($key,':status')) $value=I18n::export($value);
                $parts=explode(':',$key,2);
                $label=match (true) {
                    $key==='general'=>I18n::export('Notes générales'),
                    $parts[0]==='doc' && ctype_digit($parts[1])=>I18n::export('Document').' '.((int)$parts[1]+1),
                    default=>$parts[0].' · '.I18n::export(['status'=>'Statut','answer'=>'Réponse','notes'=>'Notes internes'][$parts[1]])
                };
                $rows[]=[I18n::export('Revue'),$label,'','','','',$value];
            }
            foreach ($view['initial']['items'] as $item) $rows[]=[I18n::export('Analyse'),$item['title'],$item['category'],'','',$item['source']??'',$item['finding'].' · '.$item['question']];
        }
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
        $day=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $brand=Branding::current();
        $title=$year.' · '.I18n::export($view['exercise']['state']).' · '.I18n::export($scope).' · '.ExportLocale::date($day);
        $exportTitle=$title.' · '.$brand['name'].' · '.ExportLocale::residence($brand);
        if (in_array($format,['csv','xlsx','zip'],true)) $rows=self::rows($view);
        if ($format==='json' || $format==='zip') {
            // Le dossier JSON réimportable garde son contrat, y compris les statuts et métadonnées historiques.
            $legacyTitle=$year.' · '.$view['exercise']['state'].' · '.$scope.' · '.implode('/',array_reverse(explode('-',$day)))
                .' · '.$brand['name'].' · '.$brand['residence'];
            $extra=isset($view['financialSummary'])?['financialSummary'=>$view['financialSummary']]:[];
            $json=encode(array_replace(self::effective($view),['exercise'=>$view['exercise'],'records'=>$view['records'],
                'fields'=>$view['fields'],'export'=>$legacyTitle],$extra));
        }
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
                $lines=[$view['exercise']['title'],$view['initial']['summary']??'',ExportLocale::origin($totals['origin']),I18n::export('Nature du réalisé').' · '.I18n::export($view['exercise']['actual_status'])];
                foreach (['Budget initial','Réalisé','Budget révisé','Budget proposé','Budget voté'] as $i=>$k) {
                    $v=$totals['budgets'][$i];
                    $missing=match(true) {
                        $i===2 && isset($totals['evidence']['noRevision'])=>'Aucune révision identifiée',
                        $i===3 && isset($totals['evidence']['proposalOptions'])=>'Plusieurs estimations',
                        default=>'Non renseigné'
                    };
                    $lines[]=I18n::export($k).'   '.($v===null?I18n::export($missing):ExportLocale::money($v,false,'EUR'));
                }
                if (isset($totals['evidence']['noWorks'])) $lines[]=I18n::export('Travaux hors budget courant').'   '.I18n::export('Sans objet');
                $lines[]=I18n::export('Budget de référence').' · '.I18n::export($totals['referenceVersion']??'Absent');
                if ($totals['delta']!==null) $lines[]=I18n::export('Écart').' · '.ExportLocale::money($totals['delta'],false,'EUR')
                    .' · '.($totals['percent']===null?I18n::export('Taux non applicable'):ExportLocale::rate((float)str_replace(',','.',$totals['percent'])));
                $topics=$view['initial']['items'];
                $names=[];
                foreach ($view['records']['document']??[] as $r) $names[$r['id']]=$r['data']['title'];
                foreach ($view['records']['question']??[] as $r) $topics[]=$r['data']+['id'=>$r['id']];
                foreach ($topics as $q) {
                    $f=$view['fields'];$id=$q['id'];
                    array_push($lines,'',$q['title'].' · '.I18n::export($f[$id.':status']['value']),$q['finding']??'',$q['question']??'',
                        I18n::export('Réponse').' · '.$f[$id.':answer']['value'],I18n::export('Source').' · '.($q['source']??I18n::export('à préciser')));
                    foreach ($q['references']??[] as $ref) {
                        $name=$names[$ref['document']??'']??$ref['label']??$ref['file'];
                        $lines[]=I18n::export('Pièce').' · '.$name.(isset($ref['page'])?' · '.I18n::export('p.').' '.$ref['page']:'');
                    }
                    if ($format==='minutes' && isset($f[$id.':notes'])) $lines[]=I18n::export('Notes internes').' · '.$f[$id.':notes']['value'];
                }
                if ($format==='minutes') foreach ($view['initial']['documents']??[] as $i=>$text) $lines[]=I18n::export($view['fields']['doc:'.$i]['value']?'Reçu':'Attendu').' · '.$text;
                if ($format==='minutes' && isset($view['fields']['general'])) $lines[]=I18n::export('Notes générales').' · '.$view['fields']['general']['value'];
                $excluded=['review','question'];
                if ($format!=='minutes') array_push($excluded,'meeting','comment');
                foreach (array_slice(self::rows($view,$excluded),1) as $row) {
                    $lines[]=implode(' · ',array_filter($row,fn($v)=>$v!==''));
                }
                $body=self::pdf(I18n::export($label),$title,$lines);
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
        $footer=mb_strimwidth(ExportLocale::residence($brand),0,72,'…','UTF-8');
        $ink=self::pdfColor($brand['primary']);
        $rule=self::pdfColor($brand['accent']);
        $wrap=[];
        foreach ($lines as $line) {
            $text=iconv('UTF-8','Windows-1252//TRANSLIT',str_replace(["\r","\t"],['',' '],$line));
            foreach (explode("\n",wordwrap($text,80,"\n",true)) as $part) $wrap[]=$part;
        }
        $pages=array_chunk($wrap,46);
        $objs=[1=>'<< /Type /Catalog /Lang ('.ExportLocale::language().') /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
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
