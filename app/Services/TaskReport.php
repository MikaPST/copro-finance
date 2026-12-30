<?php
declare(strict_types=1);
namespace CoproFinance;

/** Vue interne des actions. Aucun commentaire, contenu d’étape, lien ou pièce jointe. */
final class TaskReport {
    use ReportDrawing;

    private const COUNTS=['total'=>0,'todo'=>0,'doing'=>0,'done'=>0,'open'=>0,
        'late'=>0,'dueToday'=>0,'week'=>0,'high'=>0,'steps'=>['done'=>0,'total'=>0]];
    private const DELAY='0.693 0.240 0.298', NEXT='0.170 0.384 0.630', FINISHED='0.100 0.490 0.396';
    public const WIDTHS=[23,51,25,17,15,13,35,20,11,12,12,14,13,15,14,22,23,20,14,16,16,16,17,17,28,32];

    private static function countAction(array &$group,array $d,string $today,string $weekEnd): void {
        $group['total']++;
        $group['steps']['done']+=$d['steps']['done'];
        $group['steps']['total']+=$d['steps']['total'];
        if ($d['status']==='Terminé') {
            $group['done']++;
            return;
        }
        $group['open']++;
        $group[$d['status']==='En cours'?'doing':'todo']++;
        if ($d['priority']==='Haute') $group['high']++;
        if (!$d['due']) return;
        if ($d['due']<$today) $group['late']++;
        if ($d['due']===$today) $group['dueToday']++;
        if ($d['due']>=$today && $d['due']<=$weekEnd) $group['week']++;
    }

    private static function dates(?\DateTimeImmutable $clock): array {
        $zone=new \DateTimeZone('Europe/Paris');
        $now=$clock?$clock->setTimezone($zone):new \DateTimeImmutable('now',$zone);
        return [$now->format('Y-m-d'),$now->modify('+7 days')->format('Y-m-d'),$zone];
    }

    /** Même calcul que le rapport du Conseil, seuls les totaux quittent le serveur. */
    public static function publicIndicators(array $tasks,?\DateTimeImmutable $clock=null): array {
        [$today,$weekEnd]=self::dates($clock);
        $all=self::COUNTS;
        $undated=0;
        foreach ($tasks as $task) {
            if (!$task['due']) ++$undated;
            self::countAction($all,$task+['steps'=>self::COUNTS['steps']],$today,$weekEnd);
        }
        return compact('today','undated')+array_intersect_key($all,array_flip(['late','dueToday','week','high']));
    }

