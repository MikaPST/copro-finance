<?php
declare(strict_types=1);
namespace CoproFinance;
use PDO;
use Pdo\Mysql;

/** Connexion et schéma de la base MariaDB dédiée à une résidence. */
final class MariaDb {
    public static function connect(#[\SensitiveParameter] array $config,bool $readOnly): PDO {
        ensure(class_exists(Mysql::class) && PHP_INT_SIZE===8,'PHP 64 bits avec PDO MySQL requis pour MariaDB.',503);
        $host=$config['host']??null;
        $port=$config['port']??3306;
        $name=$config['name']??null;
        $user=$config['user']??null;
        $password=$config['password']??null;
        $ca=$config['ca']??null;
        ensure(is_string($host) && (filter_var($host,FILTER_VALIDATE_IP) ||
            filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) &&
            is_int($port) && $port>=1 && $port<=65535,'Hôte ou port MariaDB invalide.');
        ensure(is_string($name) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$name)===1 &&
            !in_array(strtolower($name),['mysql','sys','information_schema','performance_schema'],true),
            'Nom de base MariaDB invalide ou réservé.');
        ensure(is_string($user) && strlen($user)<=128 && trim($user)!=='' && !str_contains($user,"\0") &&
            is_string($password) && !str_contains($password,"\0"),'Identifiants MariaDB invalides.');
        $options=[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>false,PDO::ATTR_TIMEOUT=>5,
            Mysql::ATTR_MULTI_STATEMENTS=>false,Mysql::ATTR_LOCAL_INFILE=>false
        ];
        if ($ca!==null && $ca!=='') {
            ensure(is_string($ca) && !str_contains($ca,"\0") && preg_match('~^(?:[a-zA-Z]:[\\\\/]|/)~D',$ca)===1
                && is_file($ca) && is_readable($ca),'Certificat d’autorité MariaDB indisponible.');
            $options[Mysql::ATTR_SSL_CA]=$ca;
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT]=true;
        }
        try {
            $db=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$user,$password,$options);
            if (isset($options[Mysql::ATTR_SSL_CA])) {
                $ssl=$db->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
                ensure(!empty($ssl[1]),'La connexion MariaDB ne permet pas de vérifier le chiffrement TLS.',503);
            }
            $version=(string)$db->query('SELECT VERSION()')->fetchColumn();
            ensure(preg_match('/^(?:5\.5\.5-)?(\d+\.\d+\.\d+).*mariadb/i',$version,$match)===1 &&
                version_compare($match[1],'10.11.0','>='),'MariaDB 10.11 ou plus récent requis.');
            $db->exec("SET NAMES utf8mb4 COLLATE utf8mb4_bin");
            $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION,NO_AUTO_VALUE_ON_ZERO'");
            $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $db->exec('SET SESSION innodb_lock_wait_timeout=5');
            if ($readOnly) $db->exec('SET SESSION TRANSACTION READ ONLY');
            return $db;
        } catch (\PDOException) {
            throw new Problem(503,'Connexion MariaDB impossible. Vérifiez le serveur, la base, les identifiants et les paramètres TLS.');
        }
    }

    /** Vérification préalable sans création de table, y compris sur un hébergement mutualisé. */
    public static function ensureEmpty(PDO $db): void {
        $privileges=$db->query(<<<'SQL'
            SELECT privilege_type FROM information_schema.user_privileges
            WHERE REPLACE(grantee,CHAR(39),'')=CURRENT_USER()
            UNION
            SELECT privilege_type FROM information_schema.schema_privileges
            WHERE REPLACE(grantee,CHAR(39),'')=CURRENT_USER() AND DATABASE() LIKE table_schema
            SQL)->fetchAll(PDO::FETCH_COLUMN);
        $missing=array_diff(['SELECT','INSERT','UPDATE','DELETE','CREATE','ALTER','INDEX','TRIGGER'],$privileges);
        ensure(!$missing,'Droits manquants sur la base MariaDB dédiée. Accordez '.implode(', ',$missing).'.',403);
        $occupied=$db->query(<<<'SQL'
            SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.routines WHERE routine_schema=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.events WHERE event_schema=DATABASE() LIMIT 1
            SQL)->fetchColumn();
        ensure(!$occupied,'Cette base MariaDB contient déjà des objets. Choisissez une base dédiée vide.',409);
    }

    /** Les DDL MariaDB valident implicitement les transactions. Les migrations sont donc
     * sérialisées à part et chacune des instructions peut être rejouée après une interruption. */
    public static function schema(Store $s,bool $install): void {
        $db=$s->db;
        ensure(!$db->inTransaction(),'Mise à jour MariaDB à exécuter hors transaction.',409);
        $root=dirname(__DIR__,2).'/migrations';
        $files=glob($root.'/mariadb/[0-9][0-9][0-9].sql');
        ensure($files && array_map('basename',$files)===array_map('basename',glob($root.'/[0-9][0-9][0-9].sql')),
            'Migrations MariaDB manquantes ou incompatibles.',503);
        $scripts=[];
        foreach ($files as $file) {
            $source=file_get_contents($file);
            ensure(is_string($source) && trim($source)!=='','Migration MariaDB illisible.',503);
            $scripts[basename($file)]=$source;
        }
        $lock='copro-finance:'.substr(hash('sha256',strtolower($db->query('SELECT DATABASE()')->fetchColumn())),0,48);
        ensure((bool)$s->one('SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired'],
            'Une installation est déjà en cours. Réessayez dans quelques instants.',409);
        try {
            if ($install || !$s->hasTable('schema_migrations')) self::ensureEmpty($db);
            $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(64) PRIMARY KEY, changed VARCHAR(32) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
            foreach ($scripts as $version=>$source) {
                if ($s->one('SELECT 1 FROM schema_migrations WHERE version=?',[$version])) continue;
                // Une seule instruction par bloc. PDO n'accepte jamais plusieurs commandes à la fois.
                foreach (preg_split('/;\s*(?:\r?\n|$)/',trim($source),-1,PREG_SPLIT_NO_EMPTY) as $statement) {
                    $db->exec($statement);
                }
                $s->run('INSERT INTO schema_migrations(version,changed) VALUES(?,?)',[$version,now()]);
            }
        } finally {
            $s->one('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }

    /** Adapter uniquement les constructions du dépôt. Les valeurs sont liées par PDO après ce passage. */
    public static function sql(string $sql): string {
        $sql=strtr($sql,[
            'accounts.sessions'=>'accounts_sessions','accounts.users'=>'accounts_users','accounts.attempts'=>'accounts_attempts',
            'COLLATE NOCASE'=>'COLLATE utf8mb4_unicode_ci',
            "json_each(?)"=>"JSON_TABLE(?, '$[*]' COLUMNS (value VARCHAR(128) PATH '$')) AS ids",
            "json_each(r.data,'$.restrictedFiles') WHERE value=f.id"=>
                "JSON_TABLE(r.data,'$.restrictedFiles[*]' COLUMNS (value VARCHAR(64) PATH '$')) AS rf WHERE rf.value=f.id",
            "json_each(r.data,'$.restrictedFiles') a"=>"JSON_TABLE(r.data,'$.restrictedFiles[*]' COLUMNS (value VARCHAR(64) PATH '$')) a",
            "json_extract(data,'$.version')"=>"CAST(JSON_VALUE(data,'$.version') AS SIGNED)",
            "json_extract(r.data,'$.originalCount')"=>"CAST(JSON_VALUE(r.data,'$.originalCount') AS SIGNED)"
        ]);
        // Un scalaire SQL doit rester sans guillemets. Les objets et tableaux restent sérialisés.
        $sql=preg_replace("~json_extract\(([\w.]+),('[$]\.(?:title|category|source|status|file|action|due|description|labels|pinned|priority)')\)~i",
            'JSON_VALUE($1,$2)',$sql);
        $sql=preg_replace("~json_type\(([\w.]+),('[$]\.[\w.]+')\)~i",'JSON_TYPE(JSON_EXTRACT($1,$2))',$sql);
        if (str_contains($sql,'ON CONFLICT(')) {
            $sql=preg_replace('~ON CONFLICT\([a-z_,`]+\) DO UPDATE SET~i','ON DUPLICATE KEY UPDATE',$sql);
            $sql=preg_replace('/\bexcluded\.([a-z_]+)/i','VALUES($1)',$sql);
        }
        return $sql;
    }
}
