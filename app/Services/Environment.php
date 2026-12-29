<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une valeur explicite, même vide, a priorité sur la configuration des versions 1.1 et 1.2. */
final class Environment {
    public const DOCKER_ROOT='/var/lib/copro-finance';

    public static function get(string $key): string|false {
        $value=getenv('COPRO_FINANCE_'.$key);
        if ($value!==false) return $value;
        $previous=getenv('ORIGINE_'.$key);
        if ($previous!==false || $key==='DOCKER' || self::get('DOCKER')!=='1') return $previous;
        return match ($key) {
            'PORTAL'=>'http://127.0.0.1:8080',
            'DB_DRIVER'=>'sqlite',
            'CONFIG'=>self::dockerConfig().'/local.php',
            'STORAGE'=>self::DOCKER_ROOT.'/storage',
            'INSTALL_TOKEN_FILE'=>is_file('/run/secrets/installation')
                ? '/run/secrets/installation' : self::dockerConfig().'/installation.key',
            default=>false,
        };
    }

    /** Les volumes déjà installés conservent leurs chemins d’origine. */
    private static function dockerConfig(): string {
        return is_dir(self::DOCKER_ROOT.'/config') ? self::DOCKER_ROOT.'/config' : self::DOCKER_ROOT;
    }

    public static function separateDocuments(string $storage): bool {
        return $storage===self::DOCKER_ROOT.'/storage' && self::get('DOCKER')==='1'
            && self::get('CONFIG')===self::DOCKER_ROOT.'/config/local.php';
    }

    public static function privateIPv4(string $ip): bool {
        return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false
            && preg_match('~^(?:10|172\.(?:1[6-9]|2[0-9]|3[01])|192\.168)\.~D',$ip)===1;
    }

    /** Origine HTTP explicitement choisie par l’hôte Docker, jamais dérivée d’un en-tête. */
    public static function lanOrigin(): ?string {
        if (self::get('DOCKER')!=='1' || getenv('COPRO_FINANCE_ALLOW_HTTP_LAN')!=='1') return null;
        $url=getenv('COPRO_FINANCE_PORTAL');
        if (!is_string($url) || !preg_match('~^http://([0-9.]{7,15})(?::([1-9][0-9]{0,4}))?$~D',$url,$m)
            || !self::privateIPv4($m[1]) || (int)($m[2]??80)>65535) return null;
        return ($m[2]??'')==='80'?'http://'.$m[1]:$url;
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
