<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un seul réglage pour la résidence. Les droits restent ceux du profil connecté. */
final class Modules {
    private const OPTIONAL=['compare','meeting','action','assembly','saving','syndic','contract','work','review','notifications','question'];
    // « question » masque la page Analyses. Les fiches restent partagées entre
    // la revue, les réunions, les actions et les échanges autorisés avec le syndic.
    private const RECORD_MODULES=[
        'action'=>'action','assembly'=>'assembly','saving'=>'saving','check'=>'review',
        'contract'=>'contract','price'=>'contract','work'=>'work','quote'=>'work',
    ];
    private const LINKS=[
        'action'=>['contract'=>['contract'],'work'=>['work']],
        'meeting'=>['contract'=>['mandateSupplier','mandateStart','mandateEnd','mandatePages']],
    ];

    public static function settings(Store $s): array {
        // Une installation existante peut encore être ouverte avant la première configuration.
        $row=$s->hasTable('portal_modules')
            ? $s->one('SELECT disabled,rev FROM portal_modules WHERE id=1') : null;
        $disabled=$row?decode($row['disabled']):[];
        $enabled=[];
        foreach (self::OPTIONAL as $key) $enabled[$key]=!in_array($key,$disabled,true);
        return ['enabled'=>$enabled,'rev'=>$row['rev']??0];
    }

    public static function check(Store $s,string $key): void {
        ensure(self::settings($s)['enabled'][$key]??false,'Fonctionnalité désactivée par l’administrateur.',403);
    }

    public static function checkRecord(Store $s,string $kind,?string $batch): void {
        // Le moteur crée aussi des chantiers comptables depuis un relevé ou un PV.
        // L’identifiant de lot provient du service d’import, jamais du formulaire.
        if ($kind==='work' && $batch!==null) return;
        if (isset(self::RECORD_MODULES[$kind])) self::check($s,self::RECORD_MODULES[$kind]);
    }

    /** Modifier une action ou un PV ne doit jamais effacer les liens masqués. */
    public static function preserveLinks(Store $s,string $kind,array $data,?array $old): array {
        if (!isset(self::LINKS[$kind])) return $data;
        $active=self::settings($s)['enabled'];
        foreach (self::LINKS[$kind] as $module=>$fields) {
            if ($active[$module]) continue;
            foreach ($fields as $field) {
                ensure(!isset($data[$field]) || $data[$field]==='' || $data[$field]===($old[$field]??null),
                    'Impossible de modifier un lien vers une fonctionnalité désactivée.',403);
                if (isset($old[$field])) $data[$field]=$old[$field];
                else unset($data[$field]);
            }
        }
        return $data;
    }

    public static function save(Portal $portal,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        $current=self::settings($s);
        ensure(($p['rev']??null)===$current['rev'],'Un autre administrateur a modifié les options. Actualisez la page.',409);
        $values=$p['enabled']??null;
        // Une fenêtre ouverte avant l’ajout de l’option Analyses conserve son état.
        if (is_array($values) && count($values)===count(self::OPTIONAL)-1 && !array_key_exists('question',$values)) {
            $values['question']=$current['enabled']['question'];
        }
        ensure(is_array($values) && count($values)===count(self::OPTIONAL),'Sélection de fonctionnalités incomplète.');
        $disabled=[];
        foreach (self::OPTIONAL as $key) {
            ensure(is_bool($values[$key]??null),'Fonctionnalité inconnue ou choix invalide.');
            if (!$values[$key]) $disabled[]=$key;
        }
        ensure(($p['confirm']??null)===true,'Confirmez ces changements pour toute la résidence.',400);
        if ($values==$current['enabled']) return $current;
        if (!$s->one("SELECT 1 FROM schema_migrations WHERE version='008.sql'")) {
            ensure((bool)$s->one("SELECT 1 FROM schema_migrations WHERE version='007.sql'"),'Mettre le schéma à jour avant la configuration.',409);
            $s->schema();
        }
        $rev=$current['rev']+1;
        if (!$values['action'] && $s->hasTable('action_shares')) $s->run('DELETE FROM action_shares');
        $s->run('INSERT INTO portal_modules(id,disabled,rev,changed,author) VALUES(1,?,?,?,?)
            ON CONFLICT(id) DO UPDATE SET disabled=excluded.disabled,rev=excluded.rev,changed=excluded.changed,author=excluded.author',
            [encode($disabled),$rev,now(),$portal->user->id]);
        foreach ($values as $key=>$enabled) {
            if ($current['enabled'][$key]!==$enabled) $s->audit('',$portal->user,$enabled?'activation':'désactivation',$key,$rev);
        }
        return self::settings($s);
    }

    public static function visible(array $view,array $settings): array {
        $active=$settings['enabled'];
        foreach (self::RECORD_MODULES as $kind=>$module) {
            if ($active[$module]) continue;
            if ($kind==='work') {
                // Les KPI, le bilan et l’affectation des dépenses restent utilisables.
                $financial=array_flip(['title','amount','status','references','document']);
                foreach ($view['records'][$kind]??[] as $i=>$row) {
                    $view['records'][$kind][$i]['data']=array_intersect_key($row['data'],$financial);
                }
            } else unset($view['records'][$kind]);
        }
        foreach (self::LINKS as $kind=>$modules) {
            foreach ($modules as $module=>$fields) {
                if ($active[$module]) continue;
                foreach ($view['records'][$kind]??[] as $i=>$row) {
                    foreach ($fields as $field) unset($view['records'][$kind][$i]['data'][$field]);
                }
            }
        }
        if (!$active['action'] && isset($view['records']['comment'])) {
            $view['records']['comment']=array_values(array_filter($view['records']['comment'],fn($c)=>empty($c['data']['action'])));
        }
        foreach ($view['records']['action']??[] as $i=>$row) {
            unset($view['records']['action'][$i]['data']['carryOrigin']);
        }
        return $view;
    }
}
