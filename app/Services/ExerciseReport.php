<?php
declare(strict_types=1);
namespace CoproFinance;

/** Bilan A4 construit uniquement à partir de la vue autorisée par le portail. */
final class ExerciseReport {
    use ReportDrawing;
    private array $months=[], $values=[], $works=[], $sources=[];
    private array $totals;
    private int $currentRows=0, $workRows=0;

    public static function generate(array $view,bool $internal,string $logo): string {
        ensure($internal || $view['exercise']['state']==='Publié','Publication indisponible',403);
        $report=new self($view,$internal);
        $report->overview();
        $next=$report->breakdown();
        if ($report->values['residence']!==null) {
            $report->electricity();
            $next=null;
        }
        if ($report->sources) $report->references($next);
        return $report->pdf($logo);
    }

    private function __construct(array $view,private bool $internal) {
        $this->setupPage($view['exercise'],$internal);
        $t=$this->totals=Finance::totals($view);
        $records=$view['records'];
        $this->collectSources($records,$t['evidence']);

        // Même périmètre que profile() et monthly() dans dashboard-model.js.
        $planned=$comparable=$over=[];
        foreach ($t['byCategory'] as $row) {
            $budget=$t['referenceIndex']===null?null:$row['values'][$t['referenceIndex']];
            if ($budget!==null) $planned[]=$budget;
            if ($row['delta']!==null) $comparable[]=$row['delta'];
            if ($row['delta']>0) $over[]=$row['delta'];
        }
        rsort($planned,SORT_NUMERIC);
        $activity=$t['collective']??Finance::activity($records);
        $workBudget=$activity['workBudget'];
        foreach ($records['work']??[] as $r) {
            $d=$r['data'];
            $amount=in_array($d['status'],['Voté','En cours','Terminé'],true)?($d['amount']??null):null;
            $this->works[$r['id']]=[$d['title']??I18n::export('Chantier'),I18n::export($d['status']),$amount,$t['projects'][$r['id']]??null];
        }
        foreach ($t['projects'] as $id=>$spent) $this->works[$id]??=[I18n::export('Chantier sans fiche'),'-',null,$spent];
        [$initial,$actual,$revised,$proposed,$voted]=$t['budgets'];
        $reference=$t['referenceAmount'];
        $this->values=compact('initial','actual','revised','proposed','voted','reference','workBudget')+[
            'variance'=>$t['delta'],'execution'=>$reference && $actual!==null?$actual/$reference*100:null,
            'funded'=>$planned?count(array_filter($planned,fn($n)=>$n>0)):null,
            'concentration'=>$planned && $reference>0?array_sum(array_slice($planned,0,3))/$reference*100:null,
            'over'=>$comparable?count($over):null,'excess'=>$comparable?array_sum($over):null,
            'revision'=>Finance::variance($revised,$initial)['delta'],'works'=>$t['works'],
            'before'=>null,'net'=>null,'residence'=>null
        ];
        $this->currentRows=$activity['entries'];
        $this->workRows=$activity['workEntries'];
        foreach ($activity['months'] as $month=>$values) {
            if (!isset($values['residence'])) continue;
            $this->months[$month]=$values;
            foreach (['before','net','residence'] as $key) {
                if (isset($values[$key])) $this->values[$key]=($this->values[$key]??0)+$values[$key];
            }
        }
    }

