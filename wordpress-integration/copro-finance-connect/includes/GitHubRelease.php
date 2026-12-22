<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

/** Même source de confiance pour le portail PHP et le connecteur WordPress. */
final class GitHubRelease {
    public const REPO = 'https://github.com/MikaPST/copro-finance';
    public const PLUGIN = 'copro-finance-connect.zip';
    private const API = 'https://api.github.com/repos/MikaPST/copro-finance/releases/';
    private const VERSION = '(?:0|[1-9]\d{0,5})(?:\.(?:0|[1-9]\d{0,5})){2}';

    /** Transport sans cookie, sans authentification et sans redirection automatique. */
    public function __construct(private readonly \Closure $get) {}

    private static function check(bool $valid): void {
        if (!$valid) throw new \RuntimeException('Impossible de vérifier la livraison officielle sur GitHub.');
    }

    private function fetch(string $url, int $limit, bool $download): string {
        [$code,$location,$body] = ($this->get)($url,$limit);
        if ($download && in_array($code,[301,302,303,307,308],true)) {
            self::check(is_string($location) && strlen($location)<=8192
                && preg_match('~\Ahttps://(?:release-assets|objects)\.githubusercontent\.com/[\x21-\x7e]+\z~',$location)===1
                && !str_contains($location,'\\'));
            [$code,,$body] = ($this->get)($location,$limit);
        }
        self::check($code===200 && is_string($body) && strlen($body)>0 && strlen($body)<=$limit);
        return $body;
    }

    /** Le numéro de Connect vient du libellé généré depuis son propre en-tête lors de la publication. */
    public function inspect(bool $plugin=false, ?string $installed=null): array {
        self::check($installed===null || preg_match('/\A'.self::VERSION.'\z/',$installed)===1);
        $url=self::API.($installed===null?'latest':'tags/v'.$installed);
        $data=json_decode($this->fetch($url,524288,false),true,32,JSON_THROW_ON_ERROR);
        self::check(($data['draft']??null)===false && ($data['prerelease']??null)===false
            && is_string($data['tag_name']??null) && is_array($data['assets']??null)
            && preg_match('/\Av('.self::VERSION.')\z/',$data['tag_name'],$m)===1);
        $portal=$m[1];
        self::check($installed===null || $portal===$installed);
        $name=$plugin ? self::PLUGIN : "Copro-Finance-$portal.zip";
        $assets=array_values(array_filter($data['assets'],static fn($a)=>($a['name']??null)===$name));
        self::check(count($assets)===1);
        $asset=$assets[0];
        $direct=self::REPO.'/releases/download/v'.$portal.'/'.$name;
        self::check(($asset['state']??null)==='uploaded' && ($asset['browser_download_url']??null)===$direct
            && is_int($asset['size']??null) && $asset['size']>0 && $asset['size']<=($plugin?4194304:33554432)
            && is_string($asset['digest']??null) && preg_match('/\Asha256:[a-f0-9]{64}\z/',$asset['digest'])===1);
        if ($plugin) {
            self::check(is_string($asset['label']??null) && preg_match('/\ACopro Finance Connect ('.self::VERSION.')\z/',$asset['label'],$m)===1);
        }
        return ['version'=>$m[1],'portal'=>$portal,'url'=>$direct,'size'=>$asset['size'],'hash'=>substr($asset['digest'],7)];
    }

    /** L’URL est reconstruite par inspect(), jamais fournie par le navigateur ou un cache WordPress. */
    public function download(bool $plugin, string $expected, ?string $installed=null, ?string $minimum=null): string {
        $asset=$this->inspect($plugin,$installed);
        self::check($asset['url']===$expected && ($minimum===null || version_compare($asset['version'],$minimum,'>')));
        $body=$this->fetch($asset['url'],$asset['size'],true);
        self::check(strlen($body)===$asset['size'] && hash_equals($asset['hash'],hash('sha256',$body)));
        return $body;
    }
}
