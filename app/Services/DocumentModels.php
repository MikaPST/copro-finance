<?php
declare(strict_types=1);
namespace CoproFinance;

/** Règles communes à la résidence, confirmées dans la transaction du dépôt. */
final class DocumentModels {
    private const LIMIT=500;
    private const TARGET='modèle de lecture';
    private const REDACTION_TARGET='faux positif de masquage';
    private const STALE='Le modèle a changé. Actualisez les modèles avant de continuer.';
    private const STALE_REDACTION='Une correction de masquage a changé. Relisez les pages concernées avant de continuer.';

    public static function list(Portal $portal): array {
        $portal->user->editor();
        return [...self::rows($portal->s),...self::rows($portal->s,true)];
    }

    // Les deux listes partagent la vue de gestion, jamais les clés de recherche ni les quotas.
    private static function rows(Store $s,bool $redaction=false): array {
        $table=$redaction?'document_redactions':'document_models';
        if (!$s->hasTable($table)
            || !$s->one('SELECT 1 FROM schema_migrations WHERE version=?',[$redaction?'016.sql':'009.sql'])) return [];
        $fields=$redaction?"'redaction' AS scope,code AS type,'' AS category,'' AS account":'scope,type,category,account';
        $rows=$s->all("SELECT `key`,$fields,enabled,rev,year,changed FROM $table ORDER BY changed DESC,`key`");
        foreach ($rows as &$row) {
            $row['enabled']=(bool)$row['enabled'];
            $row['rev']=(int)$row['rev'];
        }
        return $rows;
    }

    private static function writable(Portal $portal,string $year,bool $redaction=false): Store {
        $s=$portal->s;
        ensure($s->year($year)['state']!=='Archivé','Exercice archivé',403);
        if (!$s->one('SELECT 1 FROM schema_migrations WHERE version=?',[$redaction?'016.sql':'009.sql'])) {
            ensure(!$s->isMaria(),'Mettez le schéma MariaDB à jour avant la mémorisation.',409,
                $redaction?['staleRedaction'=>true]:[]);
            ensure((bool)$s->one("SELECT 1 FROM schema_migrations WHERE version='007.sql'"),'Mettre le schéma à jour avant la mémorisation.',409);
            $s->schema();
        }
        return $s;
    }

    private static function key(array $p): string {
        $key=$p['key']??null;
        ensure(is_string($key) && preg_match('/^[a-f0-9]{64}$/D',$key)===1,'Empreinte de modèle invalide.');
        return $key;
    }

    // Une suspension peut intervenir pendant que le second membre relit la pièce.
    public static function checkSuggestions(Portal $portal,mixed $used): void {
        $portal->user->editor();
        ensure(is_array($used) && array_is_list($used) && count($used)<=self::LIMIT,'Sélection de modèles invalide.');
        $models=array_column(self::rows($portal->s),null,'key');
        foreach ($used as $item) {
            ensure(is_array($item),'Référence de modèle invalide.');
            $model=$models[self::key($item)]??null;
            ensure($model && $model['enabled'] && $model['rev']===($item['rev']??null),
                'Une suggestion a changé pendant la vérification. Vérifiez à nouveau les champs proposés.',409,['staleModel'=>true]);
        }
    }

    public static function manage(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $key=self::key($p);
        $op=$p['op']??null;
        ensure(in_array($op,['enable','disable','delete'],true),'Opération inconnue sur le modèle.');
        // Les modèles de classement historiques sont adressés sans champ scope.
        $redaction=array_key_exists('scope',$p);
        ensure(!$redaction || $p['scope']==='redaction','Portée de correction inconnue.');
        $table=$redaction?'document_redactions':'document_models';
        $s=self::writable($portal,$year,$redaction);
        $row=$s->one("SELECT enabled,rev FROM $table WHERE `key`=?",[$key]);
        ensure($row && $row['rev']===($p['rev']??null),$redaction?self::STALE_REDACTION:self::STALE,409,
            $redaction?['staleRedaction'=>true]:[]);
        if ($op==='delete') {
            $s->run("DELETE FROM $table WHERE `key`=?",[$key]);
        } else {
            $enabled=(int)($op==='enable');
            if ($row['enabled']===$enabled) return self::list($portal);
            $s->run("UPDATE $table SET enabled=?,changed=?,rev=rev+1 WHERE `key`=?",[$enabled,now(),$key]);
        }
        $action=match($op){'enable'=>'activation','disable'=>'désactivation','delete'=>'suppression'};
        $s->audit($year,$portal->user,$action,$redaction?self::REDACTION_TARGET:self::TARGET,$row['rev']+1);
        return self::list($portal);
    }