    private static function euros(?int $cents,bool $signed=false): string {
        return ExportLocale::money($cents,$signed);
    }
    private static function rate(?float $n,bool $signed=false): string {
        return ExportLocale::rate($n,$signed);
    }
    private function overview(): void {
        $e=$this->exercise;
        $t=$this->totals;
        $v=$this->values;
        $proof=$t['evidence'];
        $explanations=[];
        if (isset($proof['noRevision'])) $explanations+=['revised'=>'Aucune révision identifiée','revision'=>'Sans objet'];
        if (isset($proof['proposalOptions'])) $explanations['proposed']='Plusieurs estimations';
        if (isset($proof['noWorks'])) $explanations+=['workBudget'=>'Sans objet','works'=>'Sans objet'];
        $calculated=count(array_filter($v,fn($n)=>$n!==null));
        $justified=count($explanations);
        $missing=count($v)-$calculated-$justified;
        $this->page('Bilan d’exercice');
        $dates=!empty($e['start']) && !empty($e['end'])?self::range($e['start'],$e['end']):I18n::export('Dates à préciser');
        $title=self::label($e['title']??'')?:I18n::export('Exercice').' '.$e['id'];
        $this->text(38,109,$this->wrap($title,300,14,1)[0],14,$this->primary,true,342);
        $this->text(557,109,$dates,10,self::MUTED,true,163,true);
        $scope=self::label($e['scope']??'')?:I18n::export('à préciser');
        foreach ($this->wrap(I18n::export('Périmètre').' · '.$scope,519,9.5,2) as $i=>$line) $this->text(38,127+12*$i,$line,9.5,self::MUTED,false,519);

        $this->rect(38,153,519,126,$this->tint);
        $this->text(52,174,mb_strtoupper(I18n::export('Charges courantes')),9,$this->secondary,true);
        $status=$v['actual']===null?'Réalisé absent':match($e['actual_status']??''){
            'Approuvé'=>'Réalisé approuvé','Partiel'=>'Réalisé partiel',default=>'Réalisé à vérifier'
        };
        $this->text(543,174,I18n::export($status),10,$this->primary,true,210,true);
        $reference=I18n::export($t['referenceVersion']??'');
        $amounts=['reference'=>I18n::export('Budget de référence').($reference?' · '.mb_strtolower($reference):''),
            'actual'=>I18n::export('Dépenses'),'variance'=>I18n::export('Écart au budget')];
        $x=52;
        foreach ($amounts as $key=>$label) {
            $n=$v[$key];
            $this->text($x,196,$label,9.5,self::MUTED,false,155);
            $ink=$key==='variance' && $n>0?self::WARM:$this->primary;
            $this->text($x,217,$n===null?I18n::export('À compléter'):self::euros($n,$key==='variance'),$n===null?14:18,$ink,true,155);
            $x+=169;
        }
        $rate=$v['execution'];
        $this->text(52,241,I18n::export('Budget consommé'),10,$this->primary,true,99);
        $this->text(155,241,$rate===null?I18n::export($v['reference']===0?'Budget nul, taux non défini':'À compléter'):self::rate($rate),10,$this->primary,true,$rate===null?202:98);
        if ($rate!==null && $rate>=0) {
            $width=284*100/max(100,$rate);
            $this->rect(259,234,284,6,self::WHITE);
            $this->rect(259,234,$width*min(1,$rate/100),6,$this->secondary);
            if ($rate>100) $this->rect(259+$width,234,284-$width,6,self::WARM);
        }
        $line=match(true) {
            $v['reference']===null=>'Il manque le budget de référence pour calculer l’écart. Une proposition seule ne suffit pas.',
            $v['actual']===null=>'Les dépenses de cet exercice restent à renseigner. Aucun écart ne peut être calculé.',
            !$this->internal&&($e['actual_status']??'')!=='Approuvé'=>'L’écart porte uniquement sur les montants publiés. Il peut évoluer à la prochaine publication.',
            ($e['actual_status']??'')==='Partiel'=>'Les dépenses sont partielles. L’écart évoluera à mesure que le Conseil intégrera les écritures.',
            $v['variance']>0=>'Les dépenses dépassent le budget de {amount}.',
            $v['variance']<0=>'Les dépenses sont inférieures au budget de {amount}.',
            default=>'Les dépenses correspondent au budget de référence.'
        };
        $this->text(52,263,ExportLocale::text($line,['{amount}'=>self::euros(abs($v['variance']??0))]),10,self::INK,false,491);
        $this->text(38,308,I18n::export('18 indicateurs financiers'),15,$this->primary,true,223);
        $counts=ExportLocale::text($calculated>1?'{n} calculés':'{n} calculé',['{n}'=>$calculated]).'   ·   '
            .ExportLocale::text($justified>1?'{n} justifiés':'{n} justifié',['{n}'=>$justified]).'   ·   '
            .ExportLocale::text('{n} à compléter',['{n}'=>$missing]);
        $this->text(557,308,$counts,9.5,self::MUTED,true,285,true);
        $groups=[
            'Répartition par poste'=>[
                'funded'=>['Postes budgétés','Postes dont le budget est strictement positif.'],
                'concentration'=>['Part des 3 premiers','Part du budget affectée aux trois principaux postes.'],
                'over'=>['Postes en dépassement','Postes comparables dont les dépenses dépassent le budget.'],
                'excess'=>['Dépassements cumulés','Somme des seuls écarts positifs par poste.']
            ],
            'Versions du budget'=>[
                'initial'=>['Budget initial',isset($proof['originalBudget'])?'Total du premier vote, sans ventilation par poste.':'Montant de départ de l’exercice.'],
                'voted'=>['Budget voté',match(true) {
                    isset($proof['revisionVote'])=>'Le vote confirme le budget révisé.',
                    isset($proof['initialVote']),isset($proof['voteInitial'])=>'Le vote confirme le budget initial.',
                    isset($proof['proposalVote'])=>'Le projet a été adopté sans modification.',
                    default=>'Montant adopté en assemblée générale.'
                }],
                'proposed'=>['Budget proposé',isset($proof['proposalOptions'])?'Les pièces présentent plusieurs hypothèses.':'Projet présenté en assemblée générale.'],
                'revised'=>['Budget révisé',isset($proof['noRevision'])?'Les pièces ne font état d’aucune révision.':'Montant après révision du budget de départ.'],
                'revision'=>['Révision du budget',isset($proof['noRevision'])?'Aucun budget révisé à comparer.':'Budget révisé moins budget initial.']
            ],
            'Électricité'=>[
                'before'=>['Parking avant répartition','Avant réaffectation aux garages individuels.'],
                'net'=>['Parking net','Après réaffectation aux garages individuels.'],
                'residence'=>['Résidence, parking inclus','Ensemble des écritures d’électricité, parking net inclus.']
            ],
            'Travaux hors charges courantes'=>[
                'workBudget'=>['Travaux · budget voté',isset($proof['noWorks'])?'Absence de travaux justifiée.':'Chantiers votés, en cours ou terminés.'],
                'works'=>['Travaux · dépenses',isset($proof['noWorks'])?'Absence de travaux justifiée.':'Dépenses rattachées aux chantiers.']
            ]
        ];
        $needs=['funded'=>'Budget détaillé par poste.','concentration'=>'Budget positif et détaillé par poste.',
            'over'=>'Budget et dépenses sur les mêmes postes.','excess'=>'Budget et dépenses sur les mêmes postes.',
            'initial'=>'Budget de départ.','voted'=>'Vote et montant du budget adopté.','proposed'=>'Projet de budget.',
            'revised'=>'Budget révisé ou justificatif d’absence de révision.','revision'=>'Budget initial et budget révisé.',
            'before'=>'Écritures du parking avant répartition.','net'=>'Écritures du parking.',
            'residence'=>'Relevé ou factures d’électricité.','workBudget'=>'Vote des travaux ou justificatif de leur absence.',
            'works'=>'Dépenses affectées aux chantiers.'];
        $y=323;
        foreach ($groups as $title=>$items) {
            $this->rect(38,$y,519,21,$this->tint);
            $this->text(46,$y+14,I18n::export($title),10.5,$this->primary,true);
            $y+=21;
            foreach ($items as $key=>[$name,$hint]) {
                $n=$v[$key];
                $value=match(true) {
                    $n===null=>I18n::export($explanations[$key]??'À compléter'),
                    $key==='concentration'=>self::rate($n),
                    $key==='funded',$key==='over'=>(string)$n,
                    default=>self::euros($n,$key==='revision')
                };
                $waiting=$n===null && !isset($explanations[$key]);
                $this->text(46,$y+14,I18n::export($name),9.7,self::INK,false,131);
                $this->text(290,$y+14,$value,9.7,$waiting?self::WARM:$this->primary,true,109,true);
                $this->text(305,$y+14,I18n::export($waiting?$needs[$key]:$hint),9,self::MUTED,false,245);
                $y+=21;
                $this->rect(38,$y,519,0.5,$this->rule);
            }
            $y+=6;
        }
        $count=count($this->sources);
        $activity=I18n::export('Écritures courantes').' · '.$this->currentRows.'       '.I18n::export('Écritures de travaux')
            .' · '.$this->workRows.'       '.I18n::export('PDF cités').' · '.$count;
        $this->text(38,734,$activity,9.5,$this->primary,true,519);
        $origin=$t['categories']?'Dépenses courantes hors provisions et travaux.':($v['actual']===null?'Dépenses courantes à renseigner.':'Dépenses issues de la synthèse initiale.');
        $this->text(38,751,I18n::export($origin).' '.I18n::export('Les versions du budget ne s’additionnent pas.'),9.5,self::INK,false,519);
        $this->text(38,768,I18n::export('Un zéro est une valeur renseignée. Une donnée absente ne participe pas aux calculs.'),9.5,self::MUTED,false,519);
    }

