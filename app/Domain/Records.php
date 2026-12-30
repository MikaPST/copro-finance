<?php
declare(strict_types=1);
namespace CoproFinance;

final class Records {
    private const ACTION_DETAILS=['description','labels','checklist'];

    public static function schema(): array {
        $common=['source'=>['Source','text',true],'document'=>['Justificatif','@document'],'share'=>['Partager à la publication','checkbox']];
        $title=['title'=>['Libellé','text',true]];
        $amount=['amount'=>['Montant (€)','money',true]];
        $category=['category'=>['Poste','text',true]];
        $date=['date'=>['Date','date',true]];
        $priority=['priority'=>['Priorité',['Normale','Haute','Basse'],true]];
        $due=['due'=>['Échéance','date',true]];
        return [
            'question'=>$title+['category'=>['Catégorie','text',true]]+$priority+[
                'finding'=>['Constat','textarea',true],'hypothesis'=>['Hypothèse','textarea'],'method'=>['Méthode de calcul','textarea'],
                'question'=>['Question','textarea',true],'page'=>['Page du PDF','number']]+$common,
            'action'=>$title+$priority+['due'=>['Échéance','date'],'owner'=>['Responsable','text'],'status'=>['Statut',['À faire','En cours','Terminé'],true],
                'pinned'=>['Épingler en haut de la colonne','checkbox'],
                'description'=>['Description','textarea'],'labels'=>['Étiquettes','textarea'],'checklist'=>['Étapes','textarea'],
                'question'=>['Question','@question'],'contract'=>['Contrat','@contract'],'work'=>['Chantier','@work'],'document'=>['Pièce','@document']],
            'check'=>$title+['question'=>['Question','@question'],'due'=>['Échéance','date'],'status'=>['État',['Attendu','Reçu','Terminé'],true],'document'=>['Justificatif','@document']],
            'meeting'=>$title+$date+['agenda'=>['Ordre du jour','textarea',true],'minutes'=>['Compte rendu révisable','textarea'],'next'=>['Suites à donner','textarea'],
                'mandateSupplier'=>['Syndic à vérifier','text'],'mandateStart'=>['Début du mandat proposé','date'],
                'mandateEnd'=>['Fin du mandat proposé','date'],'mandatePages'=>['Pages du mandat dans le PV','text']],
            'comment'=>['question'=>['Question','@question'],'action'=>['Action','@action'],'title'=>['Commentaire interne','textarea',true]],
            'contract'=>$title+['supplier'=>['Prestataire','text',true],'start'=>['Date de début','date',true],'end'=>['Fin de contrat','date',true],
                'renewal'=>['Renouvellement','text',true],'notice'=>['Préavis','text',true],'document'=>['Contrat PDF','@document']]+$due,
            'price'=>['contract'=>['Contrat','@contract',true]]+$date+$amount+['source'=>['Référence','text',true],'document'=>['Tarif PDF','@document']],
            'work'=>$title+['decision'=>['Décision AG','textarea',true],'amount'=>['Budget voté (€)','money'],'status'=>['État',['À étudier','Voté','En cours','Terminé'],true],
                'date'=>['Date de décision ou d’étude','date',true],'plannedDate'=>['Date prévue des travaux','date']]+$common,
            'quote'=>['work'=>['Chantier','@work',true],'supplier'=>['Prestataire','text',true],'accepted'=>['Devis retenu','checkbox']]+$date+$amount+['document'=>['Devis PDF','@document']],
            'saving'=>$title+['period'=>['Période','text',true],'baseline'=>['Référence de comparaison unique','text',true],
                'method'=>['Méthode','textarea',true],'status'=>['Nature',['Estimé','Réalisé'],true]]+$amount+$common,
            'assembly'=>$title+$date+['proposal'=>['Proposition / question','textarea',true],'decision'=>['Décision préparatoire','textarea'],
                'source'=>['Origine de la demande','text']]+$common,
            'budget'=>$category+['version'=>['Version',['Initial','Révisé','Proposé','Voté'],true]]+$amount+$date+$common,
            'expense'=>$category+['supplier'=>['Fournisseur','text',true],'reference'=>['Référence facture','text',true],
                'ledgerReference'=>['Référence du relevé','text'],
                'accountCode'=>['Compte du syndic (8 chiffres)','text'],'garageShare'=>['Part réaffectée aux garages individuels','checkbox'],
                'nature'=>['Traitement comptable',['Charge','Charge estimée','Estimation créditrice','Régularisation créditrice','Ventilation interne']],
                'transferGroup'=>['Groupe de transfert','text'],
                'type'=>['Nature',['Facture','Avoir','Régularisation','Provision'],true]]+$amount+$date+[
                'matched'=>['Rapprochée','checkbox'],'reconciliation'=>['Référence de rapprochement','text'],'work'=>['Chantier concerné','@work']]+$common,
            'document'=>$title+['category'=>['Catégorie','text',true],'date'=>['Date du document','date'],'source'=>['Origine','text'],'share'=>['Autoriser cette version à la publication','checkbox']],
        ];
    }
    public static function linked(Store $s,string $year,string $kind,string $id): bool {
        return (bool)$s->one('SELECT id FROM records WHERE exercise=? AND kind=? AND id=? AND deleted=0',[$year,$kind,$id]);
    }