    /** Mêmes fenêtres calendaires que taskSummary(). Le jour est fourni par le serveur. */
    public static function summary(array $view,?\DateTimeImmutable $clock=null): array {
        [$today,$weekEnd,$zone]=self::dates($clock);
        $exercise=array_intersect_key($view['exercise'],array_flip(['id','state','start','end']));
        $start=$exercise['start']??'';
        $end=$exercise['end']??'';
        $all=$undated=self::COUNTS;
        $outside=['before'=>0,'after'=>0]+self::COUNTS;
        $months=$owners=$labels=$actions=$priorities=[];
        if ($start && $end && $start<=$end) {
            $date=new \DateTimeImmutable(substr(dateISO($start),0,7).'-01',$zone);
            $last=new \DateTimeImmutable(dateISO($end),$zone);
            while ($date<=$last) {
                $month=$date->format('Y-m');
                $months[$month]=['month'=>$month]+self::COUNTS;
                $date=$date->modify('+1 month');
            }
        }
        foreach ($view['records']['action']??[] as $r) {
            $raw=$r['data'];
            $d=array_intersect_key($raw,array_flip(['title','owner','due','status','priority']))+
                ['owner'=>'','due'=>'','title'=>'','status'=>'À faire','priority'=>'Normale'];
            $owner=$d['owner'];
            if ($owner==='') {
                $d['unassigned']=true;
                $d['owner']='Non attribuée';
            }
            $tags=[];
            foreach (preg_split('/[,;\r\n]+/',$raw['labels']??'') as $tag) {
                $tag=trim(preg_replace('/\s+/u',' ',$tag));
                if ($tag!=='') $tags[mb_strtolower($tag)]??=$tag;
            }
            $d['labels']=array_values($tags);
            $d['steps']=['done'=>0,'total'=>0];
            foreach (preg_split('/[\r\n]+/',$raw['checklist']??'') as $line) {
                $line=trim(preg_replace('/\s+/u',' ',$line));
                if ($line==='') continue;
                $d['steps']['total']++;
                if (preg_match('/^(?:- )?\[[xX]\]/',$line)) $d['steps']['done']++;
            }
            $actions[]=$d;
            if ($d['status']!=='Terminé') $priorities[]=$d;
            self::countAction($all,$d,$today,$weekEnd);
            $owners[$owner]??=['name'=>$d['owner'],'unassigned'=>$owner==='']+self::COUNTS;
            self::countAction($owners[$owner],$d,$today,$weekEnd);
            foreach ($tags as $key=>$name) {
                $labels[$key]??=self::COUNTS;
                $labels[$key]['name']=$name;
                self::countAction($labels[$key],$d,$today,$weekEnd);
            }
            $day=$d['due'];
            if (!$day || !$months) self::countAction($undated,$d,$today,$weekEnd);
            elseif ($day<$start || $day>$end) {
                $outside[$day<$start?'before':'after']++;
                self::countAction($outside,$d,$today,$weekEnd);
            } else self::countAction($months[substr($day,0,7)],$d,$today,$weekEnd);
        }
        $months=array_values($months);
        $byOpen=static fn(array $a,array $b)=>$b['open']<=>$a['open'] ?: $b['late']<=>$a['late'] ?: strnatcasecmp($a['name'],$b['name']);
        usort($owners,$byOpen);
        usort($labels,$byOpen);
        $order=static fn(array $a)=>[match(true){
            $a['due'] && $a['due']<$today=>0,$a['due']===$today=>1,$a['priority']==='Haute'=>2,default=>3
        },$a['due']?:'~',['Haute'=>0,'Normale'=>1,'Basse'=>2][$a['priority']]];
        usort($priorities,static fn(array $a,array $b)=>$order($a)<=>$order($b));
        return $all+compact('exercise','today','weekEnd','start','end','actions','priorities','months','owners','labels','outside','undated');
    }

    /** Un nom saisi reste un nom, même s’il coïncide avec le libellé de remplacement. */
    private static function owner(array $item): string {
        return !empty($item['unassigned'])?I18n::export('Non attribuée'):($item['owner']??$item['name']);
    }