    private function breakdown(): ?int {
        $t=$this->totals;
        $v=$this->values;
        $index=$t['referenceIndex'];
        $rows=[];
        $highest=null;
        foreach ($t['byCategory'] as $r) {
            $budget=$index===null?null:$r['values'][$index];
            $actual=$r['values'][1];
            if ($budget===null && $actual===null) continue;
            if ($r['delta']>($highest['delta']??0)) $highest=$r;
            $rows[]=[self::label($r['category'])?:I18n::export('Poste'),self::euros($budget),self::euros($actual),self::euros($r['delta'],true),
                $r['delta']!==null && $budget===0?'N/A':self::rate($r['percent']===null?null:$r['delta']/$budget*100,true)];
        }
        $hasWorks=$this->works || $v['workBudget']!==null || $v['works']!==null;
        if (!$rows && !$hasWorks) return null;
        $y=108;
        if ($rows) {
            $this->page('Écarts par poste');
            $ref=I18n::export($t['referenceVersion']??'absent');
            $this->text(38,111,I18n::export('Budget de référence').' · '.$ref,14,$this->primary,true);
            $this->text(38,131,I18n::export('L’écart mesure les dépenses moins le budget. Un montant positif indique un dépassement.'),10,self::INK,false,519);
            $this->text(38,147,I18n::export('Un tiret indique une donnée absente. Avec un budget nul, le taux ne s’applique pas (N/A).'),10,self::MUTED,false,519);
            $total=[I18n::export('Charges courantes'),self::euros($v['reference']),self::euros($v['actual']),self::euros($v['variance'],true),
                $v['variance']!==null && $v['reference']===0?'N/A':self::rate($t['percent']===null?null:$v['variance']/$v['reference']*100,true)];
            $y=$this->table(164,'Écarts par poste',['Poste','Budget','Dépenses','Écart','Écart (%)'],[185,89,89,89,67],$rows,$total,3);
            $this->text(38,$y+17,I18n::export('Le total reprend les montants disponibles. Les écarts par poste nécessitent les deux montants sur un même poste.'),9,self::MUTED,false,519);
            if ($highest && $y<=724) {
                $label=self::label($highest['category'])?:I18n::export('Poste');
                $this->text(38,$y+31,I18n::export('Plus fort dépassement').' · '.$this->wrap($label,235,9.5,1)[0].' · '.self::euros($highest['delta'],true),9.5,self::WARM,true,519);
                $y+=12;
            }
            $y+=45;
        }
        if (!$hasWorks) return $y;
        if (!$rows || $y>624) {
            $this->page('Travaux hors charges courantes');
            $y=111;
        }
        $this->text(38,$y,I18n::export('Budget et dépenses de travaux'),14,$this->primary,true);
        $this->text(38,$y+18,I18n::export('Ces montants sont isolés des charges courantes. Un vote seul ne confirme aucune dépense.'),10,self::INK,false,519);
        $workRows=[];
        if ($this->internal) {
            foreach ($this->works as [$name,$state,$budget,$actual]) {
                $workRows[]=[self::label($name),$state,self::euros($budget),self::euros($actual)];
            }
        }
        if (!$workRows) return 32+$this->table($y+34,'Travaux hors charges courantes',['Périmètre','Budget voté','Dépenses'],[259,130,130],
            [],[I18n::export('Total des travaux'),self::euros($v['workBudget']),self::euros($v['works'])]);
        return 32+$this->table($y+34,'Travaux hors charges courantes',['Chantier','État','Budget voté','Dépenses'],[219,80,110,110],
            $workRows,[I18n::export('Total des travaux'),'',self::euros($v['workBudget']),self::euros($v['works'])]);
    }

