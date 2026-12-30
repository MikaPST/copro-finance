<?php
declare(strict_types=1);
namespace CoproFinance;

/** Import local d'un lot déjà transcrit. L'aperçu utilise les validations de l'application. */
final class AnnualImport {
    public static function run(Portal $portal,array $lot,string $folder,?string $approval=null): array {
        $portal->user->administrator();
        $s=$portal->s;
        $preview=$approval===null;
        try {
            return $s->tx(function() use ($portal,$s,$lot,$folder,$approval,$preview) {
                ensure(($lot['schemaVersion']??null)===1,'Version du lot inconnue');
                $exercise=$lot['exercise']??[];
                $year=plain($exercise['id']??null,9);
                $start=dateISO($exercise['start']??null);
                $end=dateISO($exercise['end']??null);
                $title=plain($exercise['title']??null);
                $scope=plain($exercise['scope']??null,500);
                ensure($start<$end && $year===substr($start,0,4).'-'.substr($end,0,4),'Dates incompatibles avec l’exercice');
                $partial=match ($lot['coverage']??'') {
                    'complete'=>false, 'partial'=>true,
                    default=>throw new Problem(422,'Indiquer si le lot est complet ou partiel')
                };
                $digest=hash('sha256',encode($lot));
                $existing=$s->one('SELECT id,title,start,end,scope,state,rev,actual_status FROM exercises WHERE id=?',[$year]);
                if ($existing) {
                    ensure($existing['state']==='Brouillon','L’import annuel exige un exercice en brouillon',409);
                    ensure($existing['start']===$start && $existing['end']===$end && $existing['scope']===$scope,'Dates ou périmètre différents du brouillon',409);
                    $prior=$s->one('SELECT batch FROM imports WHERE digest=? AND exercise=? AND active=1',[$digest,$year]);
                    if ($prior) return ['already'=>true,'batch'=>$prior['batch'],'exercise'=>$year];
                } else {
                    $overlap=$s->one("SELECT id FROM exercises WHERE start<=? AND end>=? AND state<>'Archivé' LIMIT 1",[$end,$start]);
                    ensure(!$overlap,'La période chevauche un exercice existant',409);
                }
                $snapshot=$s->all('SELECT kind,id,rev,deleted FROM records WHERE exercise=? ORDER BY kind,id',[$year]);
                $token=hash('sha256',encode([$s->root,$portal->user->id,$digest,$existing,$snapshot]));
                if (!$preview) ensure(hash_equals($token,$approval),'Aperçu périmé. Refaire la prévisualisation',409);
                if (!$existing) $portal->create(['id'=>$year]+compact('start','end','title','scope'));
                $batch=identifier();
                $docs=self::deposit($portal,$year,$lot['documents']??null,$folder,$preview);
                $counts=['documents'=>count(array_filter($docs,fn($doc)=>$doc['added'])),'expenses'=>0,'votedBudget'=>0];
                $totals=['expenses'=>0,'votedBudget'=>0,'currentCharges'=>null,'works'=>null,'provisions'=>null];
                $groups=[];
                foreach (['expenses'=>'expense','votedBudget'=>'budget'] as $name=>$kind) {
                    $items=$lot[$name]??null;
                    ensure(is_array($items) && array_is_list($items) && count($items)<=2000,'Liste de lignes invalide ou trop longue');
                    foreach ($items as $i=>$line) {
                        try {
                            $n=self::cents($line['amountCents']??null);
                            $data=self::payload($line,$kind,$docs,$year,$start,$end);
                            Records::save($portal,$year,['kind'=>$kind,'rev'=>0,'data'=>$data],null,$batch);
                            $counts[$name]++;
                            $totals[$name]+=$n;
                            if ($kind==='expense') {
                                $section=match (true) {
                                    $data['type']==='Provision'=>'provisions',
                                    !empty($data['work'])=>'works',
                                    default=>'currentCharges'
                                };
                                $totals[$section]=($totals[$section]??0)+$n;
                                self::transfer($groups,$line,$data,$n,$section);
                            }
                        } catch (Problem $e) {
                            $label=$kind==='expense'?'Dépenses':'Budget voté';
                            throw new Problem($e->getCode(),$label.' · ligne '.($i+1).' · '.$e->getMessage());
                        }
                    }
                }
                ensure($counts['expenses']+$counts['votedBudget']>0,'Le lot ne contient aucune écriture');
                $control=$lot['controlTotalsCents']??[];
                foreach (['expenses','votedBudget'] as $name) {
                    ensure(is_int($control[$name]??null) && $control[$name]===$totals[$name],
                        'Total de contrôle différent · '.($name==='expenses'?'dépenses':'budget voté'));
                }
                foreach ($groups as $group=>$checks) {
                    ensure($checks['count']>=2 && $checks['sum']===0 &&
                        (!$checks['parkingCount'] || ($checks['parkingCount']===1 && $checks['garageCount']===1 &&
                            $checks['garage']===-$checks['parking'])),
                        'Transfert non équilibré · '.$group);
                }
                if ($counts['expenses']) {
                    $status=$partial?'Partiel':'À vérifier';
                    $s->run('UPDATE exercises SET actual_status=?,rev=rev+1 WHERE id=?',[$status,$year]);
                } else $s->run('UPDATE exercises SET rev=rev+1 WHERE id=?',[$year]);
                $after=Finance::totals($portal->view($year));
                $result=['exercise'=>$year,'state'=>'Brouillon','createsExercise'=>$existing===null,'partial'=>$partial,
                    'counts'=>$counts,'totalsCents'=>$totals,'projected'=>[
                        'referenceVersion'=>$after['referenceVersion'],'budgetCents'=>$after['referenceAmount'],
                        'actualCents'=>$after['budgets'][1],'varianceCents'=>$after['delta']
                    ]];
                if ($preview) throw new AnnualPreview($result+['approval'=>$token]);
                $s->run('INSERT INTO imports VALUES(?,?,?,1) ON CONFLICT(exercise,digest) DO UPDATE SET active=1,batch=excluded.batch',
                    [$year,$digest,$batch]);
                $s->audit($year,$portal->user,'import',$batch);
                return $result+['batch'=>$batch];
            });
        } catch (AnnualPreview $result) {
            return $result->result;
        }
    }