    /** Une seule grille filtrable. Les lignes « Action » ne répètent pas les agrégats. */
    public static function rows(array $s): array {
        $brand=Branding::current();
        $rows=[array_map(I18n::export(...),['Type de ligne','Libellé','Responsable','Échéance','Statut','Priorité','Étiquettes','Rappel',
            'Total','À faire','En cours','Terminées','Ouvertes','En retard','Aujourd’hui','D’ici 7 j inclus','Hautes ouvertes',
            'Étapes cochées','Étapes','Exercice','Début','Fin','Situation au','Rappels au','Diffusion','Résidence'])];
        $suffix=[$s['exercise']['id'],self::date($s['start']),self::date($s['end']),self::date($s['today']),self::date($s['weekEnd']),
            I18n::export('Conseil syndical · Interne'),ExportLocale::residence($brand)];
        $add=static function(string $group,string $name,array $g) use (&$rows,$suffix): void {
            $rows[]=[I18n::export($group),self::label($name),'','','','','','',$g['total'],$g['todo'],$g['doing'],$g['done'],$g['open'],
                $g['late'],$g['dueToday'],$g['week'],$g['high'],$g['steps']['done'],$g['steps']['total'],...$suffix];
        };
        $add('Exercice',I18n::export('Toutes les actions'),$s);
        foreach ($s['months'] as $m) $add('Mois d’échéance',ExportLocale::month($m['month']).' '.substr($m['month'],0,4),$m);
        $out=$s['outside'];
        $add('Hors période',ExportLocale::text('{before} avant · {after} après',['{before}'=>$out['before'],'{after}'=>$out['after']]),$out);
        if ($s['undated']['total']) $add('Sans échéance',I18n::export('Date non renseignée'),$s['undated']);
        foreach ($s['owners'] as $o) $add('Responsable',self::owner($o),$o);
        foreach ($s['labels'] as $l) $add('Étiquette',$l['name'],$l);
        foreach ($s['actions'] as $d) {
            $reminder=match(true) {
                $d['status']==='Terminé'=>'',$d['due']===''=>'Sans échéance',
                $d['due']<$s['today']=>'En retard',$d['due']===$s['today']=>'Aujourd’hui',
                $d['due']<=$s['weekEnd']=>'D’ici 7 jours',default=>'À venir'
            };
            $rows[]=[I18n::export('Action'),self::label($d['title']),self::label(self::owner($d)),self::date($d['due']),I18n::export($d['status']),I18n::export($d['priority']),
                implode(' · ',array_map(self::label(...),$d['labels'])),I18n::export($reminder),...array_fill(0,9,''),
                $d['steps']['done'],$d['steps']['total'],...$suffix];
        }
        return $rows;
    }

    public static function generate(array $s,string $logo): string {
        $r=new self();
        $r->setupPage($s['exercise'],true,$s['today']);
        $r->overview($s);
        if ($s['total']) $r->details($s);
        return $r->pdf($logo);
    }