    private function electricity(): void {
        $e=$this->exercise;
        if (!empty($e['start']) && !empty($e['end'])) {
            $month=new \DateTimeImmutable(substr($e['start'],0,7).'-01');
            $last=substr($e['end'],0,7);
            while ($month->format('Y-m')<=$last) {
                $this->months[$month->format('Y-m')]??=[];
                if ($month->format('Y-m')===$last) break;
                $month=$month->modify('+1 month');
            }
        }
        ksort($this->months);
        $v=$this->values;
        $shares=array_column($this->months,'garages');
        $total=[I18n::export('Total de l’exercice'),self::euros($v['before']),self::euros($shares?array_sum($shares):null,true),
            self::euros($v['net']),self::euros($v['residence'])];
        $chunks=array_chunk($this->months,12,true);
        foreach ($chunks as $i=>$months) {
            $this->page('Électricité par mois',$i>0);
            $this->text(38,112,I18n::export('Parking et résidence'),15,$this->primary,true);
            $this->text(38,132,I18n::export('Les montants suivent la date de l’écriture comptable. La consommation peut concerner un autre mois.'),10,self::INK,false,519);
            $this->chart($months);
            $rows=[];
            foreach ($months as $key=>$m) {
                $name=$key==='sans date'?I18n::export('Sans date'):ucfirst(ExportLocale::month($key)).' '.substr($key,0,4);
                $rows[]=[$name,self::euros($m['before']??null),self::euros($m['garages']??null,true),
                    self::euros($m['net']??null),self::euros($m['residence']??null)];
            }
            $y=$this->table(365,'Électricité par mois',['Mois','Parking avant','Part des garages','Parking net','Résidence'],
                [106,101,108,100,104],$rows,$i===array_key_last($chunks)?$total:null);
            $this->text(38,$y+23,I18n::export('Le parking net inclut les réaffectations aux garages, avec leur signe. La résidence inclut déjà le parking net.'),9.5,self::INK,false,519);
            $this->text(38,$y+41,I18n::export('Un tiret signale un mois sans écriture sur ce périmètre. Un avoir peut rendre le montant mensuel négatif.'),9.5,self::MUTED,false,519);
        }
    }

