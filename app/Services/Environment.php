<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une valeur explicite, même vide, a priorité sur la configuration des versions 1.1 et 1.2. */
final class Environment {
    public const DOCKER_ROOT='/var/lib/copro-finance';
    private static ?string $installedPortal=null;

    public static function get(string $key): string|false {
        $value=getenv('COPRO_FINANCE_'.$key);
        if ($key==='PORTAL' && $value==='auto' && self::get('DOCKER')==='1') return self::automaticHttp()??'auto';
        if ($value!==false) return $value;
        $previous=getenv('ORIGINE_'.$key);
        if ($previous!==false || $key==='DOCKER' || self::get('DOCKER')!=='1') return $previous;
        return match ($key) {
            // Anciennes commandes sans variables, publiées sur la boucle locale en 8080.
            'PORTAL'=>self::automaticHttp()??(getenv('COPRO_FINANCE_PORT')===false?'http://127.0.0.1:8080':'auto'),
            'DB_DRIVER'=>self::get('DB_HOST') || self::get('DB_PASSWORD_FILE')?'mariadb':'sqlite',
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

    /** Seule l’installation validée avec le code privé fixe l’adresse. Aucun hôte DNS ni en-tête de proxy. */
    private static function automaticHttp(): ?string {
        $port=getenv('COPRO_FINANCE_PORT');
        // La 1.5.16 utilisait 8589. Seule l’adresse déjà validée peut conserver cet ancien défaut.
        if ($port===false) $port=str_ends_with(self::$installedPortal??'',':8589')?'8589':'8080';
        if (!preg_match('~^[1-9][0-9]{0,4}$~D',$port) || (int)$port>65535) return null;
        $suffix=$port==='80'?'':':'.$port;
        $url=self::$installedPortal??'http://'.($_SERVER['HTTP_HOST']??'127.0.0.1'.$suffix);
        if (!preg_match('~^http://(localhost|[0-9.]{7,15})'.preg_quote($suffix,'~').'$~D',$url,$parts)) return null;
        $allow=getenv('COPRO_FINANCE_ALLOW_HTTP_LAN');
        $local=in_array($parts[1],['localhost','127.0.0.1'],true);
        return $local || (($allow===false || $allow==='1') && self::privateIPv4($parts[1])) ? $url : null;
    }

    /** Une adresse explicite reste prioritaire, y compris derrière un proxy HTTPS. */
    public static function lanOrigin(): ?string {
        if (self::get('DOCKER')!=='1') return null;
        $url=getenv('COPRO_FINANCE_PORTAL');
        if ($url==='auto' || ($url===false && getenv('ORIGINE_PORTAL')===false)) return self::automaticHttp();
        if (getenv('COPRO_FINANCE_ALLOW_HTTP_LAN')!=='1') return null;
        if (!is_string($url) || !preg_match('~^http://([0-9.]{7,15})(?::([1-9][0-9]{0,4}))?$~D',$url,$m)
            || !self::privateIPv4($m[1]) || (int)($m[2]??80)>65535) return null;
        return ($m[2]??'')==='80'?'http://'.$m[1]:$url;
    }

    /** Même volume Docker remonté sous son nouveau chemin. Ne jamais modifier les chemins personnalisés. */
    public static function containerPaths(array $cfg): array {
        if (self::get('DOCKER')!=='1') return $cfg;
        self::$installedPortal=is_string($cfg['portal']??null)?$cfg['portal']:null;
        if (($cfg['storage']??null)==='/var/lib/origine/storage' &&
            self::get('STORAGE')==='/var/lib/copro-finance/storage' &&
            self::get('CONFIG')==='/var/lib/copro-finance/local.php') {
            $cfg['storage']=self::get('STORAGE');
        }
        if (($cfg['public']??null)==='/var/www/origine/public') $cfg['public']='/var/www/copro-finance/public';
        return $cfg;
    }
}
