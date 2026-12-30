<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

/** Le cœur WordPress garde la planification, les permissions et le remplacement en place. */
final class Updates {
    private static string $file;
    public static function register(string $file): void {
        self::$file=plugin_basename($file);
        add_filter('update_plugins_github.com',[self::class,'available'],10,3);
        add_filter('upgrader_pre_download',[self::class,'verify'],PHP_INT_MAX,4);
    }

    private static function client(): GitHubRelease {
        return new GitHubRelease(static function(string $url,int $max): array {
            $response=wp_safe_remote_get($url,[
                'timeout'=>20,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>$max+1,
                'cookies'=>[],'user-agent'=>'Copro-Finance-Connect',
            ]);
            if (is_wp_error($response)) throw new \RuntimeException('GitHub indisponible');
            return [(int)wp_remote_retrieve_response_code($response),wp_remote_retrieve_header($response,'location'),
                wp_remote_retrieve_body($response)];
        });
    }

    public static function available(mixed $other,array $data,string $file): mixed {
        if ($file!==self::$file || ($data['UpdateURI']??'')!==GitHubRelease::REPO) return $other;
        try {
            $asset=self::client()->inspect(true);
            // WordPress propose le bouton d’activation même à jour si le plugin figure dans no_update.
            if (!version_compare($asset['version'],$data['Version'],'>')) {
                return ['slug'=>'copro-finance-connect','version'=>$data['Version'],'package'=>'','url'=>GitHubRelease::REPO];
            }
            return ['slug'=>'copro-finance-connect','version'=>$asset['version'],'package'=>$asset['url'],
                'url'=>GitHubRelease::REPO.'/releases/tag/v'.$asset['portal']];
        } catch (\Throwable) {
            // Le site et l’authentification fonctionnent aussi en cas d’indisponibilité du registre.
            return false;
        }
    }

    public static function verify(mixed $reply,mixed $package,mixed $upgrader,array $extra): mixed {
        if (($extra['plugin']??'')!==self::$file || ($extra['action']??'update')!=='update') return $reply;
        if (is_wp_error($reply)) return $reply;
        $tmp=null;
        try {
            $installed=get_file_data(__DIR__.'/../copro-finance-connect.php',['release'=>'Version'])['release']??'';
            if ($installed==='' || !is_string($package) || $reply!==false) throw new \RuntimeException();
            $bytes=self::client()->download(true,$package,null,$installed);
            $tmp=wp_tempnam(GitHubRelease::PLUGIN);
            if (!$tmp || file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)) throw new \RuntimeException();
            return $tmp;
        } catch (\Throwable) {
            if ($tmp) wp_delete_file($tmp);
            return new \WP_Error('copro_finance_release',I18n::t('Mise à jour de Copro Finance Connect interrompue. Vérifiez la version et l’intégrité du ZIP sur GitHub puis relancez la recherche de mises à jour.'));
        }
    }
}
