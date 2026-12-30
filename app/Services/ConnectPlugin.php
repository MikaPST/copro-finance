<?php
declare(strict_types=1);
namespace CoproFinance;

/** Uniquement le connecteur livré avec cette version et deux adresses publiques. */
final class ConnectPlugin {
    public const VERSION='1.6.2';
    public const DIR='wordpress-integration/copro-finance-connect/';
    public const FILES=[
        'copro-finance-connect.php','LICENSE.txt','admin.css','admin.js','includes/Access.php','includes/ProfileIds.php',
        'includes/Admin.php','includes/Authority.php','includes/Departures.php','includes/Grants.php','includes/Link.php',
        'includes/Provider.php','includes/RoleDirectory.php','includes/settings.php',
        'includes/GitHubRelease.php','includes/Updates.php','includes/I18n.php','includes/translations.php',
        'includes/Palette.php','includes/MailLayout.php','includes/AdminNotice.php',
        'images/copro.png','images/mail-access.png','images/mail-access-ocean.png','images/mail-access-lavande.png',
        'images/mail-access-terracotta.png','images/mail-access-ardoise.png',
    ];

    public static function release(mixed $value): ?string {
        return is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}\z/', $value)
            ? $value : null;
    }

    /** Comparer au ZIP du portail. L’adresse d’administration vient uniquement de la liaison configurée. */
    public static function status(string $issuer,?string $installed): array {
        $installed=self::release($installed);
        $status=$installed===null?'unknown':match(version_compare($installed,self::VERSION)) {
            -1=>'update', 0=>'current', 1=>'newer',
        };
        return ['installed'=>$installed,'available'=>self::VERSION,'status'=>$status,
            'adminUrl'=>OidcClient::issuer($issuer).'/wp-admin/'];
    }

    public static function archive(?string $issuer=null,?string $portal=null): string {
        ensure(class_exists(\ZipArchive::class),'L’extension PHP ZIP est nécessaire.',503);
        $extra=null;
        if ($issuer!==null || $portal!==null) {
            $issuer=OidcClient::issuer($issuer??'');
            ensure($portal!==null && OidcClient::issuer($portal)===$portal && !parse_url($portal,PHP_URL_PATH),
                'Adresse du portail incorrecte.');
            ensure($portal!==$issuer,'Le site WordPress et le portail doivent avoir des adresses distinctes.');
            $extra=encode(['version'=>1,'issuer'=>$issuer,'portal'=>$portal]);
        }
        $path=tempnam(sys_get_temp_dir(),'cf-');
        $error='Impossible de préparer le connecteur. Vérifiez le paquet de l’application et le dossier temporaire.';
        ensure($path!==false,$error,503);
        try {
            $zip=new \ZipArchive();
            ensure($zip->open($path,\ZipArchive::OVERWRITE)===true,$error,503);
            $prefix='copro-finance-connect/';
            foreach (self::FILES as $name) {
                $file=dirname(__DIR__,2).'/'.self::DIR.$name;
                ensure(is_file($file) && !is_link($file) && $zip->addFile($file,$prefix.$name),$error,503);
            }
            if ($extra!==null) ensure($zip->addFromString($prefix.'preset.json',$extra),$error,503);
            ensure($zip->close(),$error,503);
            $blob=file_get_contents($path);
            ensure(is_string($blob) && $blob!=='',$error,503);
            return $blob;
        } finally {
            unset($zip);
            @unlink($path);
        }
    }
}