    private function chart(array $months): void {
        $series=['before'=>['Parking avant répartition','0.812 0.553 0.294'],'net'=>['Parking net',$this->primary],
            'residence'=>['Résidence, parking inclus',$this->seriesColor]];
        $min=$max=0;
        $x=52;
        foreach ($series as $key=>[$label,$color]) {
            $this->rect($x,157,9,9,$color);
            $this->text($x+15,165,I18n::export($label),9.5,self::INK,false,147);
            $x+=169;
            foreach (array_column($months,$key) as $amount) {
                $min=min($min,$amount);
                $max=max($max,$amount);
            }
        }
        $factor=126/max(1,$max-$min);
        $zero=190+$max*$factor;
        $ticks=[0];
        if ($max*$factor>15) $ticks[]=$max;
        if (-$min*$factor>15) $ticks[]=$min;
        foreach ($ticks as $tick) {
            $top=$zero-$tick*$factor;
            $this->text(104,$top+3,self::euros($tick),8.5,self::MUTED,false,66,true);
            $this->rect(111,$top,446,$tick===0?1:0.5,$tick===0?self::MUTED:$this->rule);
        }
        $step=446/count($months);
        $x=111+$step/2;
        foreach ($months as $key=>$m) {
            $label=$key==='sans date'?I18n::export('S. d.'):substr($key,5,2).(I18n::code()==='de'?'.':'/').substr($key,2,2);
            $this->text($x-11,337,$label,8.5,self::MUTED);
            $left=$x-12;
            foreach ($series as $name=>[, $color]) {
                $height=($m[$name]??0)*$factor;
                $this->rect($left,$zero-max(0,$height),7,abs($height),$color);
                $left+=8.5;
            }
            $x+=$step;
        }
    }

    /** Seulement la version visible. Les numéros de page des originaux ne sont jamais repris. */
    private function collectSources(array $records,array $proof): void {
        $documents=[];
        foreach ($records['document']??[] as $r) {
            $d=$r['data'];
            if (empty($d['file']) || in_array($d['file'],$d['restrictedFiles']??[],true)) continue;
            $documents[$r['id']]=$d;
        }
        if (!$documents) return;
        $add=function(array $line,string $topic) use ($documents): void {
            $refs=$line['references']??[];
            if (!empty($line['document']) && !$refs) $refs[]=['document'=>$line['document'],'page'=>$line['page']??null];
            foreach ($refs as $ref) {
                $id=$ref['document']??'';
                $d=$documents[$id]??null;
                if (!$d || (isset($ref['file']) && $ref['file']!==$d['file'])) continue;
                $page=$ref['page']??null;
                $page=is_int($page) && $page>0?$page:0;
                $title=$this->internal?self::label($d['title']??''):'';
                if (!$title) $title=!empty($d['date'])?ExportLocale::text('Pièce collective du {date}',['{date}'=>self::date($d['date'])]):I18n::export('Pièce collective');
                $this->sources[$id]['title']=$title;
                $this->sources[$id]['topics'][$topic][$page]=true;
            }
        };
        foreach ($records['budget']??[] as $r) $add($r['data'],'Budget '.mb_strtolower($r['data']['version']));
        foreach ($records['expense']??[] as $r) {
            $d=$r['data'];
            if ($d['type']==='Provision') continue;
            if (!empty($d['work'])) {$add($d,'Dépenses de travaux'); continue;}
            $add($d,'Charges courantes');
            $power=Finance::power($d);
            if ($power) $add($d,'Électricité de la résidence');
            if ($power==='parking') $add($d,empty($d['garageShare'])?'Électricité du parking':'Part des garages');
        }
        foreach ($records['work']??[] as $r) {
            $d=$r['data'];
            if (isset($d['amount']) && in_array($d['status'],['Voté','En cours','Terminé'],true)) $add($d,'Budget des travaux');
        }
        $labels=['initialVote'=>'Vote du budget initial','voteInitial'=>'Budget initial voté','proposalVote'=>'Vote du projet',
            'proposalInitial'=>'Projet et budget initial','revisionVote'=>'Vote du budget révisé','voteProposal'=>'Projet adopté',
            'revisionProposal'=>'Projet de révision','noRevision'=>'Absence de révision','noWorks'=>'Absence de travaux',
            'proposalOptions'=>'Estimations du budget','accountsApproval'=>'Approbation des comptes','originalBudget'=>'Total initial voté'];
        foreach ($proof as $key=>$fact) $add($fact,$labels[$key]);
    }