    /** Seulement pour une copie validée par CollectiveCopy, dans la transaction de documentApply.
     * La position est celle de la page finale. Ni celle-ci ni les originaux ne sont mémorisés. */
    public static function confirmRedactions(Portal $portal,string $year,array $copy,string $hash,mixed $rules): void {
        $portal->user->editor();
        $pages=count($copy['originalPages']);
        ensure(is_array($rules) && array_is_list($rules) && count($rules)<=$pages && $pages<=200,
            'Une seule correction de masquage par page conservée est possible.');
        if (!$rules) return;
        $s=self::writable($portal,$year,true);
        $models=array_column(self::rows($s,true),null,'key');
        $seen=$requested=$pending=[];
        foreach ($rules as $rule) {
            ensure(is_array($rule) && count($rule)===4,'Correction de masquage invalide.');
            $key=self::key($rule);
            $page=$rule['page']??null;
            $code=$rule['code']??null;
            $rev=$rule['rev']??null;
            ensure(is_int($page) && $page>=1 && $page<=$pages && !isset($seen[$page]),
                'Page absente ou répétée dans les corrections de masquage.');
            ensure(in_array($code,['representative','identity'],true) && is_int($rev) && $rev>=0,
                'Alerte ou révision non admise pour la mémorisation.');
            ensure($key!==$hash,'Une empreinte de fichier ne peut pas identifier une correction.');
            $seen[$page]=true;
            // Une annexe identique peut apparaître plusieurs fois dans le même lot.
            ensure(!isset($requested[$key]) || $requested[$key]===[$code,$rev],'Corrections de masquage contradictoires.');
            $requested[$key]=[$code,$rev];
            $old=$models[$key]??null;
            ensure($old ? $old['enabled'] && $old['type']===$code && ($rev===0 || $old['rev']===$rev) : $rev===0,
                self::STALE_REDACTION,409,['staleRedaction'=>true]);
            if (!$old) $pending[$key]=$code;
        }
        if (!$pending) return;
        ensure(count($models)+count($pending)<=self::LIMIT,
            strtr(I18n::t('Limite de {limit} corrections atteinte. Oubliez des corrections ou continuez sans mémoriser.'),['{limit}'=>self::LIMIT]),409,['staleRedaction'=>true]);
        ensure(!$s->one('SELECT 1 FROM files WHERE sha256 IN (SELECT value FROM json_each(?)) LIMIT 1',[encode(array_keys($pending))]),
            'Une empreinte de fichier ne peut pas identifier une correction.');
        // Une correction oubliée puis confirmée de nouveau invalide les anciennes relectures.
        $rev=1+(int)$s->one("SELECT max(rev) AS rev FROM audit WHERE target=? AND action='suppression'",[self::REDACTION_TARGET])['rev'];
        foreach ($pending as $key=>$code) {
            $s->run('INSERT INTO document_redactions(`key`,code,enabled,rev,year,changed) VALUES(?,?,1,?,?,?)',
                [$key,$code,$rev,$year,now()]);
            $s->audit($year,$portal->user,'mémorisation',self::REDACTION_TARGET,$rev);
        }
    }