    private static function deposit(Portal $portal,string $year,mixed $list,string $folder,bool $preview): array {
        ensure(is_array($list) && array_is_list($list) && count($list)>0 && count($list)<=100,'Liste de pièces invalide');
        $s=$portal->s;
        $docs=$hashes=[];
        foreach ($list as $doc) {
            $code=plain($doc['code']??null,8);
            ensure((bool)preg_match('/^D\d{2,6}$/D',$code) && !isset($docs[$code]),'Code de pièce invalide ou en double');
            ensure(($doc['audience']??null)==='collectif','Pièce personnelle ou diffusion indéterminée · '.$code);
            $name=plain($doc['file']??null,255);
            ensure(strtolower(pathinfo($name,PATHINFO_EXTENSION))==='pdf','PDF attendu · '.$code);
            $path=Vault::child($folder,$name);
            $sha=plain($doc['sha256']??null,64);
            ensure(!isset($hashes[$sha]) && hash_equals($sha,Vault::inspect($path)),'PDF en double ou empreinte modifiée · '.$code);
            $hashes[$sha]=true;
            $pages=$doc['pages']??null;
            ensure(is_int($pages) && $pages>0 && $pages<=100000,'Nombre de pages PDF invalide · '.$code);
            $data=['title'=>$code.' · '.plain($doc['title']??null,480),'category'=>plain($doc['category']??null),
                'source'=>plain($doc['source']??null,500),'share'=>false];
            if (isset($doc['date'])) $data['date']=dateISO($doc['date']);
            $reuse=$s->all("SELECT r.id,json_extract(r.data,'$.file') file FROM records r JOIN files f ON f.document=r.id AND f.exercise=r.exercise
                AND f.id=json_extract(r.data,'$.file') WHERE r.exercise=? AND r.kind='document' AND r.deleted=0 AND f.sha256=?",[$year,$sha]);
            ensure(count($reuse)<=1,'Plusieurs pièces existantes ont cette empreinte · '.$code);
            if ($reuse) {
                $existing=$reuse[0];
                Vault::resolve($s,$year,$portal->view($year),$existing['id'],$existing['file'],true);
                $docs[$code]=$existing+['pages'=>$pages,'source'=>$data['source'],'added'=>false];
                continue;
            }
            // L'annulation des écritures garde les pièces, que d'autres lignes peuvent citer ensuite.
            $saved=Records::save($portal,$year,['kind'=>'document','rev'=>0,'data'=>$data],$path,null,false,$preview);
            $stored=$s->one('SELECT id,sha256 FROM files WHERE exercise=? AND document=?',[$year,$saved['id']]);
            ensure(hash_equals($sha,$stored['sha256']??''),strtr(I18n::t('PDF modifié pendant le dépôt · {code}'),['{code}'=>$code]));
            $docs[$code]=['id'=>$saved['id'],'file'=>$stored['id'],'pages'=>$pages,'source'=>$data['source'],'added'=>true];
        }
        return $docs;
    }

    private static function cents(mixed $n): int {
        ensure(is_int($n) && abs($n)<=999999999999,'Montant attendu en centimes signés');
        return $n;
    }

    private static function payload(array $line,string $kind,array $docs,string $year,string $start,string $end): array {
        ensure(is_array($line['references']??null) && array_is_list($line['references']) && count($line['references'])>0,'Justificatif obligatoire');
        $links=$seen=[];
        $source=null;
        foreach ($line['references'] as $ref) {
            $code=plain($ref['document']??null,8);
            $doc=$docs[$code]??null;
            $page=$ref['page']??null;
            ensure($doc && is_int($page) && $page>0 && $page<=$doc['pages'],'Page PDF ou pièce introuvable · '.$code);
            ensure(!isset($seen[$code.':'.$page]),'Référence PDF en double');
            $seen[$code.':'.$page]=true;
            $links[]=['document'=>$doc['id'],'file'=>$doc['file'],'page'=>$page];
            $source??=$doc['source'];
        }
        $n=self::cents($line['amountCents']);
        $absolute=abs($n);
        $data=['category'=>$line['category']??null,'date'=>dateISO($line['date']??null),
            'amount'=>($n<0?'-':'').intdiv($absolute,100).'.'.str_pad((string)($absolute%100),2,'0',STR_PAD_LEFT),
            'source'=>$source,'share'=>false,'references'=>$links];
        if ($kind==='budget') {
            ensure(($line['version']??null)==='Voté' && $n>=0,'Budget voté positif ou nul attendu');
            ensure($data['date']<=$end,'Date de vote après la clôture');
            return $data+['version'=>'Voté'];
        }
        ensure($data['date']>=$start && $data['date']<=$end,'Écriture hors exercice '.$year);
        ensure(is_string($line['accountCode']??null) && preg_match('/^\d{8}$/D',$line['accountCode'])===1,
            'Compte du syndic à 8 chiffres requis');
        $data+=array_intersect_key($line,array_flip(['supplier','reference','type','accountCode','nature','garageShare','work','transferGroup']));
        return $data;
    }

    private static function transfer(array &$groups,array $line,array $data,int $n,string $section): void {
        $group=$line['transferGroup']??null;
        $garageShare=$data['garageShare']??false;
        $required=$garageShare || ($data['nature']??null)==='Ventilation interne';
        ensure(!$required || $group!==null,'Groupe de transfert requis');
        if ($group===null) return;
        $group=plain($group,100);
        ensure($section==='currentCharges' && $data['type']==='Régularisation','Un transfert doit être une régularisation des charges courantes');
        ensure(isset($data['accountCode']),'Compte du syndic requis pour le transfert');
        ensure(!$garageShare || $n<0,'La part des garages doit être créditrice sur le compte parking');
        $groups[$group]??=['count'=>0,'sum'=>0,'parking'=>0,'garage'=>0,'parkingCount'=>0,'garageCount'=>0];
        ++$groups[$group]['count'];
        $groups[$group]['sum']+=$n;
        if ($garageShare) {
            ++$groups[$group]['parkingCount'];
            $groups[$group]['parking']+=$n;
        }
        if ($data['accountCode']==='60203000') {
            ++$groups[$group]['garageCount'];
            $groups[$group]['garage']+=$n;
        }
    }
}

final class AnnualPreview extends \RuntimeException {
    public function __construct(public readonly array $result) {parent::__construct('Aperçu');}
}