    private function references(?int $top): void {
        $rows=[];
        foreach ($this->sources as $source) {
            foreach ($source['topics'] as $label=>$set) {
                unset($set[0]);
                $pages=array_keys($set);
                sort($pages,SORT_NUMERIC);
                $ranges=[];
                for ($i=0;$i<count($pages);$i++) {
                    $first=$pages[$i];
                    while (($pages[$i+1]??null)===$pages[$i]+1) $i++;
                    $ranges[]=$pages[$i]===$first?(string)$first:ExportLocale::text('{first} à {last}',['{first}'=>$first,'{last}'=>$pages[$i]]);
                }
                $lines=$this->wrap($ranges?I18n::export('p.').' '.implode(', ',$ranges):I18n::export('Page non précisée'),112,9.5);
                foreach ($lines as $k=>$line) $rows[]=[$k===0?$source['title']:I18n::export('Suite'),I18n::export($label),$line];
            }
        }
        $height=0;
        foreach ($rows as $row) $height+=10+12*count($this->wrap($row[0],231,9.5));
        if ($top===null || $top+84+$height>755) {
            $this->page('Sources et repères');
            $top=111;
        }
        $this->text(38,$top,I18n::export('Pièces justificatives'),15,$this->primary,true);
        $this->text(38,$top+21,I18n::export('Les pages sont numérotées à partir de la première page de la version accessible dans le dossier.'),10,self::INK,false,519);
        $this->text(38,$top+38,I18n::export('Une même écriture peut justifier plusieurs indicateurs. Elle ne compte qu’une fois dans les dépenses.'),9.5,self::MUTED,false,519);
        $y=$this->table($top+60,'Sources et repères',['Document','Rubrique','Pages du PDF'],[245,148,126],$rows);
        $this->calculations($y+34);
    }

    private function calculations(int $y): void {
        $v=$this->values;
        $rows=[];
        $operand=static fn(int $amount)=>$amount<0?'('.self::euros($amount).')':self::euros($amount);
        if ($v['variance']!==null) $rows['Écart au budget']=[
            'Dépenses moins budget de référence',$operand($v['actual']).' - '.$operand($v['reference']).' = '.self::euros($v['variance'],true)];
        if ($v['execution']!==null) $rows['Budget consommé']=[
            'Dépenses divisées par le budget',$operand($v['actual']).' / '.$operand($v['reference']).' = '.self::rate($v['execution'])];
        if ($v['revision']!==null) $rows['Révision du budget']=[
            'Budget révisé moins budget initial',$operand($v['revised']).' - '.$operand($v['initial']).' = '.self::euros($v['revision'],true)];
        $transfers=array_column($this->months,'garages');
        if ($transfers && $v['before']!==null) $rows['Parking net']=[
            'Parking avant répartition et part des garages',$operand($v['before']).' + '.$operand(array_sum($transfers)).' = '.self::euros($v['net'])];
        if (!$rows || $y+20+count($rows)*47>770) return;
        $this->text(38,$y,I18n::export('Détail des calculs'),14,$this->primary,true);
        $y+=14;
        foreach ($rows as $label=>[$hint,$formula]) {
            $this->rect(38,$y,519,43,$this->paper);
            $this->text(49,$y+17,I18n::export($label),10,$this->primary,true,222);
            $this->text(49,$y+32,I18n::export($hint),9,self::MUTED,false,222);
            $this->text(546,$y+25,$formula,11,$this->primary,true,268,true);
            $y+=47;
        }
    }

}

/** Présentation A4 commune aux bilans d’exercice et d’actions. */
trait ReportDrawing {
    private string $primary='0.063 0.247 0.212', $secondary='0.063 0.435 0.333', $tint='0.898 0.957 0.925';
    private const INK='0.118 0.204 0.188', MUTED='0.286 0.380 0.357';
    private string $paper='0.969 0.98 0.973', $highlight='1 0.843 0.635', $rule='0.826 0.878 0.855', $seriesColor='0.188 0.612 0.537';
    private array $brand;
    private const WARM='0.643 0.267 0.122', WHITE='1 1 1';
    private array $pages=[], $exercise;
    private string $stream='', $scope, $edition;

