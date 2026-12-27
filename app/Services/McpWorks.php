<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un chantier reste une fiche interne. Seul son code propre à cet accès permet le rattachement. */
final class McpWorks {
    public const ADD='ajouter_depenses_travaux';

    public static function granted(array $ctx,bool $write=false): bool {
        // Les anciens droits de création ne donnent pas accès au détail par chantier.
        $levels=$write?['direct']:['read','propose','direct'];
        return $ctx['kpi'] && in_array($ctx['featureModes']['work']??null,$levels,true)
            && in_array($ctx['featureModes']['expense']??null,$levels,true);
    }

    private static function code(array $ctx,string $year,string $id): string {
        return hash('sha256',encode(['chantier',$ctx['grant'],$year,$id]));
    }

    public static function resolve(Store $s,array $ctx,string $year,mixed $code): string {
        ensure(self::granted($ctx,true) && in_array($year,array_column($ctx['scope'],'id'),true),
            'Rattachement non autorisé.',403);
        Modules::check($s,'work');
        ensure(is_string($code),'Indiquez le code du chantier renvoyé par lister_chantiers.');
        foreach ($s->run("SELECT id FROM records WHERE exercise=? AND kind='work' AND deleted=0",[$year]) as $row) {
            if (hash_equals(self::code($ctx,$year,$row['id']),$code)) return $row['id'];
        }
        throw new Problem(403,'Chantier indisponible pour cet accès.');
    }

    public static function listing(Store $s,array $ctx,array $args): array {
        ensure(array_keys($args)===['exercice'] && is_string($args['exercice']),'Un identifiant d’exercice est requis.');
        $year=$args['exercice'];
        $exercise=array_column($ctx['scope'],null,'id')[$year]??null;
        ensure($exercise && self::granted($ctx),'Chantiers indisponibles pour cet accès.',403);
        Modules::check($s,'work');
        $files=$works=[];
        if (!empty($ctx['detail'])) {
            foreach (McpDocuments::available($s,$ctx['documents'],withPages:true) as $row) {
                if ($row['exercise']===$year) $files[$row['file']]=$row;
            }
        }
        $states=Records::schema()['work']['status'][1];
        foreach ($s->run("SELECT id,data FROM records WHERE exercise=? AND kind='work' AND deleted=0 ORDER BY id",[$year]) as $row) {
            $d=decode($row['data']);
            $sources=[];
            foreach ($d['references']??[] as $ref) {
                $file=$files[$ref['file']??'']??null;
                $page=$ref['page']??null;
                if (!$file || $file['id']!==($ref['document']??null) || !is_int($page) || $page<1 || $page>$file['pages']) continue;
                $sources[$file['file'].':'.$page]=['document'=>McpDocuments::code($ctx,$file),'page'=>$page];
            }
            $works[$row['id']]=['chantier'=>self::code($ctx,$year,$row['id']),
                'etat'=>in_array($d['status']??null,$states,true)?$d['status']:'Non renseigné',
                'budgetVoteCentimes'=>Finance::workBudget($d),'depensesCentimes'=>null,'ecritures'=>0,
                'sources'=>array_values($sources)];
        }
        foreach ($s->run("SELECT data FROM records WHERE exercise=? AND kind='expense' AND deleted=0",[$year]) as $row) {
            $d=decode($row['data']);
            $id=$d['work']??null;
            if (empty($id) || !isset($works[$id]) || $d['type']==='Provision') continue;
            $works[$id]['depensesCentimes']=($works[$id]['depensesCentimes']??0)+$d['amount'];
            ++$works[$id]['ecritures'];
        }
        return ['exercice'=>$exercise,'nombre'=>count($works),'chantiers'=>array_values($works)];
    }
}
