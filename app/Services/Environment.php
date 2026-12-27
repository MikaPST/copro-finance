<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une valeur explicite, même vide, a priorité sur la configuration des versions 1.1 et 1.2. */
final class Environment {
    public static function get(string $key): string|false {
        $value=getenv('COPRO_FINANCE_'.$key);
        if ($value!==false) return $value;
        $previous=getenv('ORIGINE_'.$key);
        if ($previous!==false || $key==='DOCKER' || self::get('DOCKER')!=='1') return $previous;
        return match ($key) {
            'PORTAL'=>'http://127.0.0.1:8080',
            'DB_DRIVER'=>'sqlite',
            'CONFIG'=>'/var/lib/copro-finance/local.php',
            'STORAGE'=>'/var/lib/copro-finance/storage',
            'INSTALL_TOKEN_FILE'=>is_file('/run/secrets/installation')
                ? '/run/secrets/installation' : '/var/lib/copro-finance/installation.key',
            default=>false,
        };
    }

    /** Même volume Docker remonté sous son nouveau chemin. Ne jamais modifier les chemins personnalisés. */
    public static function containerPaths(array $cfg): array {
        if (self::get('DOCKER')!=='1') return $cfg;
        if (($cfg['storage']??null)==='/var/lib/origine/storage' &&
            self::get('STORAGE')==='/var/lib/copro-finance/storage' &&
            self::get('CONFIG')==='/var/lib/copro-finance/local.php') {
            $cfg['storage']=self::get('STORAGE');
        }
        if (($cfg['public']??null)==='/var/www/origine/public') $cfg['public']='/var/www/copro-finance/public';
        return $cfg;
    }
}