    /** La liste d'identifiants provient du dépôt, jamais des demandes de mémorisation. */
    private static function expenses(Store $s,string $year,array $ids): array {
        $rows=$s->all("SELECT id,data FROM records WHERE exercise=? AND kind='expense' AND deleted=0 AND rev=1
            AND id IN (SELECT value FROM json_each(?))",[$year,encode($ids)]);
        ensure(count($rows)===count($ids),'Écritures du dépôt introuvables.',409);
        $entries=[];
        foreach ($rows as $row) $entries[$row['id']]=decode($row['data']);
        return $entries;
    }

    private static function ordinary(array $entry): bool {
        return $entry['type']!=='Provision' && empty($entry['work']) && ($entry['transferGroup']??'')===''
            && empty($entry['garageShare']) && ($entry['nature']??'')!=='Ventilation interne'
            && !str_starts_with($entry['accountCode']??'','671');
    }

    public static function learn(Portal $portal,string $year,string $type,array $ids,array $requests): void {
        $portal->user->editor();
        if (!$requests) return;
        ensure(array_is_list($requests) && count($requests)<=50,'Limite de 50 modèles par dépôt.');
        ensure(in_array($type,['document','expense','statement','meeting','contract','budget','quote'],true),'Type de document inconnu.');
        $s=self::writable($portal,$year);
        $models=array_column(self::rows($s),null,'key');
        $count=count($models);
        $pending=[];
        $expenses=null;
        foreach ($requests as $request) {
            ensure(is_array($request) && count($request)===4,'Demande de mémorisation invalide.');
            $key=self::key($request);
            $scope=$request['scope']??null;
            $rev=$request['rev']??null;
            $index=$request['index']??null;
            ensure(in_array($scope,['type','supplier','account'],true) && is_int($rev) && $rev>=0
                && is_int($index) && (isset($ids[$index]) || ($index===0 && $type==='document')),'Portée, révision ou ligne de modèle invalide.');
            ensure(!isset($pending[$key]),'Modèle demandé plusieurs fois.');
            $category=$account='';
            if ($scope!=='type') {
                ensure($type===($scope==='supplier'?'expense':'statement'),'Portée incompatible avec le document.');
                $expenses??=self::expenses($s,$year,$ids);
                $entry=$expenses[$ids[$index]];
                ensure(self::ordinary($entry),'Impossible de mémoriser des travaux, une provision ou une ventilation.');
                $category=$entry['category'];
                if ($scope==='supplier') {
                    ensure(in_array($entry['type'],['Facture','Avoir'],true) && trim($entry['supplier']??'')!=='',
                        'Une facture ou un avoir avec fournisseur confirmé est requis.');
                } else {
                    $account=$entry['accountCode']??'';
                    ensure(preg_match('/^[0-9]{8}$/D',$account)===1,'Compte à huit chiffres requis.');
                    foreach ($expenses as $other) {
                        if (($other['accountCode']??'')===$account && self::ordinary($other))
                            ensure($other['category']===$category,'Plusieurs postes pour le même compte dans ce relevé.');
                    }
                }
            }
            $old=$models[$key]??null;
            ensure($rev===($old['rev']??0),self::STALE,409);
            if ($old) {
                ensure($old['enabled'],'Ce modèle est désactivé. Réactivez-le explicitement avant de le modifier.',409);
                ensure($old['scope']===$scope && $old['account']===$account,'Modèle incompatible avec cette règle.',409);
            } else $count++;
            $pending[$key]=compact('scope','type','category','account','rev');
        }
        ensure($count<=self::LIMIT,strtr(I18n::t('Limite de {limit} modèles atteinte. Supprimez les modèles inutilisés.'),['{limit}'=>self::LIMIT]),409);
        ensure(!$s->one('SELECT 1 FROM files WHERE sha256 IN (SELECT value FROM json_each(?)) LIMIT 1',[encode(array_keys($pending))]),
            'Une empreinte de fichier ne peut pas identifier un modèle.');
        // Après suppression, une ancienne révision ne doit pas viser une règle recréée avec la même clé.
        $first=1+(int)$s->one("SELECT max(rev) AS rev FROM audit WHERE target=? AND action='suppression'",[self::TARGET])['rev'];
        foreach ($pending as $key=>$rule) {
            $rev=$rule['rev']?$rule['rev']+1:$first;
            $s->run('INSERT INTO document_models(`key`,scope,type,category,account,enabled,rev,year,changed)
                VALUES(?,?,?,?,?,1,?,?,?) ON CONFLICT(`key`) DO UPDATE SET type=excluded.type,category=excluded.category,
                rev=excluded.rev,year=excluded.year,changed=excluded.changed',
                [$key,$rule['scope'],$rule['type'],$rule['category'],$rule['account'],$rev,$year,now()]);
            $s->audit($year,$portal->user,$rule['rev']?'correction':'mémorisation',self::TARGET,$rev);
        }
    }
}
