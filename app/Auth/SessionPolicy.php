<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une durée d’inactivité commune à la résidence, distincte de la limite de connexion. */
final class SessionPolicy {
    public const MAX_AGE=28800;
    private const DEFAULT_MINUTES=360;
    private const CHOICES=[15,30,60,120,240,360];

    public static function prepare(Store $s): void {
        if ($s->hasTable('portal_session_policy')) return;
        if ($s->isMaria()) $s->schema();
        else $s->tx(fn()=>$s->schema());
    }

    private static function read(Store $s): array {
        $row=$s->hasTable('portal_session_policy')
            ? $s->one('SELECT minutes,rev,cutoff FROM portal_session_policy WHERE id=1') : null;
        if (!$row) {
            // Une mise à jour ne réactive pas les anciennes sessions déjà expirées à 30 min.
            $migration=$s->one("SELECT changed FROM schema_migrations WHERE version='018.sql'");
            $since=$migration?strtotime($migration['changed']):time();
            return ['minutes'=>self::DEFAULT_MINUTES,'rev'=>0,'cutoff'=>$since-1800];
        }
        ensure(in_array((int)$row['minutes'],self::CHOICES,true),'Durée de session incorrecte.',503);
        return array_map('intval',$row);
    }

    public static function settings(Store $s): array {
        $current=self::read($s);
        return ['minutes'=>$current['minutes'],'rev'=>$current['rev']];
    }

    public static function cutoff(Store $s,int $now): int {
        $current=self::read($s);
        return max($current['cutoff'],$now-$current['minutes']*60);
    }

    public static function activeRequest(string $action,bool $post): bool {
        // Les lectures de données (même différées après un changement d’écran) ne
        // prouvent aucune activité. Le navigateur signale séparément les gestes réels.
        return $post || in_array($action,['','password','pdf','syndicPdf'],true);
    }

    public static function save(Portal $portal,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        $current=self::read($s);
        ensure(($p['rev']??null)===$current['rev'],'La durée a changé. Actualisez la page avant de réessayer.',409);
        $minutes=$p['minutes']??null;
        ensure(in_array($minutes,self::CHOICES,true),'Choisissez une durée de session proposée.');
        if ($minutes!==$current['minutes']) {
            // Même un aller-retour du réglage entre deux requêtes ne ressuscite pas une session.
            $cutoff=max($current['cutoff'],time()-min($minutes,$current['minutes'])*60);
            $rev=$current['rev']+1;
            $s->run('INSERT INTO portal_session_policy(id,minutes,rev,cutoff) VALUES(1,?,?,?)
                ON CONFLICT(id) DO UPDATE SET minutes=excluded.minutes,rev=excluded.rev,cutoff=excluded.cutoff',
                [$minutes,$rev,$cutoff]);
            $s->audit('',$portal->user,'modification','Inactivité de session · '.$minutes.' min',$rev);
        }
        return self::settings($s);
    }
}