    private function overview(array $s): void {
        $this->page('Bilan des actions');
        $this->text(38,112,ExportLocale::text('Situation au {date}',['{date}'=>self::date($s['today'])]),15,$this->primary,true,266);
        $range=$s['start']&&$s['end']?self::range($s['start'],$s['end']):I18n::export('Dates à préciser');
        $this->text(557,111,$range,10,self::MUTED,false,245,true);
        $this->rect(38,127,519,85,$this->tint);
        if (!$s['total']) {
            $this->text(54,158,I18n::export('Aucune action sur cet exercice'),16,$this->primary,true);
            $this->text(54,184,I18n::export('Le bilan sera disponible dès la première action enregistrée.'),11,self::MUTED);
            return;
        }
        $this->text(54,150,ExportLocale::text($s['total']>1?'{n} actions sur le tableau':'{n} action sur le tableau',['{n}'=>$s['total']]),12,$this->primary,true,298);
        $this->text(541,150,ExportLocale::text('{n} % terminées',['{n}'=>round(100*$s['done']/$s['total'])]),12,$this->primary,true,180,true);
        $this->rect(54,163,487,8,self::WHITE);
        $this->rect(54,163,487*$s['done']/$s['total'],8,$this->secondary);
        $this->text(54,193,ExportLocale::text('{todo} à faire    /    {doing} en cours    /    {done} terminées',
            ['{todo}'=>$s['todo'],'{doing}'=>$s['doing'],'{done}'=>$s['done']]),10,self::INK,true,288);
        $steps=$s['steps'];
        if ($steps['total']) $this->text(541,193,ExportLocale::text('Étapes cochées · {done} sur {total}',['{done}'=>$steps['done'],'{total}'=>$steps['total']]),10,self::INK,false,178,true);
        foreach ([
            ['En retard',$s['late'],self::DELAY],['Aujourd’hui',$s['dueToday'],self::WARM],['D’ici 7 jours',$s['week'],self::NEXT]
        ] as $i=>[$label,$count,$tone]) {
            $x=38+$i*176;
            $this->rect($x,226,167,61,$this->paper);
            $this->rect($x,226,3,61,$tone);
            $this->text($x+14,245,I18n::export($label),10,self::MUTED,true,147);
            $this->text($x+14,273,(string)$count,21,$tone,true,135);
        }
        $this->text(38,304,ExportLocale::text('Rappels des actions ouvertes. « D’ici 7 jours » inclut les échéances d’aujourd’hui jusqu’au {date}.',
            ['{date}'=>self::date($s['weekEnd'])]),
            9.5,self::MUTED,false,519);
        $this->text(38,338,I18n::export('Échéances par mois'),15,$this->primary,true);
        $this->text(557,337,I18n::export('Statut actuel des actions par mois d’échéance'),10,self::MUTED,false,244,true);
        $this->chart($s['months']);
        $out=$s['outside'];
        $this->text(38,549,I18n::export('Hors période'),10,self::INK,true,90);
        $this->text(132,549,ExportLocale::text('{before} avant le début    /    {after} après la fin',['{before}'=>$out['before'],'{after}'=>$out['after']]),10,self::MUTED,false,267);
        if ($s['undated']['total']) $this->text(557,549,ExportLocale::text('{n} sans échéance',['{n}'=>$s['undated']['total']]),10,self::MUTED,false,150,true);
        $this->rect(38,565,519,0.65,$this->rule);
        $this->text(38,593,I18n::export('À traiter en priorité'),15,$this->primary,true);
        $this->text(557,592,ExportLocale::text('{open} ouvertes, dont {high} en priorité haute',['{open}'=>$s['open'],'{high}'=>$s['high']]),10,self::MUTED,false,280,true);
        if (!$s['open']) $this->text(38,625,I18n::export('Toutes les actions de cet exercice sont terminées.'),11,$this->secondary,true);
        foreach (array_slice($s['priorities'],0,3) as $i=>$d) {
            $y=607+$i*48;
            $late=$d['due'] && $d['due']<$s['today'];
            $tone=$late?self::DELAY:($d['due']===$s['today']?self::WARM:self::NEXT);
            $this->rect(38,$y,519,43,$this->paper);
            $this->rect(38,$y,3,43,$tone);
            $title=$this->wrap(self::label($d['title']),355,11,1)[0];
            $this->text(51,$y+17,$title,11,self::INK,true,358);
            $this->text(51,$y+33,self::label(self::owner($d)),9.5,self::MUTED,false,246);
            $this->text(310,$y+33,I18n::export('Priorité '.mb_strtolower($d['priority'])),9.5,self::MUTED,true,100);
            $this->text(545,$y+17,!$d['due']?I18n::export('Sans échéance'):self::date($d['due']),10,$tone,true,103,true);
            $this->text(545,$y+33,I18n::export($late?'En retard':($d['due']===$s['today']?'Aujourd’hui':$d['status'])),9.5,$tone,false,103,true);
        }
        $this->text(38,770,I18n::export('Détail par responsable et par mois sur les pages suivantes.'),9.5,self::MUTED);
    }

