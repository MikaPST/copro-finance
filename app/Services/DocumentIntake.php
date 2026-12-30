<?php
declare(strict_types=1);
namespace CoproFinance;

/** Propositions du navigateur. Les droits, les montants et les liens sont contrôlés de nouveau dans la transaction. */
final class DocumentIntake {
    private const PROVISIONAL_WORK='Chantier repéré sur le relevé de dépenses';
    private const PENDING_VOTE='Vote à vérifier dans le procès-verbal. Aucun budget déduit des dépenses.';
    private const TYPES=[
        'document'=>'Autre document','expense'=>'Facture ou avoir','statement'=>'Relevé de dépenses',
        'budget'=>'Budget','quote'=>'Devis','meeting'=>'Réunion','contract'=>'Contrat'
    ];
    private const FIELDS=[
        'expense'=>['category','supplier','reference','amount','date','type','accountCode','work','nature','garageShare','transferGroup'],
        'budget'=>['category','amount','date','version'],
        'quote'=>['work','supplier','date','amount'],
        'meeting'=>['title','date','agenda','minutes','next','mandateSupplier','mandateStart','mandateEnd','mandatePages'],
        'contract'=>['title','supplier','start','end','renewal','notice','due']
    ];

    public static function probe(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $ex=$portal->s->year($year);
        ensure($ex['state']!=='Archivé','Exercice archivé',403);
        $hash=plain($p['hash']??null,64);
        ensure(preg_match('/^[a-f0-9]{64}$/D',$hash)===1,'Empreinte invalide');
        $duplicate=null;
        $others=[];
        foreach (Vault::matches($portal->s,$hash) as $match) {
            if ($match['exercise']===$year) $duplicate??=$match;
            else $others[]=$match['exercise'];
        }
        return ['duplicate'=>$duplicate,'inTrash'=>Vault::inTrash($portal->s,$year,$hash),
            'hasReview'=>ReviewDraft::available($portal,$year,$hash),
            'others'=>array_values(array_unique($others)),'rev'=>$ex['rev']];
    }

    private static function normalized(string $value): string {
        // Les scans perdent parfois les accents du nom de fournisseur.
        $plain=strtr(mb_strtolower(trim($value)),[
            'à'=>'a','â'=>'a','ä'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ÿ'=>'y'
        ]);
        return preg_replace('/[^\p{L}\d]+/u','',$plain);
    }

    private static function expenseKeys(array $d): array {
        $supplier=self::normalized($d['supplier']);
        return [encode([$supplier,self::normalized($d['reference'])]),encode([$supplier,$d['date'],$d['amount']])];
    }

    private static function checkExpense(array $d,array $records,bool $distinct,array &$index): void {
        // Conserver la première position de chaque clé dans l'ordre de la vue, puis du relevé.
        if (!$index) {
            foreach ($records as $i=>$row) {
                foreach (self::expenseKeys($row['data']) as $key) $index[$key]??=$i;
            }
        }
        [$exact,$similar]=self::expenseKeys($d);
        // À position égale le doublon certain prime. Seule une ressemblance peut être confirmée.
        if (!$distinct && ($index[$similar]??PHP_INT_MAX)<($index[$exact]??PHP_INT_MAX)) {
            throw new Problem(409,'Même fournisseur, même date et même montant. Vérifiez le ticket existant avant de créer une autre écriture.',['similar'=>true]);
        }
        ensure(!isset($index[$exact]),'Fournisseur et référence déjà enregistrés. Rattachez le PDF au ticket existant.',409);
        $index[$exact]=count($records);
        $index[$similar]??=count($records);
    }

    private static function checkBusiness(string $kind,array $d,array $records): void {
        if ($kind==='budget') return; // Records contrôle la paire poste / version.
        $fields=match($kind){
            'meeting'=>['date','title'],
            'quote'=>['work','supplier','date'],'contract'=>['supplier','title','start']
        };
        foreach ($records as $r) {
            $other=$r['data'];
            $same=true;
            foreach ($fields as $key) {
                if (self::normalized($d[$key])!==self::normalized($other[$key])) {$same=false;break;}
            }
            if ($same && ($kind!=='quote'||$other['amount']===$d['amount'])) {
                throw new Problem(409,'Cette fiche existe déjà. Aucun doublon créé.');
            }
        }
    }

    // Pour un relevé, la référence principale identifie une ligne. Le code imprimé
    // peut désigner plusieurs ventilations ou revenir tous les mois (abonnement).
    private static function checkLedgerOverlap(string $type,array $items,array $old): void {
        if (!in_array($type,['statement','expense'],true) || !$old || ($type==='expense' && !empty($items[0]['attach']))) return;
        $existing=array_column($old,'data');
        $groups=[];
        foreach ($type==='statement'?$items:$existing as $line) {
            if (($line['type']??'')!=='Facture'||empty($line['ledgerReference'])) continue;
            $supplier=self::normalized(plain($line['supplier']??null,500));
            $code=mb_strtoupper(trim(plain($line['ledgerReference'],500)));
            $day=dateISO($line['date']??null);
            $value=$type==='statement'?Finance::cents($line['amount']??null):$line['amount'];
            $groups[$supplier][$code][$day]=($groups[$supplier][$code][$day]??0)+$value;
        }
        foreach ($type==='statement'?$existing:$items as $invoice) {
            if (($invoice['type']??'')!=='Facture'||($type==='statement'&&!empty($invoice['ledgerReference']))) continue;
            $supplier=self::normalized(plain($invoice['supplier']??null,500));
            $code=mb_strtoupper(trim(plain($invoice['reference']??null,500)));
            $days=$groups[$supplier][$code]??[];
            if (!$days) continue;
            $value=$type==='statement'?$invoice['amount']:Finance::cents($invoice['amount']??null);
            ensure(!isset($days[dateISO($invoice['date']??null)])&&!in_array($value,$days,true),
                'Cette facture correspond à des écritures du relevé. Vérifiez la ventilation et rattachez le PDF depuis Dépenses.',409);
        }
    }

