<?php
declare(strict_types=1);
namespace CoproFinance;

use CoproFinance\Connect\GitHubRelease;

require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/GitHubRelease.php';

/** L’interface ne peut ni écrire du code ni fournir une adresse de téléchargement. */
final class Updates {
    public static function client(): GitHubRelease {
        return new GitHubRelease(static function(string $url,int $max): array {
            ensure(extension_loaded('curl'),'Activez cURL pour contacter GitHub.',503);
            $curl=curl_init($url);
            if (PHP_OS_FAMILY==='Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                curl_setopt($curl,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
            }
            $body='';
            curl_setopt_array($curl,[
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>$max>524288?120:15,
                CURLOPT_USERAGENT=>'Copro-Finance-Updates',CURLOPT_NOSIGNAL=>true,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body,$max): int {
                    if (strlen($body)+strlen($chunk)>$max) return 0;
                    $body.=$chunk;
                    return strlen($chunk);
                },
            ]);
            ensure(curl_exec($curl)!==false,'GitHub est inaccessible. Vérifiez le réseau et les certificats du serveur.',503);
            return [curl_getinfo($curl,CURLINFO_RESPONSE_CODE),curl_getinfo($curl,CURLINFO_REDIRECT_URL),$body];
        });
    }

    public static function docker(): bool {return Environment::get('DOCKER')==='1';}
    public static function current(): string {return require dirname(__DIR__).'/version.php';}
    public static function compatible(string $current,string $new): bool {
        return version_compare($new,$current,'>') && explode('.',$current)[0]===explode('.',$new)[0]
            && explode('.',$current)[1]===explode('.',$new)[1];
    }

    private static function state(Store $s,array $changes=[]): array {
        $path=$s->root.'/portal-updates.json';
        $old=['automatic'=>false,'checked'=>null,'latest'=>null,'lastRun'=>null,'result'=>null];
        ensure(!is_link($path),'Réglage des mises à jour inaccessible.',503);
        $fp=fopen($path,'c+b');
        ensure($fp!==false,'Réglage des mises à jour inaccessible.',503);
        try {
            ensure(flock($fp,LOCK_EX),'Vérification en cours.',409);
            $raw=stream_get_contents($fp,2049);
            ensure(is_string($raw) && strlen($raw)<=2048,'État de mise à jour illisible.',503);
            if ($raw!=='') {
                $saved=decode($raw);
                ensure(is_array($saved),'État de mise à jour illisible.',503);
                $old=array_replace($old,array_intersect_key($saved,$old));
            }
            if ($changes!==[]) {
                $old=array_replace($old,$changes);
                $json=encode($old);
                ensure(rewind($fp) && fwrite($fp,$json)===strlen($json) && ftruncate($fp,strlen($json)) && fflush($fp),
                    'Écriture du réglage impossible.',503);
            }
            $old['automatic']=!self::docker() && $old['automatic']===true;
            $latest=ConnectPlugin::release($old['latest']);
            return ['current'=>self::current(),'docker'=>self::docker(),'latest'=>$latest,
                'available'=>$latest && version_compare($latest,self::current(),'>'),
                'compatible'=>$latest && self::compatible(self::current(),$latest)]+$old;
        } finally {fclose($fp);}
    }

    public static function info(Store $s): array {return self::state($s);}
    public static function mode(Store $s,Identity $user,array $p): array {
        $user->administrator();
        ensure(!self::docker(),'Les conteneurs sont mis à jour depuis l’hôte Docker.',409);
        ensure(is_bool($p['automatic']??null) && count($p)===1,'Choisissez le mode de mise à jour.');
        $s->audit('',$user,'updates.mode',$p['automatic']?'auto':'manual');
        return self::state($s,$p);
    }

    public static function check(Store $s,?GitHubRelease $client=null): array {
        try {$release=($client??self::client())->inspect();}
        catch (Problem $e) {throw $e;}
        catch (\Throwable) {throw new Problem(503,'Impossible de vérifier la dernière version stable sur GitHub. Réessayez plus tard.');}
        return self::state($s,['checked'=>now(),'latest'=>$release['version']]);
    }

    public static function report(Store $s,string $result): void {
        self::state($s,['lastRun'=>now(),'result'=>$result]);
        $s->audit('',null,'updates.run',$result);
    }
}