    /** Un texte par champ pour les versions, l’historique et les sauvegardes. */
    private static function actionDetail(string $key,mixed $value): string {
        $text=str_replace(["\r\n","\r"],"\n",trim(plain($value,30000,false)));
        if ($key==='description') {
            ensure(mb_strlen($text)<=2000,'La description peut contenir 2 000 caractères au maximum.');
            return $text;
        }
        $labels=$key==='labels';
        $lines=[];
        foreach (preg_split($labels?'/[,;\n]+/':'/\n/',$text) as $line) {
            $line=trim(preg_replace('/\s+/u',' ',$line));
            if ($line==='') continue;
            if ($labels) {
                ensure(mb_strlen($line)<=40,'Limitez chaque étiquette à 40 caractères.');
                $lines[mb_strtolower($line)]??=$line;
                ensure(count($lines)<=12,'Limitez chaque action à 12 étiquettes.');
                continue;
            }
            $done=false;
            if (preg_match('/^(?:- )?\[([ xX])\] *(.*)$/u',$line,$step)) {
                $done=$step[1]!==' ';
                $line=$step[2];
            }
            ensure($line!=='' && mb_strlen($line)<=160,'Donnez à chaque étape un intitulé de 1 à 160 caractères.');
            $lines[]=($done?'[x] ':'[ ] ').$line;
            ensure(count($lines)<=40,'Limitez chaque action à 40 étapes.');
        }
        return implode("\n",$lines);
    }