    // Pour une pièce ventilée, recalculer la totalité des lignes depuis le
    // relevé et sa version, sans faire confiance à la liste du navigateur.
    private static function invoiceRows(Portal $portal,string $year,array $view,array $item,array $row,?array $target): array {
        $d=$row['data'];
        $amount=Finance::cents($item['amount']??null);
        $supplier=self::normalized(plain($item['supplier']??null,500));
        $ref=mb_strtoupper(trim(plain($item['reference']??null,500)));
        ensure($supplier!=='' && $supplier===self::normalized($d['supplier']) && self::normalized($ref)!=='',
            'Fournisseur ou référence à vérifier pour ce rattachement.',409);
        $matches=array_filter($view['records']['expense'],static function($r) use($supplier,$ref) {
            $v=$r['data'];
            return mb_strtoupper(trim($v['ledgerReference']??''))===$ref && self::normalized($v['supplier'])===$supplier;
        });
        if (!array_key_exists('group',$target??[])) {
            ensure($d['amount']===$amount && !isset($item['attachmentCount']),'Montant différent du ticket sélectionné.',409);
            $same=array_filter($matches,static fn($r)=>$r['data']['type']==='Facture' && $r['data']['amount']===$amount);
            ensure(self::normalized($d['reference'])===self::normalized($ref) || $d['date']===($item['date']??null)
                || (count($same)===1 && reset($same)['id']===$row['id']),
                'Fournisseur, référence ou date à vérifier pour ce rattachement.',409);
            return [$row];
        }
        $group=$target['group'];
        ensure(is_array($group) && ($group['confirmed']??false)===true && is_array($group['rows']??null)
            && array_is_list($group['rows']) && count($group['rows'])>=2 && count($group['rows'])<=1000
            && count($group['rows'])===($item['attachmentCount']??null),'Confirmez toutes les lignes de la ventilation.');
        $document=plain($group['document']??null,64);
        $file=plain($group['file']??null,64);
        $source=array_column($view['records']['document']??[],null,'id')[$document]['data']??null;
        ensure($source && $source['category']===self::TYPES['statement'] && $source['file']===$file
            && !DocumentLibrary::isRestricted($portal->s,$year,$file),'La version du relevé a changé ou est réservée au Conseil.',409);
        $invoiceDate=dateISO($item['date']??null);
        ensure(preg_match('/\d/',$ref)===1 && $ref===mb_strtoupper(trim($d['ledgerReference']??'')),
            'Le numéro de facture diffère de la référence du relevé.',409);
        $expected=[];
        foreach ($group['rows'] as $entry) {
            $id=plain($entry['id']??null,64);
            ensure(!isset($expected[$id]) && is_int($entry['rev']??null),'Ventilation incorrecte.');
            $expected[$id]=$entry['rev'];
        }
        ensure(isset($expected[$row['id']]),'Ticket absent de la ventilation.',409);
        $total=0;
        $selected=[];
        foreach ($matches as $r) {
            $v=$r['data'];
            if ($v['date']!==$d['date']) {
                ensure($invoiceDate===$d['date'],'Référence réutilisée à plusieurs dates. Vérifiez la facture.',409);
                continue;
            }
            $refs=$v['references']??[];
            if (!array_filter($refs,static fn($p)=>$p['document']===$document && ($p['file']??null)===$file)) continue;
            ensure(($expected[$r['id']]??null)===$r['rev'] && count($refs)===1 && empty($v['document'])
                && $v['type']==='Facture' && ($v['nature']??'Charge')==='Charge' && $v['amount']>0,
                'La ventilation a changé ou comporte une pièce déjà liée.',409);
            unset($expected[$r['id']]);
            $total+=$v['amount'];
            $selected[]=$r;
        }
        ensure(!$expected && $total===$amount,'Le total ou les lignes ne correspondent plus à la ventilation.',409);
        return $selected;
    }

    // Relecture d'un ancien brouillon. Aucune ligne, aucun montant ni aucune
    // référence déjà renseignée ne peut être remplacé par cette opération.
    private static function completeReferences(Portal $portal,string $year,array $view,array $doc,string $type,array $items,int $pages): array {
        ensure($view['exercise']['state']==='Brouillon' && in_array($type,['statement','meeting'],true),
            'La relecture est réservée aux relevés et PV des brouillons.',409);
        $source=array_column($view['records']['document']??[],'data','id')[$doc['id']]??[];
        ensure(($source['category']??'')===self::TYPES[$type] && ($source['file']??'')===$doc['file'],'La pièce a changé.',409);
        $kind=$type==='statement'?'expense':'meeting';
        $records=array_column($view['records'][$kind]??[],null,'id');
        $updated=[];
        foreach ($items as $item) {
            ensure(is_array($item),'Vérification manquante.');
            $id=plain($item['id']??null,64);
            $row=$records[$id]??null;
            ensure($row && !isset($updated[$id]) && $row['rev']===($item['rev']??null),'Cette fiche a changé. Relisez le document.',409);
            $d=$row['data'];
            $ref=$d['references'][0]??[];
            ensure(($ref['file']??null)===$doc['file'] && ($ref['document']??null)===$doc['id'] &&
                $d['date']===($item['date']??null),'La fiche ne correspond plus à la pièce relue.',409);
            if ($kind==='expense') {
                ensure(!isset($d['ledgerReference']) && $d['type']==='Facture' && $d['reference']===($item['reference']??null)
                    && $d['supplier']===($item['supplier']??null) && $d['amount']===($item['amount']??null)
                    && !empty($d['accountCode']) && $d['accountCode']===($item['accountCode']??null)
                    && $ref['page']===($item['page']??null) && $ref['page']<=$pages,
                    'Une écriture ne correspond plus au relevé. Aucune référence ajoutée.',409);
                $code=plain($item['ledgerReference']??null,48);
                ensure(self::validLedgerCode($code),'Code du relevé invalide.');
                $d['ledgerReference']=$code;
            } else {
                ensure(!isset($d['mandateStart']) && is_array($item['pages']??null) && count($item['pages'])>=1 &&
                    count($item['pages'])<=2,'Piste déjà enregistrée ou pages absentes.',409);
                foreach ($item['pages'] as $page) {
                    ensure(is_int($page) && $page>=1 && $page<=$pages,'Page du mandat hors du PDF.');
                    $link=['page'=>$page]+$ref;
                    if (!in_array($link,$d['references'])) $d['references'][]=$link;
                }
                $d['mandateStart']=dateISO($item['start']??null);
                $d['mandateEnd']=dateISO($item['end']??null);
                $d['mandatePages']=implode(', ',$item['pages']);
                $d['mandateSupplier']=plain($item['supplier']??'',120,false);
                ensure($d['mandateStart']<=$view['exercise']['end'] && $d['mandateEnd']>=$view['exercise']['start'],
                    'Le mandat ne couvre pas cet exercice.');
            }
            Records::save($portal,$year,['kind'=>$kind,'id'=>$id,'rev'=>$row['rev'],'data'=>$d],restore:true);
            $updated[$id]=true;
        }
        return ['completed'=>count($updated)];
    }