    private function chart(array $months): void {
        if (!$months || count($months)>15) {
            $this->rect(38,352,519,173,$this->paper);
            $this->text(54,393,I18n::export($months?'Exercice long. Consultez le détail mensuel dans les tableaux suivants.':'Dates de l’exercice à compléter.'),11,self::INK,false,486);
            return;
        }
        $x=38;
        foreach ([[self::DELAY,'En retard'],[self::NEXT,'Autres ouvertes'],[self::FINISHED,'Terminées']] as [$tone,$label]) {
            $this->rect($x,356,8,8,$tone);
            $this->text($x+14,364,I18n::export($label),9.5,self::INK,false,91);
            $x+=109;
        }
        $width=519/count($months);
        $bar=min(25,$width-9);
        $max=max(1,...array_column($months,'total'));
        foreach ($months as $i=>$m) {
            $center=38+($i+0.5)*$width;
            $label=ExportLocale::month($m['month']);
            foreach ([[$m['total'],388,10.5,true],[$label,507,9.5,false],[substr($m['month'],0,4),520,8.5,false]] as [$t,$y,$size,$bold]) {
                $w=min($width-3,self::width((string)$t,$size,$bold));
                $this->text($center-$w/2,$y,(string)$t,$size,$bold?self::INK:self::MUTED,$bold,$w);
            }
            $this->rect($center-$bar/2,397,$bar,94,$this->paper);
            $base=491;
            foreach ([[self::FINISHED,$m['done']],[self::NEXT,$m['open']-$m['late']],[self::DELAY,$m['late']]] as [$tone,$count]) {
                $height=94*$count/$max;
                $base-=$height;
                $this->rect($center-$bar/2,$base,$bar,$height,$tone);
            }
        }
        $this->rect(38,491,519,0.65,$this->rule);
    }

    private function details(array $s): void {
        $this->page('Suivi des actions');
        $y=116;
        foreach (['owners'=>'Par responsable','months'=>'Par mois d’échéance','labels'=>'Par étiquette'] as $group=>$title) {
            if (!$s[$group]) continue;
            $rows=[];
            foreach ($s[$group] as $g) {
                $name=$group==='months'?ExportLocale::month($g['month']).' '.substr($g['month'],0,4):self::label($group==='owners'?self::owner($g):$g['name']);
                $rows[]=[$name,(string)$g['total'],(string)$g['open'],(string)$g['late'],(string)$g['done'],
                    $g['steps']['total']?$g['steps']['done'].' / '.$g['steps']['total']:'-'];
            }
            if ($group==='months') {
                foreach (['outside'=>'Hors période','undated'=>'Sans échéance'] as $key=>$name) {
                    $g=$s[$key];
                    if ($g['total']) $rows[]=[I18n::export($name),(string)$g['total'],(string)$g['open'],(string)$g['late'],(string)$g['done'],
                        $g['steps']['total']?$g['steps']['done'].' / '.$g['steps']['total']:'-'];
                }
            }
            if ($y+112>755) {$this->page('Suivi des actions'); $y=116;}
            $this->text(38,$y,I18n::export($title),14,$this->primary,true,218);
            if ($group==='labels') $this->text(557,$y,I18n::export('Une action peut avoir plusieurs étiquettes.'),9.5,self::MUTED,false,289,true);
            $first=['owners'=>'Responsable','months'=>'Échéance','labels'=>'Étiquette'][$group];
            $y=$this->table($y+13,$title,[$first,'Total','Ouvertes','Dont en retard','Terminées','Étapes'],[176,47,63,86,75,72],$rows)+30;
        }
        $finished=array_values(array_filter($s['actions'],static fn($d)=>$d['status']==='Terminé'));
        usort($finished,static fn($a,$b)=>strcmp($a['due'],$b['due']));
        foreach (['Actions ouvertes'=>$s['priorities'],'Actions terminées'=>$finished] as $title=>$items) {
            if (!$items) continue;
            $rows=[];
            foreach ($items as $d) {
                $rows[]=[self::label($d['title']).' · '.self::label(self::owner($d)),$d['due']?self::date($d['due']):'-',
                    I18n::export($d['status']),I18n::export($d['priority']),$d['steps']['total']?$d['steps']['done'].' / '.$d['steps']['total']:'-'];
            }
            $reserve=max(112,47+12*count($this->wrap($rows[0][0],250,9.5)));
            if ($y+$reserve>755) {$this->page('Suivi des actions'); $y=116;}
            $this->text(38,$y,I18n::export($title),14,$this->primary,true,218);
            $y=$this->table($y+13,$title,['Action et responsable','Échéance','Statut','Priorité','Étapes'],[264,72,65,57,61],$rows)+30;
        }
    }
}