    public static function validate(Store $s,string $year,string $kind,array $data,bool $stored=false): array {
        $schema=self::schema()[$kind]??throw new Problem(422,'Type inconnu');
        $out=[];
        foreach ($schema as $key=>$field) {
            [$label,$type]=$field;
            $v=$data[$key]??null;
            if ($type==='checkbox') {
                ensure($v===null || is_bool($v),$label.' invalide');
                if ($key==='pinned' && !$v) continue;
                $out[$key]=$v??false;
                continue;
            }
            if ($v===null||$v==='') {
                ensure(!($field[2]??false),$label.' obligatoire');
                continue;
            }
            if ($kind==='action' && in_array($key,self::ACTION_DETAILS,true)) {
                $detail=self::actionDetail($key,$v);
                if ($detail!=='') $out[$key]=$detail;
            } elseif ($type==='money') {
                if ($stored) {ensure(is_int($v));$out[$key]=$v;}
                else $out[$key]=Finance::cents($v);
            } elseif ($type==='date') $out[$key]=dateISO($v);
            elseif (is_array($type)) {
                ensure(in_array($v,$type,true),$label.' invalide');
                $out[$key]=$v;
            } elseif ($type==='number') {
                ensure((bool)preg_match('/^[1-9]\d{0,7}$/D',(string)$v),$label.' invalide');
                $out[$key]=(int)$v;
            } else {
                $out[$key]=trim(plain($v,$type==='textarea'?30000:500));
                if (str_starts_with($type,'@')) {
                    $target=substr($type,1);
                    $exists=self::linked($s,$year,$target,$v);
                    if ($target==='question') $exists=$exists || in_array($v,array_column(decode($s->year($year)['initial'])['items'],'id'),true);
                    ensure($exists,'Lien absent de cet exercice');
                }
            }
        }
        if ($kind==='contract') ensure($out['start']<=$out['end'],'Dates du contrat incompatibles');
        if ($kind==='meeting' && array_intersect(['mandateSupplier','mandateStart','mandateEnd','mandatePages'],array_keys($out))) {
            ensure(isset($out['mandateStart'],$out['mandateEnd']) && $out['mandateStart']<$out['mandateEnd'],
                'Vérifiez les dates du mandat de syndic.');
            ensure(preg_match('/^[1-9]\d{0,4}(?:, [1-9]\d{0,4})?$/D',$out['mandatePages']??'')===1,
                'Indiquez les pages du mandat dans le procès-verbal.');
        }
        if ($kind==='comment') ensure(isset($out['question']) xor isset($out['action']),'Sélectionner une question ou une action');
        if (isset($data['references']) && $kind!=='document') {
            ensure(is_array($data['references']) && count($data['references'])<=25,'Limite de 25 références');
            foreach ($data['references'] as $ref) {
                $document=plain($ref['document']??null,64);
                $page=$ref['page']??0;
                ensure(is_int($page) && $page>0 && $page<=100000,'Page PDF invalide');
                $doc=$s->one("SELECT data FROM records WHERE kind='document' AND exercise=? AND id=? AND deleted=0",[$year,$document]);
                ensure((bool)$doc,'Référence hors exercice');
                $file=$ref['file']??decode($doc['data'])['file'];
                ensure((bool)$s->one('SELECT 1 FROM files WHERE exercise=? AND document=? AND id=?',[$year,$document,$file]),'Version PDF inconnue');
                $out['references'][]=compact('document','page','file');
            }
        }
        if (isset($out['page'])) ensure(isset($out['document']),'Associer un document à la page');
        if ($kind==='expense') {
            if (isset($out['accountCode'])) ensure((bool)preg_match('/^[0-9]{8}$/D',$out['accountCode']),'Le compte doit contenir 8 chiffres');
            if ($out['garageShare']) ensure(($out['accountCode']??'')==='60201500' && $out['type']==='Régularisation','Utiliser une régularisation du compte parking 60201500');
            if ($out['type']==='Avoir') ensure($out['amount']<=0,'Un avoir doit être négatif');
            elseif ($out['type']!=='Régularisation') ensure($out['amount']>=0,'Montant positif requis');
            if ($out['matched']) ensure(!empty($out['reconciliation']),'Préciser le rapprochement');
            $ex=$s->year($year);
            if ($ex['start']) ensure($out['date']>=$ex['start'] && $out['date']<=$ex['end'],'Facture hors exercice');
        }
        return $out;
    }
    public static function uniqueKey(string $kind,array $d): ?string {
        $keys=match ($kind) {
            'expense'=>['supplier','reference'],
            'budget'=>['category','version'],
            'saving'=>['period','baseline'],
            default=>[]
        };
        return $keys?encode(array_map(fn($k)=>mb_strtolower(trim($d[$k])),$keys)):null;
    }
    public static function actionTrash(Store $s,string $year): array {
        return $s->all("SELECT t.id,t.rev,t.changed,json_extract(t.data,'$.title') title,json_extract(t.data,'$.status') status,
            (SELECT count(*) FROM records c WHERE c.exercise=t.exercise AND c.kind='comment'
                AND json_extract(c.data,'$.action')=t.id AND c.deleted=1) comments
            FROM records t WHERE t.exercise=? AND t.kind='action' AND t.deleted=1 ORDER BY t.changed DESC,t.rowid DESC",[$year]);
    }

    /** Seule la corbeille de l’exercice relu peut être purgée. Les traces d’audit restent sans contenu restaurable. */
    public static function purgeActions(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        Modules::check($s,'action');
        $ex=$s->year($year);
        ensure($ex['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['confirm']??null)===true,'Confirmez la suppression définitive.',400);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$ex['rev'],
            'L’exercice a changé. Vérifiez à nouveau la sélection.',409);
        $trash=self::actionTrash($s,$year);
        $mode=$p['mode']??null;
        ensure(in_array($mode,['one','all'],true),'Précisez la sélection.',400);
        if ($mode==='one') {
            $trash=array_filter($trash,fn($r)=>$r['id']===($p['id']??null) && $r['rev']===($p['rev']??null));
        } else {
            ensure(!isset($p['id']) && ($p['identifier']??null)===$year,'Recopiez le numéro de l’exercice.',400);
        }
        ensure(count($trash)>0 && count($trash)===($p['count']??null),'La corbeille a changé. Vérifiez à nouveau les actions.',409);
        $comments=0;
        foreach ($trash as $task) {
            $children=$s->all("SELECT kind,id,deleted FROM records WHERE exercise=? AND kind='comment'
                AND json_extract(data,'$.action')=?",[$year,$task['id']]);
            ensure(count($children)===$task['comments'],'Un commentaire actif empêche la suppression.',409);
            foreach ([...$children,['kind'=>'action','id'=>$task['id']]] as $item) {
                $deleted=$s->run('DELETE FROM records WHERE exercise=? AND kind=? AND id=? AND deleted=1',
                    [$year,$item['kind'],$item['id']]);
                ensure($deleted->rowCount()===1,'La corbeille a changé.',409);
                $s->run("UPDATE events SET before_value='null',after_value='null' WHERE exercise=? AND target=?",
                    [$year,$item['kind'].':'.$item['id']]);
            }
            $comments+=count($children);
            $s->run('DELETE FROM notifications WHERE exercise=? AND target=?',[$year,$task['id']]);
            $s->audit($year,$portal->user,'suppression définitive','action:'.$task['id'],$task['rev']+1);
        }
        $s->run('UPDATE exercises SET rev=rev+1 WHERE id=?',[$year]);
        return ['count'=>count($trash),'comments'=>$comments];
    }

    public static function moveAction(Portal $portal,string $year,array $p,bool $restore): array {
        $portal->user->editor();
        $s=$portal->s;
        Modules::check($s,'action');
        $ex=$s->year($year);
        ensure($ex['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['confirm']??null)===true,'Confirmez votre choix.',400);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$ex['rev'],
            'L’exercice a changé. Actualisez le tableau avant de continuer.',409);
        $id=plain($p['id']??null,64);
        $task=$s->one("SELECT id,data,rev,deleted,kind FROM records WHERE exercise=? AND kind='action' AND id=?",[$year,$id]);
        ensure($task!==null,'Action introuvable',404);
        ensure((bool)$task['deleted']===$restore && $task['rev']===($p['rev']??null),'Cette action a changé. Actualisez le tableau.',409);
        $comments=$s->all("SELECT id,data,rev,kind FROM records WHERE exercise=? AND kind='comment'
            AND json_extract(data,'$.action')=? AND deleted=?",[$year,$id,(int)$restore]);
        foreach ([$task,...$comments] as $entry) {
            $data=decode($entry['data']);
            if ($restore) {
                foreach ([$data,...($data['references']??[])] as $ref) {
                    if (!empty($ref['document'])) ensure(self::linked($s,$year,'document',$ref['document']),
                        'Restaurez d’abord les PDF associés depuis la corbeille de Documents.',409);
                }
                self::validate($s,$year,$entry['kind'],$data,true);
            }
            $rev=$entry['rev']+1;
            $s->run('UPDATE records SET deleted=?,rev=?,author=?,changed=? WHERE exercise=? AND kind=? AND id=?',
                [(int)!$restore,$rev,$portal->user->id,now(),$year,$entry['kind'],$entry['id']]);
            $s->change($year,$portal->user,$entry['kind'].':'.$entry['id'],$restore?null:$data,$restore?$data:null,$rev);
        }
        if (!$restore) $s->run('DELETE FROM notifications WHERE exercise=? AND target=?',[$year,$id]);
        return ['id'=>$id,'rev'=>$task['rev']+1,'comments'=>count($comments)];
    }

    public static function save(Portal $portal,string $year,array $p,?string $pdf=null,?string $batch=null,bool $restore=false,bool $simulate=false,?array $copy=null,?string $carryOrigin=null): array {
        $s=$portal->s;
        $portal->user->editor();
        ensure($s->year($year)['state']!=='Archivé','Exercice archivé',403);
        $kind=plain($p['kind']??null);
        Modules::checkRecord($s,$kind,$batch);
        if ($kind==='comment' && !empty($p['data']['action'])) Modules::check($s,'action');
        $id=isset($p['id'])?plain($p['id'],64):identifier();
        $row=$s->one('SELECT * FROM records WHERE exercise=? AND kind=? AND id=?',[$year,$kind,$id]);
        ensure(!isset($p['id'])||$row!==null,'Objet introuvable',404);
        ensure($kind!=='document'||empty($row['deleted']),'Ce PDF est dans la corbeille. Restaurez-le depuis Documents.',409);
        ensure(!in_array($kind,['action','comment'],true)||empty($row['deleted']),
            'Cette action est dans la corbeille. Restaurez-la depuis Actions.',409);
        $old=$row?decode($row['data']):null;
        $rev=$row['rev']??0;
        ensure($rev===($p['rev']??null),'Objet modifié depuis son ouverture',409,['current'=>['rev'=>$rev,'value'=>$old]]);
        ensure(is_array($p['data']??null),'Données attendues');
        // Une ancienne fenêtre peut encore déplacer une action sans connaître ces champs.
        // Une valeur vide explicite efface le champ. Une restauration reprend sa version.
        if ($kind==='action' && $old && !$restore) {
            $p['data']+=array_intersect_key($old,array_flip([...self::ACTION_DETAILS,'pinned']));
        }
        $p['data']=Modules::preserveLinks($s,$kind,$p['data'],$old);
        $data=self::validate($s,$year,$kind,$p['data'],$restore);
        if (!$restore && in_array($kind,['budget','expense'],true)) {
            preg_match('/^(671\d{5})(?=\s|·|$)/u',$data['category'],$account);
            if ($account || str_starts_with($data['accountCode']??'','671')) {
                ensure($kind==='expense','Les travaux sont hors budget courant.');
                ensure(!empty($data['work']),'Sélectionnez le chantier concerné par cette dépense de travaux.');
                if ($account) {
                    ensure(($data['accountCode']??$account[1])===$account[1],'La catégorie et le compte de travaux diffèrent.');
                    $data['accountCode']=$account[1];
                }
            }
        }
        // Provenance créée exclusivement par le service de report. Une modification
        // ou la restauration d’une ancienne version ne peut pas la remplacer.
        if ($kind==='action') {
            $origin=$old['carryOrigin']??$carryOrigin;
            if ($origin!==null) $data['carryOrigin']=$origin;
        }
        $key=self::uniqueKey($kind,$data);
        if ($kind==='expense' && $row===null) {
            ensure(!$s->hasExpenseKey($year,$key),'Doublon, vérifier la référence ou le poste',409);
        } elseif ($key!==null) {
            foreach ($s->all('SELECT data FROM records WHERE exercise=? AND kind=? AND id<>? AND deleted=0',[$year,$kind,$id]) as $other) {
                ensure(self::uniqueKey($kind,decode($other['data']))!==$key,'Doublon, vérifier la référence ou le poste',409);
            }
        }
        if ($kind==='document') {
            if ($pdf && $copy===null) {
                ensure(!in_array($old['file']??null,$old['restrictedFiles']??[],true),
                    'Pour remplacer cette version réservée au Conseil, préparez une copie collective.',409);
            }
            if ($restore) {
                $file=$p['data']['file'];
                ensure((bool)$s->one('SELECT 1 FROM files WHERE exercise=? AND document=? AND id=?',[$year,$id,$file]),'Version indisponible');
            } else $file=$pdf?Vault::put($s,$year,$id,$pdf,$simulate,true):($old['file']??null);
            ensure((bool)$file,'Joindre un PDF');
            // Ni le formulaire ni la restauration d'une ancienne fiche ne peuvent lever une alerte.
            if (!empty($old['restrictedFiles'])) {
                $data['restrictedFiles']=$old['restrictedFiles'];
                if (in_array($file,$data['restrictedFiles'],true)) {
                    ensure($restore || !$data['share'],'Cette version est réservée au Conseil. Préparez une copie collective.',409);
                    $data['share']=false;
                }
            }
            $data['file']=$file;
            $data['version']=($old['version']??0)+(int)($pdf!==null||$restore);
            // La correspondance appartient à la version et non au formulaire de métadonnées.
            if ($copy!==null) $data+=$copy;
            elseif (!$pdf) {
                $versionData=$restore?$p['data']:$old;
                if (isset($versionData['originalPages'],$versionData['originalCount']))
                    $data+=array_intersect_key($versionData,['originalPages'=>true,'originalCount'=>true]);
            }
            if (isset($old['filename'])) $data['filename']=$old['filename'];
        } else ensure(!$pdf,'Type de dépôt inconnu');
        ++$rev;
        $s->run('INSERT INTO records(exercise,kind,id,data,rev,author,changed,deleted) VALUES(?,?,?,?,?,?,?,0)
            ON CONFLICT(exercise,kind,id) DO UPDATE SET data=excluded.data,rev=excluded.rev,author=excluded.author,changed=excluded.changed,deleted=0',
            [$year,$kind,$id,encode($data),$rev,$portal->user->id,now()]);
        $s->change($year,$portal->user,$kind.':'.$id,$old,$data,$rev,$batch);
        return compact('id','rev');
    }
}