    // Même grammaire que validLedgerCode() côté navigateur. Un chemin ou
    // une période de consommation ne doit pas servir de numéro de facture.
    private static function validLedgerCode(string $code): bool {
        if (str_contains($code,'/')) {
            return preg_match('~^(?:F(?:A|AC|ACT|C|CV|V|T)?|INV)\d{2}(?:\d{2})?/(?!(?:19|20)\d{2}$)\d{4,16}$~iD',$code)===1;
        }
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,46}[A-Z0-9]$/iD',$code) || !preg_match('/\d/',$code)
            || preg_match('/\.\.|\.(?:pdf|xlsx?|docx?|csv)$/iD',$code)) return false;
        return !preg_match('/^(?:\d{1,2}[.-]\d{1,2}(?:[.-](?:\d{2}|(?:19|20)\d{2}))?|\d{1,2}[.-](?:19|20)\d{2}|(?:19|20)\d{2}(?:[.-](?:\d{1,2}(?:[.-]\d{1,2})?|(?:19|20)\d{2}))?|(?:T|TRIM|S|SEM|Q)[1-4][.-]?(?:\d{2}|(?:19|20)\d{2}))$/iD',$code);
    }

    public static function apply(Portal $portal,string $year,array $p,?string $pdf): array {
        $s=$portal->s;
        if (array_key_exists('destination',$p)) ensure($p['destination']===$year,'L’exercice de destination a changé. Relancez la vérification.',409);
        $check=self::probe($portal,$year,$p);
        ensure(!$check['inTrash'],'Ce PDF est dans la corbeille. Restaurez-le depuis Documents.',409);
        ensure(($p['confirm']??null)===true,'Vérifiez la proposition avant de la valider.');
        if (isset($p['suggestions'])) DocumentModels::checkSuggestions($portal,$p['suggestions']);
        $type=plain($p['type']??null);
        ensure(isset(self::TYPES[$type]),'Type de document inconnu');
        if ($type==='contract') ensure(($p['createContract']??null)===true,'Confirmez la création de la fiche contrat.');
        $kind=$type==='statement'?'expense':$type;
        $items=$p['items']??null;
        $pages=$p['pages']??null;
        ensure(is_int($pages)&&$pages>=1&&$pages<=100000,'Nombre de pages invalide');
        $limit=$type==='statement'?1000:300;
        ensure(is_array($items)&&array_is_list($items)&&count($items)<=$limit,"Limite de $limit lignes par document");
        ensure(match($type){'document'=>!$items,'budget','statement'=>count($items)>0,default=>count($items)===1},'Nombre de lignes inattendu');
        // Le parcours démarré depuis un ticket ne doit jamais pouvoir créer une
        // autre écriture, même si le lien s'est perdu en cours de vérification.
        $target=$p['proofTarget']??null;
        if (array_key_exists('proofTarget',$p)) {
            ensure($type==='expense' && is_array($target) && ($target['confirmed']??false)===true
                && is_string($target['id']??null) && !empty($items[0]['attach']) && $target['id']===$items[0]['attach']
                && ($items[0]['type']??null)==='Facture','Confirmez le rattachement de la facture au ticket sélectionné.');
        }
        $doc=$check['duplicate'];
        if ($pdf!==null) {
            ensure(!$doc,'Ce fichier existe déjà dans cet exercice. Aucun doublon créé.',409,['duplicate'=>$doc]);
            ensure(!$check['others']||($p['reuse']??false)===true,'Vérifiez la réutilisation de cette pièce sur un autre exercice.',409);
            ensure(hash_equals($p['hash'],Vault::inspect($pdf)),'Le fichier diffère de la pièce analysée.',409);
        } else {
            ensure($doc&&$doc['current']&&$doc['id']===($p['id']??null)&&$doc['file']===($p['file']??null)&&$items,
                'La version de cette pièce a changé. Relancez son analyse.',409);
            ensure(!DocumentLibrary::isRestricted($s,$year,$doc['file']),'Cette version est signalée. Préparez une copie collective depuis Documents.',409);
            Vault::resolve($s,$year,$portal->view($year),$doc['id'],$doc['file'],true);
        }
        ensure($check['rev']===($p['rev']??null),'L’exercice a changé. Actualisez la liste et vérifiez les nouvelles écritures.',409,['stale'=>true]);
        $view=$portal->view($year);
        $copy=isset($p['copy'])?CollectiveCopy::validate($p['copy'],$pages,$pdf):null;
        if (array_key_exists('redactionRules',$p)) {
            ensure($copy!==null,'La mémorisation des faux positifs exige une copie collective vérifiée.');
            // Même transaction pour un dépôt et un remplacement. Tout refus ultérieur
            // annule aussi les accords et leur trace, y compris si un justificatif manque.
            DocumentModels::confirmRedactions($portal,$year,$copy,$p['hash'],$p['redactionRules']);
        }
        if (array_key_exists('completeReferences',$p)) {
            ensure($p['completeReferences']===true && $pdf===null && ($p['destination']??null)===$year && $doc,
                'Confirmez la relecture du PDF déjà classé.');
            return self::completeReferences($portal,$year,$view,$doc,$type,$items,$pages);
        }
        $batch=identifier();
        if (isset($p['replace'])) {
            ensure($type==='document' && $copy && $pdf && !$doc && !isset($p['work']) && !isset($p['vote']) && !isset($p['budgetLink']),
                'Une copie de remplacement ne peut pas ajouter de ligne.');
            return CollectiveCopy::replace($portal,$year,$view,$p,$pdf,$copy,$batch);
        }
        if (!$doc) {
            $meta=['title'=>plain($p['title']??null,500),'category'=>self::TYPES[$type],'source'=>$copy?'Copie collective':'Dépôt collectif','share'=>false];
            if (!empty($p['date'])) $meta['date']=dateISO($p['date']);
            $saved=Records::save($portal,$year,['kind'=>'document','rev'=>0,'data'=>$meta],$pdf,copy:$copy);
            $doc=['id'=>$saved['id'],'file'=>$s->one('SELECT id FROM files WHERE exercise=? AND document=?',[$year,$saved['id']])['id']];
        }
        $old=$view['records'][$kind]??[];
        self::checkLedgerOverlap($type,$items,$old);
        if ($pdf===null) foreach ($old as $row) {
            foreach ($row['data']['references']??[] as $ref) {
                $version=$ref['file']??null;
                ensure($version!==$doc['file']&&($version||($ref['document']??null)!==$doc['id']),
                    'Cette version est déjà liée à une fiche de ce type. Corrigez la fiche existante.',409);
            }
        }
        // Le rapprochement des votes recherche un Budget et une Réunion. Pour une
        // pièce classée seule, préciser sa catégorie dans la même transaction que
        // la fiche validée, en conservant sa version PDF et ses droits de diffusion.
        if ($pdf===null && ($p['classify']??false)===true) {
            $stored=array_column($view['records']['document']??[],null,'id')[$doc['id']]??null;
            ensure($stored && $stored['data']['category']===self::TYPES['document'],'La catégorie du PDF a changé.',409);
            $meta=$stored['data'];
            $meta['category']=self::TYPES[$type];
            if (in_array($type,['budget','statement'],true) && !empty($p['date'])) $meta['date']=dateISO($p['date']);
            Records::save($portal,$year,['kind'=>'document','id'=>$doc['id'],'rev'=>$stored['rev'],'data'=>$meta],null,$batch);
        }
        $budgetTotals=$kind==='budget'?Finance::totals($view)['budgets']:[];
        $expenseIndex=[];
        $ids=[];
        $transfers=[];
        $sum=0;
        $linked=false;
        $version=null;
        $projects=$view['records']['work']??[];
        $workCount=$workTotal=0;
        foreach ($items as $i=>$item) {
            ensure(is_array($item),'Ligne incorrecte');
            $page=$item['page']??null;
            ensure(is_int($page)&&$page>=1&&$page<=$pages,'Page hors du document');
            $link=['document'=>$doc['id'],'file'=>$doc['file'],'page'=>$page];
            if ($type==='expense'&&!empty($item['attach'])) {
                $row=array_column($old,null,'id')[$item['attach']]??null;
                ensure($row!==null,'Ticket introuvable',409);
                $data=$row['data'];
                if ($target!==null) {
                    ensure($row['rev']===($target['rev']??null) && $data['type']==='Facture' && $data['amount']>0
                        && ($data['nature']??'Charge')==='Charge','Le ticket a changé. Vérifiez la facture à nouveau.',409);
                    if ($pdf===null) {
                        $existing=array_column($view['records']['document']??[],null,'id')[$doc['id']]??null;
                        $category=$existing['data']['category']??null;
                        ensure($category===self::TYPES['expense'] || ($category===self::TYPES['document'] && ($p['classify']??false)===true),
                            'Choisissez une facture ou un PDF à classer.',409);
                        foreach ($old as $expense) {
                            ensure(($expense['data']['document']??null)!==$doc['id'],
                                'Cette facture est déjà associée à un ticket.',409);
                        }
                    }
                }
                foreach (self::invoiceRows($portal,$year,$view,$item,$row,$target) as $ticket) {
                    $data=$ticket['data'];
                    ensure(!in_array($link,$data['references']??[]),'Ce justificatif est déjà lié à ce ticket.',409);
                    $data['amount']=number_format($data['amount']/100,2,'.','');
                    $data['references'][]=$link;
                    $ids[]=Records::save($portal,$year,['kind'=>'expense','id'=>$ticket['id'],'rev'=>$ticket['rev'],'data'=>$data])['id'];
                }
                $linked=true;
                continue;
            }
            $data=array_intersect_key($item,array_flip(self::FIELDS[$kind]));
            if ($type==='statement' && !empty($item['ledgerReference'])) {
                $data['ledgerReference']=plain($item['ledgerReference'],64);
            }
            $data['references']=[$link];
            if ($kind==='budget' || $kind==='meeting') {
                $sources=$item['pages']??[];
                ensure(is_array($sources)&&count($sources)<=24,'Trop de pages pour une ligne');
                foreach ($sources as $source) {
                    ensure(is_int($source)&&$source>0&&$source<=$pages,'Page du justificatif hors du PDF');
                    if ($source!==$page) $data['references'][]=['page'=>$source]+$link;
                }
            }
            $data['source']='Justificatif PDF · p. '.$page;
            if ($kind==='meeting' && isset($data['mandatePages'])) {
                $linkedPages=array_column($data['references'],'page');
                foreach (explode(', ',plain($data['mandatePages'],32)) as $pno) {
                    ensure(in_array((int)$pno,$linkedPages,true),'Le mandat doit renvoyer aux pages vérifiées de ce PV.');
                }
            }
            $data['share']=false;
            if ($type==='statement' && preg_match('/^671\d{5}$/D',trim(plain($data['accountCode']??'',8,false)))) {
                ensure(($p['confirmWorks']??false)===true && ($data['type']??'')!=='Provision',
                    'Confirmez les lignes de travaux et leur chantier avant intégration.');
                if (empty($data['work'])) {
                    $title=trim(plain($item['workTitle']??null,500));
                    ensure(self::normalized($title)!=='','Indiquez le chantier des travaux.');
                    $matching=array_values(array_filter($projects,static fn($r)=>self::normalized($r['data']['title'])===self::normalized($title)));
                    ensure(count($matching)<=1,'Plusieurs chantiers de même nom. Choisissez le chantier concerné.',409);
                    if (!$matching) {
                        $project=['title'=>$title,'date'=>$data['date']??null,'status'=>'À étudier','decision'=>self::PENDING_VOTE,
                            'share'=>false,'source'=>self::PROVISIONAL_WORK];
                        $id=Records::save($portal,$year,['kind'=>'work','rev'=>0,'data'=>$project],null,$batch)['id'];
                        $projects[]=['id'=>$id,'data'=>$project];
                        $data['work']=$id;
                    } else $data['work']=$matching[0]['id'];
                }
                $workCount++;
                $workTotal+=Finance::cents($data['amount']??null);
            }
            if ($kind==='quote' && empty($data['work'])) {
                $project=['title'=>plain($item['project']??null,500),'date'=>$data['date']??null,
                    'status'=>'À étudier','decision'=>'Devis à examiner','share'=>false,'source'=>$data['source'],'references'=>[$link]];
                $data['work']=Records::save($portal,$year,['kind'=>'work','rev'=>0,'data'=>$project],null,$batch)['id'];
            }
            if ($kind==='quote'||$kind==='contract') $data['document']=$doc['id'];
            if ($kind==='quote') $data['accepted']=false;
            if ($kind==='budget') {
                ensure(!preg_match('/^\s*671(?:\d{5})?(?:\s|·|$)/u',plain($data['category']??'',500)),
                    'Une dépense de travaux ne fait pas partie du budget courant.');
                $version??=$data['version']??'';
                ensure($version===($data['version']??null),'Une seule version de budget par dépôt');
                ensure(in_array($version,['Initial','Révisé','Voté','Proposé'],true),'Précisez la version du budget');
                $idx=array_search($version,Finance::VERSIONS,true);
                ensure($budgetTotals[$idx]===null,'Cette version du budget est déjà renseignée. Modifiez-la dans Budgets.',409);
            }
            try {
                $clean=Records::validate($s,$year,$kind,$data);
                if ($kind==='expense') self::checkExpense($clean,$old,($item['distinct']??null)===true,$expenseIndex);
                else self::checkBusiness($kind,$clean,$old);
                if ($kind==='expense' && (($clean['nature']??null)==='Ventilation interne'||!empty($clean['transferGroup'])||$clean['garageShare'])) {
                    $group=$clean['transferGroup']??'';
                    ensure($type==='statement' && $group!=='' && !empty($clean['accountCode']) && empty($clean['work']) &&
                        $clean['type']==='Régularisation' && ($clean['nature']??null)==='Ventilation interne',
                        'Associez les deux mouvements de la ventilation au même groupe.');
                    $transfers[$group][]=$clean;
                }
                $sum+=$clean['amount']??0;
                $ids[]=Records::save($portal,$year,['kind'=>$kind,'rev'=>0,'data'=>$data],null,$batch)['id'];
                $old[]=['data'=>$clean];
            } catch (Problem $e) {
                throw new Problem($e->getCode(),'Ligne '.($i+1).' · '.$e->getMessage(),$e->details);
            }
        }
        if (in_array($type,['statement','budget'],true)) {
            ensure(Finance::cents($p['total']??null)===$sum,'Le total de contrôle ne correspond pas à la somme des lignes. Aucun ajout.');
        }
        if ($type==='statement' && isset($p['workControl'])) {
            ensure($workCount===($p['workControl']['count']??null) && $workTotal===($p['workControl']['amount']??null),
                'Le nombre ou le total des lignes de travaux a changé. Vérifiez le relevé.');
        }
        foreach ($transfers as $pair) {
            ensure(count($pair)===2 && $pair[0]['accountCode']!==$pair[1]['accountCode'] && $pair[0]['amount']!==0 &&
                $pair[0]['amount']===-$pair[1]['amount'],'Transfert non équilibré entre deux comptes.');
            foreach ($pair as $i=>$entry) {
                if ($entry['garageShare']) ensure($entry['amount']<0 && $pair[1-$i]['accountCode']==='60203000','Contrepartie des garages incorrecte.');
            }
        }
        if (isset($p['work'])) {
            ensure($type==='meeting' && is_array($p['work']) && ($p['work']['confirmed']??null)===true,'Confirmer explicitement les travaux votés.');
            self::work($portal,$year,$p['work'],$items[0]['date'],$doc,$pages,$batch);
        }
        if (isset($p['vote'])) {
            ensure($kind==='budget' && is_array($p['vote']),'Décision budgétaire attendue');
            self::vote($portal,$year,$p,$doc,$sum,$version);
        }
        if (isset($p['budgetLink'])) {
            // Le PV arrive après la ventilation. Même transaction, sans nouvelle ligne de budget.
            $link=$p['budgetLink'];
            ensure($kind==='meeting' && $view['exercise']['state']==='Brouillon' && is_array($link)
                && ($link['vote']['hash']??null)===$p['hash'] && ($link['vote']['page']??0)<=$pages
                && ($link['vote']['decisionPage']??0)<=$pages,'Vérifiez le procès-verbal et ses pages.');
            self::confirmVote($portal,$year,['destination'=>$year,'rev'=>$s->year($year)['rev']]+$link);
        }
        if (isset($p['learn'])) {
            ensure(!$linked && is_array($p['learn']),'La mémorisation exige une nouvelle fiche ou un nouveau document.');
            DocumentModels::learn($portal,$year,$type,$ids,$p['learn']);
        }
        $s->audit($year,$portal->user,'import documentaire','document:'.$doc['id']);
        return ['document'=>$doc['id'],'count'=>count($ids),'linked'=>$linked,'kind'=>$kind,'ids'=>$ids,'rev'=>$s->year($year)['rev']];
    }
    public static function work(Portal $portal,string $year,array $work,string $meetingDate,array $doc,int $pages,string $batch): void {
        $refs=[];
        foreach (['page','feePage'] as $field) {
            $page=$work[$field]??null;
            ensure(is_int($page)&&$page>0&&$page<=$pages,'Page de la résolution invalide.');
            if (!in_array($page,array_column($refs,'page'),true)) $refs[]=['page'=>$page,'file'=>$doc['file'],'document'=>$doc['id']];
        }
        $cost=Finance::cents($work['cost']??null);
        $fee=Finance::cents($work['fee']??null);
        $amount=Finance::cents($work['amount']??null);
        ensure($cost>0 && $fee>=0 && $amount===$cost+$fee,'Le total des travaux et honoraires est incorrect.');
        $title=plain($work['title']??null,500);
        // Les anciens formulaires envoyaient la date prévue dans work.date.
        // Le jour de la décision est toujours celui de la réunion validée.
        $plannedDate=dateISO($work['plannedDate']??$work['date']??null);
        if (isset($work['plannedDate'])) ensure(($work['date']??$meetingDate)===$meetingDate,'La date de décision doit correspondre à la réunion.');
        $view=$portal->view($year);
        ensure($plannedDate>=$view['exercise']['start'] && $plannedDate<=$view['exercise']['end'],'Travaux hors exercice.');
        $pending=null;
        foreach ($view['records']['work']??[] as $r) {
            $d=$r['data'];
            if (self::normalized($d['title'])!==self::normalized($title)) continue;
            ensure(!$pending && ($d['source']??'')===self::PROVISIONAL_WORK && $d['status']==='À étudier'
                && !isset($d['amount']) && $d['decision']===self::PENDING_VOTE && empty($d['share']) && $r['rev']===1,
                'Chantier déjà présent, vérifiez les travaux avant tout ajout.',409);
            $pending=$r;
        }
        // Seul le PV justifie le vote. La vue Travaux ajoute les pages des
        // tickets visibles sans lier la décision au cycle de vie du relevé.
        $data=['title'=>$title,'date'=>$meetingDate,'plannedDate'=>$plannedDate,
            'decision'=>'Travaux de '.$work['cost'].' € et honoraires de '.$work['fee'].' €.',
            'amount'=>$work['amount'],'status'=>'Voté','references'=>$refs,'source'=>'Résolutions du procès-verbal','share'=>false];
        $edit=$pending?['id'=>$pending['id'],'rev'=>$pending['rev']]:['rev'=>0];
        Records::save($portal,$year,['kind'=>'work','data'=>$data]+$edit,null,$batch);
    }

    /** Un constat explique une carte vide. Il ne crée jamais une dépense à zéro. */
    public static function finding(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $view=$portal->view($year);
        $e=$view['exercise'];
        ensure($e['state']==='Brouillon' && ($p['destination']??null)===$year && ($p['rev']??null)===$e['rev'],
            'Le brouillon a changé. Relancez la vérification.',409);
        $name=$p['finding']??'';
        ensure(in_array($name,['noRevision','proposalOptions','noWorks'],true) && ($p['confirmed']??false)===true,'Constat à confirmer.');
        $initial=$view['initial'];
        $remove=($p['remove']??false)===true;
        if ($remove) {
            ensure(isset($initial['evidence'][$name]),'Constat absent.',409);
            unset($initial['evidence'][$name]);
        } else {
            $pages=$p['references']??null;
            ensure(is_array($pages) && array_is_list($pages) && count($pages)===($name==='noWorks'?2:1),'Indiquez les pages justificatives.');
            $refs=[];
            foreach ($pages as $entry) {
                ensure(is_array($entry) && is_int($entry['page']??null) && $entry['page']>0 && $entry['page']<=100000,'Page incorrecte.');
                $doc=self::probe($portal,$year,$entry)['duplicate'];
                ensure($doc && $doc['current'] && $doc['id']===($entry['id']??null) && $doc['file']===($entry['file']??null),
                    'La version du justificatif a changé.',409);
                Vault::resolve($portal->s,$year,$view,$doc['id'],$doc['file'],true);
                $refs[]=['document'=>$doc['id'],'file'=>$doc['file'],'page'=>$entry['page']];
            }
            $initial['evidence'][$name]=['references'=>$refs];
            ensure(isset(Finance::evidence($initial,$view['records'])[$name]),'Des montants ou des opérations sont déjà renseignés. Vérifiez le constat.',409);
        }
        $portal->s->run('UPDATE exercises SET initial=?,rev=rev+1 WHERE id=?',[encode($initial),$year]);
        $portal->s->audit($year,$portal->user,$remove?'retrait du constat':'constat justifié','indicateur:'.$name,$e['rev']+1);
        return ['rev'=>$e['rev']+1];
    }

    /** L'approbation atteste le réalisé sans modifier de ligne ni publier. */
    public static function confirmApproval(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        $view=$portal->view($year);
        $e=$view['exercise'];
        ensure($e['state']==='Brouillon' && $e['actual_status']!=='Approuvé','Brouillon à vérifier requis.',409);
        ensure(($p['destination']??null)===$year && ($p['rev']??null)===$e['rev'],'L’exercice a changé. Relancez la vérification.',409);
        ensure(($p['confirmed']??false)===true && ($p['start']??null)===$e['start'] && ($p['end']??null)===$e['end'],'Confirmez la décision et la période.');
        $t=Finance::totals($view);
        ensure(is_int($p['amount']??null) && is_int($p['budget']??null) && $t['budgets'][1]===$p['amount']
            && $t['referenceAmount']===$p['budget'],'Les montants des comptes et du PV doivent être identiques.',409);
        $pv=self::probe($portal,$year,$p)['duplicate'];
        ensure($pv && $pv['current'] && $pv['id']===($p['id']??null) && $pv['file']===($p['file']??null),'La version du PV a changé.',409);
        $documents=array_column($view['records']['document']??[],'data','id');
        ensure(($documents[$pv['id']]['category']??'')===self::TYPES['meeting'],'Procès-verbal attendu.');
        $page=$p['page']??null;
        $result=$p['decisionPage']??null;
        ensure(is_int($page) && $page>0 && in_array($result,[$page,$page+1],true) && $result<=100000,'Pages du PV invalides.');
        CollectiveCopy::checkDecision($documents[$pv['id']],$page,$result);
        $refs=[];
        foreach ($view['records']['meeting']??[] as $row) {
            if ($row['id']!==($p['meeting']??null)) continue;
            foreach ($row['data']['references']??[] as $ref) {
                if ($ref['document']===$pv['id'] && $ref['file']===$pv['file']) $refs[$ref['page']]=$ref;
            }
        }
        ensure(isset($refs[$page],$refs[$result]),'Reliez les pages de la résolution et du vote à la réunion.',409);
        Vault::resolve($portal->s,$year,$view,$pv['id'],$pv['file'],true);
        $initial=$view['initial'];
        $initial['evidence']['accountsApproval']=['references'=>array_values(array_intersect_key($refs,[$page=>true,$result=>true]))];
        $portal->s->run("UPDATE exercises SET initial=?,actual_status='Approuvé',rev=rev+1 WHERE id=?",[encode($initial),$year]);
        $portal->s->audit($year,$portal->user,'approbation des comptes','document:'.$pv['id'],$e['rev']+1);
        return ['rev'=>$e['rev']+1];
    }

    /** Rapprocher deux pièces déjà classées sans importer une seconde grille de montants. */
    public static function confirmVote(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $view=$portal->view($year);
        $ex=$view['exercise'];
        ensure($ex['state']==='Brouillon','Rapprochement réservé aux brouillons.',403);
        ensure(($p['destination']??null)===$year && ($p['rev']??null)===$ex['rev'],'L’exercice a changé. Relancez la vérification.',409);
        $totals=Finance::totals($view);
        $index=$totals['referenceIndex']??(isset($totals['budgets'][3])?3:null);
        $revision=$index===2 && (isset($totals['evidence']['initialVote'])||isset($totals['evidence']['proposalVote']));
        $proposal=$p['vote']['proposal']??null;
        $withReport=$index===2 && $totals['budgets'][3]===null && is_array($proposal);
        $complete=$withReport && isset($totals['evidence']['revisionVote']);
        ensure(in_array($index,[0,2,3],true) && ($totals['budgets'][4]===null||$revision||$complete),'Budget déjà voté ou indisponible.',409);
        $version=Finance::VERSIONS[$index];
        $sum=$totals['budgets'][$index];
        ensure(is_array($p['vote']??null) && is_int($p['pages']??null) && $p['pages']<=100000,'Décision et nombre de pages requis.');
        $doc=self::probe($portal,$year,$p)['duplicate'];
        ensure($doc && $doc['current'] && $doc['id']===($p['id']??null) && $doc['file']===($p['file']??null),
            'Le justificatif du budget a changé.',409);
        $source=array_column($view['records']['document']??[],'data','id');
        ensure(($source[$doc['id']]['category']??'')===self::TYPES['budget'],'Document budgétaire attendu.');
        $budget=[];
        foreach ($view['records']['budget']??[] as $row) {
            $d=$row['data'];
            if ($d['version']!==$version) continue;
            ensure(in_array($doc['file'],array_column($d['references']??[],'file'),true),'Le PDF ne justifie pas tous les postes.',409);
            $budget[$d['category']]=$d['amount'];
        }
        $expected=$p['amounts']??null;
        ensure($budget && is_array($expected),'Ventilation du budget requise.');
        ksort($budget);ksort($expected);
        ensure($expected===$budget && array_sum($budget)===$sum,'Les postes du PDF diffèrent des montants enregistrés.',409);
        $v=$p['vote'];
        if ($proposal!==null) {
            ensure($withReport && ($proposal['amount']??null)===$sum && ($proposal['start']??null)===$ex['start']
                && ($proposal['end']??null)===$ex['end'],'Période ou montant du rapport incompatible.');
            $report=self::probe($portal,$year,$proposal)['duplicate'];
            ensure($report && $report['current'],'Rapport du Conseil indisponible.',409);
            Vault::resolve($portal->s,$year,$view,$report['id'],$report['file'],true);
        }
        $pv=self::probe($portal,$year,$v)['duplicate'];
        $matched=false;
        foreach ($view['records']['meeting']??[] as $row) {
            foreach ($row['data']['references']??[] as $ref) {
                if ($pv && $pv['current'] && $pv['id']===$ref['document'] && $pv['file']===$ref['file'] &&
                    $ref['page']===($v['page']??null)) $matched=true;
            }
        }
        ensure($matched,'Le PV et la page du vote doivent correspondre à la réunion enregistrée.',409);
        foreach ([$doc,$pv] as $entry) Vault::resolve($portal->s,$year,$view,$entry['id'],$entry['file'],true);
        if (($p['reclassifyInitial']??false)===true) {
            // Le comparatif a pu être importé avant le PV. La grille vérifiée
            // change de version dans la transaction du vote, jamais de montant.
            ensure($index===0 && $totals['budgets'][2]===null && $totals['budgets'][4]===null
                && !isset($view['initial']['budgets'][0]) && !isset($totals['evidence']['noRevision'])
                && ($v['version']??null)==='Révisé' && ($v['start']??null)===$ex['start'] && ($v['end']??null)===$ex['end']
                && ($v['confirmed']??false)===true && ($v['amount']??null)===$sum,
                'Le vote ne permet pas de reclasser ce budget initial.',409);
            $version='Révisé';
            $batch=identifier();
            foreach ($view['records']['budget'] as $row) {
                $d=$row['data'];
                if ($d['version']!=='Initial') continue;
                ensure(empty($d['share']) && array_unique(array_column($d['references'],'file'))===[$doc['file']],
                    'Une ligne partagée ou justifiée par plusieurs pièces doit être vérifiée manuellement.',409);
                $d['version']=$version;
                $d['amount']=number_format($d['amount']/100,2,'.','');
                Records::save($portal,$year,['kind'=>'budget','id'=>$row['id'],'rev'=>$row['rev'],'data'=>$d],null,$batch);
            }
        }
        self::vote($portal,$year,$p,$doc,$sum,$version,true);
        if ($complete) {
            // Un rapport ajouté après le vote peut seulement compléter la preuve.
            // Refuser toute substitution du PV, des pages ou de la ventilation.
            $after=Finance::totals($portal->view($year));
            ensure(($after['evidence']['revisionVote']??null)===$totals['evidence']['revisionVote'],
                'Le vote enregistré diffère des justificatifs relus.',409);
        }
        $portal->s->run('UPDATE exercises SET rev=rev+1 WHERE id=?',[$year]);
        return ['amount'=>$sum,'rev'=>$portal->s->year($year)['rev']];
    }

    private static function vote(Portal $portal,string $year,array $p,array $doc,int $sum,string $version,bool $existing=false): void {
        $v=$p['vote'];
        ensure(($v['confirmed']??null)===true && ($v['amount']??null)===$sum && ($v['version']??null)===$version,'La ventilation ne correspond pas au vote confirmé.');
        $ex=$portal->s->year($year);
        $start=dateISO($v['start']??null);
        $end=dateISO($v['end']??null);
        ensure($start<$end && $end===$ex['end'] && substr($start,0,4)===substr($ex['start'],0,4),'La période du vote ne correspond pas à cet exercice.');
        ensure($start===$ex['start'] || ($v['periodChecked']??false)===true,'Confirmez l’écart de dates avant le rattachement du vote.');
        $name=match($version){'Initial'=>'initialVote','Révisé'=>'revisionVote','Voté'=>'voteInitial','Proposé'=>$existing&&$start===$ex['start']?'proposalVote':null,default=>null};
        ensure($name!==null,'Un budget proposé ne vaut pas décision.');
        $page=$p['controlPage']??null;
        ensure(is_int($page)&&$page>0&&$page<=$p['pages'],'Page de contrôle requise.');
        $source=['document'=>$doc['id'],'file'=>$doc['file'],'page'=>$page];
        $view=$portal->view($year);
        $initial=$view['initial'];
        $index=array_search($version,Finance::VERSIONS,true);
        $digest=Finance::budgetDigest($view['records'],$index);
        $proof=static function(array $entry,string $category) use($portal,$year,$doc): array {
            $hash=plain($entry['hash']??null,64);
            $page=$entry['page']??null;
            $record=self::probe($portal,$year,['hash'=>$hash])['duplicate'];
            ensure($record && $record['current'] && $record['id']!==$doc['id'] && is_int($page) && $page>0 && $page<=100000,'Justificatif du vote absent ou remplacé.');
            $meta=$portal->s->one("SELECT data FROM records WHERE kind='document' AND exercise=? AND id=? AND deleted=0",[$year,$record['id']]);
            ensure($meta && decode($meta['data'])['category']===$category,'Type de justificatif incompatible.');
            return ['document'=>$record['id'],'file'=>$record['file'],'page'=>$page];
        };
        $decision=$proof($v,self::TYPES['meeting']);
        $pageResult=$v['decisionPage']??$decision['page'];
        ensure(is_int($pageResult) && in_array($pageResult,[$decision['page'],$decision['page']+1],true) && $pageResult<=100000,'Page du résultat de vote incohérente.');
        $documents=array_column($view['records']['document']??[],'data','id');
        CollectiveCopy::checkDecision($documents[$decision['document']],$decision['page'],$pageResult);
        $decisionRefs=[$decision];
        if ($pageResult!==$decision['page']) $decisionRefs[]=['page'=>$pageResult]+$decision;
        $facts=[$name=>[...$decisionRefs,$source]];
        if ($name==='proposalVote') $facts['proposalInitial']=$facts[$name];
        if ($version==='Voté' && ($v['proposal']??false)===true) $facts['voteProposal']=[$source,...$decisionRefs];
        if ($version==='Révisé' && is_array($v['proposal']??null)) $facts['revisionProposal']=[$proof($v['proposal'],self::TYPES['document']),$source];
        if ($version==='Révisé') unset($initial['evidence']['initialVote'],$initial['evidence']['proposalVote']);
        foreach ($facts as $key=>$refs) $initial['evidence'][$key]=['digest'=>$digest,'references'=>$refs];
        $effective=Finance::evidence($initial,$view['records']);
        foreach ($facts as $key=>$unused) ensure(isset($effective[$key]),'Une autre version existe déjà. Vérifiez le budget.',409);
        $portal->s->run('UPDATE exercises SET initial=? WHERE id=?',[encode($initial),$year]);
        $portal->s->audit($year,$portal->user,'rapprochement budgétaire','document:'.$doc['id']);
    }
}