    private function setupPage(array $exercise,bool $internal,?string $asOf=null): void {
        $this->brand=$brand=Branding::current();
        if ($brand['theme']!=='foret') {
            $this->primary=Exports::pdfColor($brand['primary']);
            $this->secondary=Exports::pdfColor($brand['secondary']);
            $this->highlight=Exports::pdfColor($brand['accent']);
            $this->rule=Exports::pdfColor($brand['secondary'],0.80);
            $this->tint=Exports::pdfColor($brand['secondary'],0.92);
            $this->paper=Exports::pdfColor($brand['secondary'],0.97);
            $this->seriesColor=Exports::pdfColor($brand['secondary'],0.28);
        }
        $this->exercise=$exercise;
        $this->edition=self::date($asOf??(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Paris')))->format('Y-m-d'));
        $this->scope=I18n::export($internal?'Conseil syndical · Interne':'Copropriétaires · Chiffres publiés');
    }

    private static function date(string $iso): string {
        return ExportLocale::date($iso);
    }

    private static function range(string $start,string $end): string {
        return ExportLocale::text('Du {start} au {end}',['{start}'=>self::date($start),'{end}'=>self::date($end)]);
    }

    /** Les lignes longues restent entières, les colonnes et le titre sont répétés sur chaque page. */
    private function table(int $y,string $title,array $headers,array $widths,array $rows,?array $total=null,int $delta=-1): int {
        $heading=function(int $top) use ($headers,$widths): int {
            $this->rect(38,$top,519,24,$this->primary);
            $x=38;
            foreach ($headers as $i=>$text) {
                $this->text($i?$x+$widths[$i]-7:$x+7,$top+16,I18n::export($text),9.5,self::WHITE,true,$widths[$i]-14,$i>0);
                $x+=$widths[$i];
            }
            return $top+24;
        };
        $y=$heading($y);
        if ($total!==null) $rows[]=$total;
        foreach ($rows as $j=>$row) {
            $last=$total!==null && $j===array_key_last($rows);
            $lines=$last?[$row[0]]:$this->wrap($row[0],$widths[0]-14,9.5);
            $height=$last?27:22+12*(count($lines)-1);
            $reserve=$total!==null && !$last && $j===count($rows)-2?27:0;
            if ($y+$height+$reserve>755) {
                $this->page($title,true);
                $y=$heading(106);
            }
            $this->rect(38,$y,519,$height,$last?$this->tint:($j%2?$this->paper:self::WHITE));
            $baseline=$y+($last?17:15);
            foreach ($lines as $k=>$line) $this->text(45,$baseline+$k*12,$line,9.5,self::INK,$last,$widths[0]-14);
            $x=38+$widths[0];
            for ($i=1;$i<count($widths);$i++) {
                $x+=$widths[$i];
                $ink=$row[$i]==='-'?self::MUTED:self::INK;
                if ($delta!==-1 && $i>=$delta && $row[$i]!=='-') $ink=str_starts_with($row[$i],'+')?self::WARM:$this->secondary;
                $this->text($x-7,$baseline,$row[$i],9.5,$ink,$last || $i===$delta,$widths[$i]-14,true);
            }
            $y+=$height;
            $this->rect(38,$y,519,0.5,$this->rule);
        }
        return $y;
    }

    // Rendu PDF en points, coordonnées depuis le haut de la feuille.
    private function page(string $title,bool $continued=false): void {
        $title=I18n::export($title).($continued?' · '.I18n::export('suite'):'');
        if ($this->stream!=='') $this->pages[]=$this->stream;
        $this->stream='';
        $this->rect(0,0,595,80,$this->primary);
        $this->rect(0,80,595,2,$this->highlight);
        $this->stream.="q 52 0 0 52 35 776 cm /Logo Do Q\n";
        $this->text(98,29,mb_strtoupper($this->brand['name'],'UTF-8'),10,$this->highlight,true,320);
        $this->text(97,58,$title,22,self::WHITE,true,320);
        $this->text(557,35,$this->exercise['id'],15,self::WHITE,true,130,true);
        $this->text(557,56,I18n::export($this->exercise['state']),10.5,$this->highlight,true,130,true);
        $this->rect(38,790,519,0.7,$this->rule);
        $this->text(38,810,ExportLocale::residence($this->brand),9.5,$this->primary,true,164);
        $this->text(213,810,$this->scope,9,self::MUTED,false,156);
        $this->text(377,810,ExportLocale::text('Édité le {date}',['{date}'=>$this->edition]),9,self::MUTED,false,110);
    }
    private function rect(float $x,float $y,float $w,float $h,string $color): void {
        if ($w>0 && $h>0) $this->stream.=sprintf("%s rg %.2F %.2F %.2F %.2F re f\n",$color,$x,842-$y-$h,$w,$h);
    }
    private static function label(string $text): string {
        // Pas de lien, de chemin, de courriel ou de jeton dans un libellé de tableau.
        $text=preg_replace('~(?:\b[a-z]+://|www\.|[a-z]:[\\\\/]|\S+@|\b(?:token|nonce|key)=)\S+|\b[\da-f]{24,}\b~iu','',$text);
        return trim(preg_replace('/\s+/u',' ',$text));
    }
    private static function encoded(string $text): string {
        return iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text);
    }

    /** Largeurs en millièmes de cadratin des deux polices PDF standard. */
    public static function width(string $text,float $size,bool $bold=false): float {
        static $regular=[
            278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
            556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
            1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,
            667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
            333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,
            556,556,333,500,278,556,500,722,500,500,500,334,260,334,584
        ];
        static $strong=[
            278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
            556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
            975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,
            667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
            333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,
            611,611,389,556,333,611,556,778,556,556,500,389,280,389,584
        ];
        $widths=$bold?$strong:$regular;
        $str=self::encoded(strtr($text,['à'=>'a','â'=>'a','ä'=>'a','ç'=>'c','è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
            'î'=>'i','ï'=>'i','ô'=>'o','ù'=>'u','û'=>'u','ü'=>'u','À'=>'A','É'=>'E','È'=>'E','Ê'=>'E','Ç'=>'C','·'=>'.','’'=>"'"]));
        $n=0;
        for ($i=0;$i<strlen($str);$i++) $n+=$widths[ord($str[$i])-32]??($str[$i]==="\x80"?556:1000);
        return $n*$size/1000;
    }
    private function wrap(string $text,float $width,float $size,int $max=PHP_INT_MAX): array {
        $lines=[];
        $buffer='';
        foreach (explode(' ',$text) as $word) {
            $next=trim($buffer.' '.$word);
            if (self::width($next,$size)<=$width) {$buffer=$next; continue;}
            if ($buffer!=='') $lines[]=$buffer;
            $buffer='';
            foreach (preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) as $char) {
                if (self::width($buffer.$char,$size)>$width) {$lines[]=$buffer; $buffer='';}
                $buffer.=$char;
            }
        }
        $lines[]=$buffer;
        if (count($lines)>$max) {
            $lines=array_slice($lines,0,$max);
            $lines[$max-1].='…';
        }
        return $lines;
    }
    private function text(float $x,float $y,string $text,float $size,string $color=self::INK,bool $bold=false,float $width=0,bool $right=false): void {
        if ($text==='') return;
        $w=self::width($text,$size,$bold);
        $scale=$width && $w>$width?$width/$w:1;
        if ($right) $x-=$w*$scale;
        $escaped=strtr(self::encoded($text),['\\'=>'\\\\','('=>'\\(',')'=>'\\)']);
        $this->stream.=sprintf("BT /F%d %.2F Tf %.2F Tz %s rg %.2F %.2F Td (%s) Tj ET\n",
            $bold?2:1,$size,$scale*100,$color,$x,842-$y,$escaped);
    }

    private function pdf(string $logo): string {
        $this->pages[]=$this->stream;
        $objects=[
            1=>'<< /Type /Catalog /Lang ('.ExportLocale::language().') /Pages 2 0 R >>',2=>'',
            3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4=>$logo,5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'
        ];
        $kids=[];
        foreach ($this->pages as $i=>$stream) {
            $id=count($objects)+1;
            $kids[]="$id 0 R";
            $this->stream=$stream;
            $this->text(557,810,($i+1).' / '.count($this->pages),10,$this->primary,true,65,true);
            $objects[$id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 5 0 R >> /XObject << /Logo 4 0 R >> >> /Contents '.($id+1).' 0 R >>';
            $objects[$id+1]='<< /Length '.strlen($this->stream)." >>\nstream\n".$this->stream.'endstream';
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        $pdf="%PDF-1.4\n";
        $xref="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
        foreach ($objects as $id=>$object) {
            $xref.=sprintf("%010d 00000 n \n",strlen($pdf));
            $pdf.="$id 0 obj\n$object\nendobj\n";
        }
        return $pdf.$xref.'trailer << /Size '.(count($objects)+1)." /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
