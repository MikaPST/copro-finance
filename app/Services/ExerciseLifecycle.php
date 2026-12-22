<?php
declare(strict_types=1);
namespace CoproFinance;

final class ExerciseLifecycle {
    /** Seul le Conseil compare le travail en cours à ce que voient les copropriétaires. */
    public static function publicationStatus(Portal $portal,array $view): array {
        $portal->user->editor();
        $year=$view['exercise']['id'];
        $hasPublication=$view['exercise']['state']!=='Archivé'
            && (bool)$portal->s->one('SELECT 1 FROM publications WHERE exercise=? LIMIT 1',[$year]);
        // published() sélectionne le dernier instantané accessible, même si sa
        // révision précède le brouillon. Une ancienne publication peut contenir
        // des montants partagés individuellement sans avoir de financialSummary.
        $publicationWithoutFigures=$hasPublication && self::hasFigures($view)
            && !self::hasFigures($portal->published($year));
        return compact('hasPublication','publicationWithoutFigures');
    }

    private static function hasFigures(array $view): bool {
        $totals=$view['totals']??Finance::totals($view);
        // Un solde nul est une information. Les compteurs de suivi du Conseil ne sont pas des montants.
        if (array_filter($totals['budgets'],'is_numeric') || isset($totals['works'])) return true;
        $activity=$totals['collective']??Finance::activity($view['records']);
        return isset($activity['workBudget']);
    }

    public static function state(Portal $portal,string $year): array {
        $portal->user->administrator();
        $current=$year===''?[
            'canDelete'=>false,'hasData'=>false,'everPublished'=>false,
            'counts'=>['records'=>0,'files'=>0,'fields'=>0]
        ]:self::describe($portal->s,$portal->s->year($year));
        $current['deletions']=$portal->s->all(
            "SELECT exercise,changed,author,author_name,author_role,rev
             FROM audit WHERE action='suppression' AND target='exercice' AND result='OK'
             ORDER BY id DESC LIMIT 20"
        );
        return $current;
    }

    private static function describe(Store $s,array $row): array {
        $year=$row['id'];
        $counts=[];
        foreach (['records','files','fields'] as $table) {
            $counts[$table]=(int)$s->one("SELECT count(*) n FROM $table WHERE exercise=?",[$year])['n'];
        }
        $publication=$s->one("SELECT rev,json_type(body,'$.financialSummary') AS figures FROM publications
            WHERE exercise=? ORDER BY rev DESC LIMIT 1",[$year]);
        $everPublished=(bool)$publication;
        $needsIndicators=$row['state']==='Publié' && $publication && $publication['rev']===$row['rev'] && !$publication['figures'];
        $initial=decode($row['initial']);
        // Les noms de postes et la liste de justificatifs copiés depuis un modèle ne sont pas des données d'exercice.
        $hasData=array_sum($counts)>0 ||
            ($s->hasTable('action_labels') && (bool)$s->one('SELECT 1 FROM action_labels WHERE exercise=? LIMIT 1',[$year])) ||
            (bool)$s->one('SELECT 1 FROM history WHERE exercise=? LIMIT 1',[$year]) ||
            (bool)$s->one('SELECT 1 FROM events WHERE exercise=? LIMIT 1',[$year]) ||
            self::hasInitialData($initial);
        $canDelete=$row['state']==='Brouillon' && !$everPublished;
        return compact('canDelete','hasData','everPublished','counts','needsIndicators');
    }

    private static function hasInitialData(array $initial): bool {
        if (!empty($initial['items']) || !empty($initial['sources']) || array_filter($initial['charts']??[])
            || in_array(true,$initial['documentChecks']??[],true) ||
            trim((string)($initial['summary']??''))!=='' || trim((string)($initial['generalNotes']??''))!=='') return true;
        foreach ($initial['budgets']??[] as $amount) {
            if ($amount!==null) return true;
        }
        foreach ($initial['budgetRows']??[] as $row) {
            foreach (array_slice($row,1,3) as $amount) {
                if ($amount!==null) return true;
            }
        }
        return false;
    }

    public static function delete(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        ensure((bool)preg_match('/^\d{4}-\d{4}$/D',$year),'Exercice explicite requis',400);
        $s=$portal->s;
        $paths=$s->tx(function() use ($portal,$s,$year,$p) {
            $row=$s->year($year);
            ensure($row['rev']===($p['rev']??null),'La version a changé, relire avant suppression',409);
            $info=self::describe($s,$row);
            ensure($info['canDelete'],'Seul un brouillon jamais publié peut être supprimé',409);
            ensure(($p['confirm']??null)===true,'Suppression à confirmer',400);
            ensure(!$info['hasData'] || ($p['identifier']??null)===$year,'Recopier exactement l’identifiant de l’exercice',400);
            $paths=self::vaultFiles($s,$year);
            foreach (['notifications','imports','events','history','fields','files','records'] as $table) {
                $s->run("DELETE FROM $table WHERE exercise=?",[$year]);
            }
            $s->run('DELETE FROM exercises WHERE id=?',[$year]);
            $s->audit($year,$portal->user,'suppression','exercice',$row['rev']);
            return $paths;
        });
        // Les fichiers restent disponibles si la transaction échoue. Après validation,
        // leurs identifiants ne sont plus résolus par le coffre.
        foreach ($paths as $path) {
            if (!@unlink($path) && (file_exists($path)||is_link($path))) {
                error_log('Copro Finance · nettoyage du coffre à vérifier après suppression de '.$year);
            }
        }
        return ['deleted'=>$year];
    }

    private static function vaultFiles(Store $s,string $year): array {
        $files=$s->all('SELECT id FROM files WHERE exercise=?',[$year]);
        if (!$files) return [];
        $vault=Vault::child($s->root,'vault',true);
        $paths=[];
        foreach ($files as $file) {
            $id=$file['id'];
            ensure((bool)preg_match('/^[a-f0-9]{32}$/D',$id),'Identifiant de pièce inattendu',409);
            $candidate=$vault.DIRECTORY_SEPARATOR.$id;
            if (file_exists($candidate)||is_link($candidate)) $paths[]=Vault::child($vault,$id);
        }
        return $paths;
    }
}
