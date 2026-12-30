<?php
declare(strict_types=1);
namespace CoproFinance;
use PDO;

final class Store {
    public PDO $db;
    private array $newFiles=[];
    private bool $maria=false;
    /** Clés des dépenses actives par exercice, seulement pendant la transaction d’écriture. */
    private ?array $expenseKeys=null;
    public function created(string $path): void {$this->newFiles[]=$path;}
    public function __construct(public readonly string $root, bool $create = false, bool $readOnly = false,
        #[\SensitiveParameter] ?array $database=null) {
        ensure($database===null || in_array($database['driver']??null,['sqlite','mariadb'],true),'Moteur de base de données inconnu',503);
        $this->maria=($database['driver']??null)==='mariadb';
        if ($this->maria) {
            ensure(is_dir($root),'Dossier privé absent',503);
            $this->db=MariaDb::connect($database,$readOnly);
            ensure($create || $this->hasTable('schema_migrations'),'Base privée absente',503);
            return;
        }
        $path=$root.'/finance.sqlite';
        ensure(is_dir($root) && !is_link($path) && ($create || is_file($path)), 'Base privée absente',503);
        $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
        if ($readOnly) $options[\Pdo\Sqlite::ATTR_OPEN_FLAGS]=\Pdo\Sqlite::OPEN_READONLY;
        $this->db=new PDO('sqlite:'.$path,null,null,$options);
        if ($readOnly) $this->db->exec('PRAGMA query_only=ON');
        $this->db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    }
    public function isMaria(): bool {return $this->maria;}
    public function version(): string {
        return (string)$this->db->query($this->maria?'SELECT VERSION()':'SELECT sqlite_version()')->fetchColumn();
    }
    public function hasTable(string $name): bool {
        return (bool)$this->one($this->maria?
            "SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND table_name=?":
            "SELECT 1 FROM main.sqlite_master WHERE type='table' AND name=?",[$name]);
    }
    public function ensureEmpty(): void {
        if ($this->maria) MariaDb::ensureEmpty($this->db);
        else ensure(!$this->one('SELECT 1 FROM sqlite_master LIMIT 1'),'Cette base contient déjà des données.',409);
    }
    public function installSchema(): void {
        if ($this->maria) MariaDb::schema($this,true);
        else $this->tx(function() {
            $this->ensureEmpty();
            $this->schema();
        });
    }
    public function run(string $sql, array $args=[]): \PDOStatement {
        $s=$this->db->prepare($this->maria?MariaDb::sql($sql):$sql);
        $s->execute($args);
        return $s;
    }
    public function all(string $sql, array $args=[]): array {return $this->run($sql,$args)->fetchAll();}
    public function one(string $sql, array $args=[]): ?array {return $this->run($sql,$args)->fetch() ?: null;}
    public function hasExpenseKey(string $year,string $key): bool {
        if (isset($this->expenseKeys[$year])) return isset($this->expenseKeys[$year][$key]);
        // Même normalisation que la saisie manuelle, indépendamment de la collation du moteur.
        $rows=$this->run("SELECT data FROM records WHERE exercise=? AND kind='expense' AND deleted=0",[$year]);
        $keys=[];
        while (($data=$rows->fetchColumn())!==false) {
            $keys[Records::uniqueKey('expense',decode($data))]=true;
        }
        if ($this->expenseKeys!==null) $this->expenseKeys[$year]=$keys;
        return isset($keys[$key]);
    }
    public function tx(callable $fn, bool $write=true): mixed {
        if ($this->maria) $this->db->beginTransaction();
        else $this->db->exec($write?'BEGIN IMMEDIATE':'BEGIN');
        $this->newFiles=[];
        try {
            if ($write && $this->maria) {
                // Comme BEGIN IMMEDIATE, prendre le verrou avant de lire les révisions.
                ensure((bool)$this->one("SELECT version FROM schema_migrations WHERE version='001.sql' FOR UPDATE"),
                    'Schéma MariaDB incomplet',503);
            }
            if ($write) $this->expenseKeys=[];
            $result=$fn();
            if ($this->maria) $this->db->commit();
            else $this->db->exec('COMMIT');
            $this->newFiles=[];
            return $result;
        } catch (\Throwable $e) {
            if ($this->maria) {
                if ($this->db->inTransaction()) $this->db->rollBack();
            } else $this->db->exec('ROLLBACK');
            foreach ($this->newFiles as $path) if (is_file($path) && !is_link($path)) unlink($path);
            $this->newFiles=[];
            if ($this->maria && $e instanceof \PDOException && in_array($e->errorInfo[1]??null,[1205,1213],true)) {
                throw new Problem(409,'Une autre opération est en cours. Rechargez les données et réessayez.');
            }
            throw $e;
        } finally {
            $this->expenseKeys=null;
        }
    }
    public function schema(): void {
        if ($this->maria) {
            MariaDb::schema($this,false);
            return;
        }
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version TEXT PRIMARY KEY, changed TEXT NOT NULL)');
        foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') as $path) {
            $version=basename($path);
            if ($this->one('SELECT 1 FROM schema_migrations WHERE version=?',[$version])) continue;
            $this->db->exec(file_get_contents($path));
            $this->run('INSERT INTO schema_migrations VALUES(?,?)',[$version,now()]);
        }
    }
    public function year(string $year): array {
        return $this->one('SELECT * FROM exercises WHERE id=?',[$year]) ?? throw new Problem(404,'Exercice indisponible');
    }
    public function audit(string $year,?Identity $actor,string $action,string $target='',?int $rev=null,string $result='OK'): void {
        $args=[$year,$action,$target,$rev,$actor?->id??0,now(),$result];
        [$name,$role]=$actor?->historicalProfile()??[null,null];
        // Une sauvegarde de maintenance peut précéder la migration du schéma.
        if ($role===null) {
            $this->run('INSERT INTO audit(exercise,action,target,rev,author,changed,result) VALUES(?,?,?,?,?,?,?)',$args);
            return;
        }
        $this->run('INSERT INTO audit(exercise,action,target,rev,author,changed,result,author_name,author_role) VALUES(?,?,?,?,?,?,?,?,?)',
            [...$args,$name,$role]);
    }
    public function change(string $year,Identity $actor,string $target,mixed $before,mixed $after,int $rev,?string $batch=null,
        bool $keepPublished=false): void {
        // Une modification ordinaire remet aussi l’exercice en brouillon. Le conseil
        // doit d’abord demander explicitement sa réouverture depuis Exercices.
        if (!$keepPublished && $this->one("SELECT 1 FROM exercises WHERE id=? AND state='Publié'",[$year])) {
            ensure($actor->admin,'Exercice publié. Repassez en brouillon depuis Exercices ou contactez un administrateur.',403);
            ExerciseReopening::clear($this,$year);
        }
        $this->run('INSERT INTO events(exercise,target,before_value,after_value,rev,author,changed,batch,author_name,author_role) VALUES(?,?,?,?,?,?,?,?,?,?)',
            [$year,$target,encode($before),encode($after),$rev,$actor->id,now(),$batch,...$actor->historicalProfile()]);
        $this->audit($year,$actor,'modification',$target,$rev);
        $this->run($keepPublished?'UPDATE exercises SET rev=rev+1 WHERE id=?':
            "UPDATE exercises SET rev=rev+1,state='Brouillon' WHERE id=?",[$year]);
        if (isset($this->expenseKeys[$year]) && str_starts_with($target,'expense:')) {
            // Une édition ou une annulation peut libérer une clé. Relire au prochain ajout.
            if ($before===null && $after!==null) $this->expenseKeys[$year][Records::uniqueKey('expense',$after)]=true;
            else unset($this->expenseKeys[$year]);
        }
    }
}
