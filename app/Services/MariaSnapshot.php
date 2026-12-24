<?php
declare(strict_types=1);
namespace CoproFinance;
use PDO;

/** Les archives gardent le format SQLite lisible par les deux moteurs. */
final class MariaSnapshot {
    // Liste positive dans l'ordre des dépendances. Les comptes, sessions, secrets et accès MCP restent exclus.
    private const TABLES=['schema_migrations','exercises','records','fields','history','files','publications','events',
        'audit','imports','preferences','notifications','syndic_exchanges','syndic_answers','syndic_documents',
        'syndic_uploads','portal_session_policy','portal_modules','document_models','action_labels','document_redactions','portal_contacts'];
    public static function reference(string $path=':memory:'): PDO {
        $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA foreign_keys=ON; CREATE TABLE schema_migrations(version TEXT PRIMARY KEY, changed TEXT NOT NULL)');
        foreach (glob(dirname(__DIR__,2).'/migrations/[0-9][0-9][0-9].sql') as $script) $db->exec(file_get_contents($script));
        return $db;
    }
    public static function check(Store $s): array {
        ensure($s->isMaria(),'Moteur MariaDB requis.');
        $versions=array_map('basename',glob(dirname(__DIR__,2).'/migrations/mariadb/*.sql'));
        ensure(array_column($s->all('SELECT version FROM schema_migrations ORDER BY version'),'version')===$versions,
            'Version de schéma MariaDB incomplète. Vérifiez les migrations.',503);
        // Une copie soumise aux contraintes communes contrôle les références et les montants sans DDL serveur.
        $s->tx(fn()=>self::copy($s,self::reference()),false);
        return ['mariadb'=>$s->version(),'integrity'=>'ok','foreignKeys'=>0];
    }
    public static function write(Store $s,string $path): void {
        ensure($s->isMaria() && !file_exists($path) && !is_link($path),'Destination de sauvegarde indisponible.');
        $db=self::reference($path);
        $s->tx(fn()=>self::copy($s,$db),false);
    }
    private static function copy(Store $s,PDO $db): void {
        $db->beginTransaction();
        try {
            foreach (self::TABLES as $table) {
                // Une sauvegarde de maintenance peut précéder les dernières migrations.
                if (in_array($table,['portal_session_policy','portal_contacts'],true) && !$s->hasTable($table)) continue;
                if ($table==='document_redactions' && !$s->one("SELECT 1 FROM schema_migrations WHERE version='016.sql'")) continue;
                $columns=array_column($db->query("PRAGMA table_info($table)")->fetchAll(),'name');
                $names='`'.implode('`,`',$columns).'`';
                $marks=implode(',',array_fill(0,count($columns),'?'));
                $put=$db->prepare("INSERT INTO `$table`($names) VALUES($marks)");
                $order=in_array($table,['records','history','syndic_documents','syndic_uploads'],true)?' ORDER BY rowid':'';
                $filter=$table==='portal_contacts'?' WHERE account_id IS NULL':'';
                $rows=$s->db->query("SELECT $names FROM `$table`".$filter.$order);
                while ($row=$rows->fetch(PDO::FETCH_NUM)) $put->execute($row);
                $rows->closeCursor();
            }
            // Les déclencheurs d’ajout de dépenses réinitialisent l’approbation lors de la copie.
            $approval=$db->prepare('UPDATE exercises SET actual_status=? WHERE id=?');
            foreach ($s->all('SELECT actual_status,id FROM exercises') as $year) $approval->execute(array_values($year));
            ensure(!$db->query('PRAGMA foreign_key_check')->fetch(),'Références incompatibles dans la sauvegarde.',409);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
