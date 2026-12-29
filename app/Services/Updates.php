<?php
declare(strict_types=1);
namespace CoproFinance;

use CoproFinance\Connect\GitHubRelease;

require_once dirname(__DIR__,2).'/wordpress-integration/copro-finance-connect/includes/GitHubRelease.php';

/** Le navigateur autorise une version précise. Les chemins et les URL restent déterminés par le serveur. */
final class Updates {
    public static function client(?\Closure $download=null): GitHubRelease {
        return new GitHubRelease(static function(string $url,int $max) use ($download): array {
            ensure(extension_loaded('curl'),'Activez cURL pour contacter GitHub.',503);
            $curl=curl_init($url);
            if (PHP_OS_FAMILY==='Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                curl_setopt($curl,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
            }
            if (str_ends_with($url,'/releases/latest')) {
                curl_setopt($curl,CURLOPT_HTTPHEADER,['Cache-Control: no-cache']);
            }
            $body='';
            $last=0;
            $track=$download && !str_starts_with($url,'https://api.github.com/');
            curl_setopt_array($curl,[
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>$max>524288?120:15,
                CURLOPT_USERAGENT=>'Copro-Finance-Updates',CURLOPT_NOSIGNAL=>true,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body,$max,$download,$track,&$last): int {
                    if (strlen($body)+strlen($chunk)>$max) return 0;
                    $body.=$chunk;
                    if ($track && curl_getinfo($ch,CURLINFO_RESPONSE_CODE)===200) {
                        $percent=intdiv(100*strlen($body),$max);
                        if ($percent>=$last+5) {
                            $last=$percent;
                            $download($percent);
                        }
                    }
                    return strlen($chunk);
                },
            ]);
            ensure(curl_exec($curl)!==false,'GitHub est inaccessible. Vérifiez le réseau et les certificats du serveur.',503);
            return [curl_getinfo($curl,CURLINFO_RESPONSE_CODE),curl_getinfo($curl,CURLINFO_REDIRECT_URL),$body];
        });
    }

    public static function docker(): bool {return Environment::get('DOCKER')==='1';}
    public static function current(): string {return require dirname(__DIR__).'/version.php';}
    /** Admissibilité de l’offre. Le contrôle final examine le ZIP, les prérequis et le schéma réel. */
    public static function manualCompatible(string $current,string $new): bool {
        return ConnectPlugin::release($current)!==null && ConnectPlugin::release($new)!==null
            && version_compare($new,$current,'>') && explode('.',$current)[0]===explode('.',$new)[0];
    }

    /** Le CRON quotidien ne peut installer qu’un correctif de la série en cours. */
    public static function compatible(string $current,string $new): bool {
        return self::manualCompatible($current,$new) && explode('.',$current)[1]===explode('.',$new)[1];
    }

    /** Le consentement ne s’applique qu’au couple de versions et à l’archive vérifiés. */
    public static function approved(array $job): bool {
        $from=ConnectPlugin::release($job['from']??null);
        $to=ConnectPlugin::release($job['to']??null);
        $digest=$job['digest']??null;
        if (!$from || !$to || !is_string($digest) || !preg_match('/\A[a-f0-9]{64}\z/',$digest)) return false;
        if (self::compatible($from,$to)) return !isset($job['seriesApproval']);
        return self::manualCompatible($from,$to) && ($job['seriesApproval']??null)===[$from,$to,$digest];
    }

    private const ONLINE=360;
    private const PENDING=900;
    // Une demande déléguée contient aussi la liste des extensions PHP du serveur web.
    private const STATE_LIMIT=16384;
    private const PREPARING=['queued','sourceReady','packagesReady'];
    private const ACTIVE=[...self::PREPARING,'checking','backup','replacing'];

    private static function classic(): bool {
        return !self::docker() && !Environment::get('APP') && !file_exists(dirname(__DIR__,2).'/.git');
    }

    // Deux installations peuvent momentanément utiliser le même stockage lors d’une bascule.
    private static function instance(): string {
        return hash('sha256',__DIR__."\0".(realpath(Installer::path())?:Installer::path()));
    }

    private static function recent(?string $date,int $seconds): bool {
        $at=$date?strtotime($date):false;
        return $at!==false && $at<=time() && $at>=time()-$seconds;
    }

    private static function ready(array $state): bool {
        return self::classic() && $state['instance']===self::instance()
            && self::recent($state['heartbeat'],self::ONLINE);
    }

    /** Comparer et modifier sous le même verrou. Le fichier précédent reste intact si le disque est plein. */
    private static function state(Store $s,array|callable $changes=[]): array {
        $path=$s->root.'/portal-updates.json';
        $old=['automatic'=>false,'checked'=>null,'latest'=>null,'digest'=>null,'lastRun'=>null,'result'=>null,
            'heartbeat'=>null,'instance'=>null,'job'=>null,'attempted'=>null,'unavailable'=>false,
            'mail'=>['available'=>true,'installed'=>true],'notices'=>[],'completed'=>null];
        ensure(!is_link($path.'.lock'),'Réglage des mises à jour inaccessible.',503);
        $fp=fopen($path.'.lock','c+b');
        ensure($fp!==false,'Réglage des mises à jour inaccessible.',503);
        try {
            ensure(flock($fp,LOCK_EX),'Vérification en cours.',409);
            clearstatcache(true,$path);
            ensure(!is_link($path),'Réglage des mises à jour inaccessible.',503);
            $raw=file_exists($path)?file_get_contents($path,false,null,0,self::STATE_LIMIT+1):'';
            ensure(is_string($raw) && strlen($raw)<=self::STATE_LIMIT,'État de mise à jour illisible.',503);
            if ($raw!=='') {
                $saved=decode($raw);
                ensure(is_array($saved),'État de mise à jour illisible.',503);
                $old=array_replace($old,array_intersect_key($saved,$old));
            }
            if (in_array($old['job']['status']??null,self::PREPARING,true)
                && !self::recent($old['job']['created'],self::PENDING)) {
                $old['job']['status']='expired';
            }
            if (is_callable($changes)) $changes=$changes($old);
            if ($changes!==[]) {
                $old=array_replace($old,$changes);
                if ($old['job'] && !self::active($old['job'])) {
                    unset($old['job']['runtime'],$old['job']['seriesApproval']);
                }
                $json=encode($old);
                $tmp=$path.'.'.identifier();
                try {
                    ensure(strlen($json)<=self::STATE_LIMIT && file_put_contents($tmp,$json)===strlen($json) && rename($tmp,$path),
                        'Écriture du réglage impossible.',503);
                } finally {if (is_file($tmp)) unlink($tmp);}
            }
            return $old;
        } finally {fclose($fp);}
    }

    private static function view(array $state): array {
        $latest=ConnectPlugin::release($state['latest']);
        $current=self::current();
        $ready=self::ready($state);
        $classic=self::classic();
        $job=$state['job'];
        if ($job) unset($job['instance'],$job['digest'],$job['baseDigest'],$job['seriesApproval'],$job['runtime']);
        $script=dirname(__DIR__,2).'/bin/update.php';
        // Réservé à la carte d’administration. Refuser les caractères spéciaux d’une ligne cron.
        $command=$classic && DIRECTORY_SEPARATOR==='/' && !preg_match('/[%\r\n]/',$script)
            ?"php '".str_replace("'","'\\''",$script)."' --worker":null;
        return ['current'=>$current,'docker'=>self::docker(),'classic'=>$classic,'latest'=>$latest,
            'webIssue'=>$classic?ReleaseInstaller::webIssue():null,'unavailable'=>$state['unavailable'],
            'available'=>$latest && version_compare($latest,$current,'>'),
            'compatible'=>$latest && self::compatible($current,$latest),
            'manualCompatible'=>$latest && self::manualCompatible($current,$latest),
            'automatic'=>!self::docker() && $state['automatic']===true,
            'mail'=>$state['mail']+['notices'=>$state['notices']],
            'checked'=>$state['checked'],'lastRun'=>$state['lastRun'],'result'=>$state['result'],
            'offer'=>!$state['unavailable'] && self::recent($state['checked'],86400)?$state['digest']:null,
            'workerReady'=>$ready,'workerCommand'=>$command,
            'heartbeat'=>$state['instance']===self::instance()?$state['heartbeat']:null,'job'=>$job];
    }

    public static function info(Store $s): array {
        $state=self::state($s);
        $job=$state['job'];
        if (($job['mode']??null)==='web' && $job['instance']===self::instance()
            && in_array($job['status'],['checking','backup','replacing','expired'],true)) {
            // Une requête terminée brutalement libère le verrou. Ne jamais relancer sa dernière étape.
            try {$lock=maintenanceLock($s->root);}
            catch (Problem) {return self::view($state);}
            try {
                $state=self::state($s,static function($current) use ($s,$job) {
                    if ($current['job']!==$job) return [];
                    ReleaseInstaller::discard($s,$job);
                    if ($job['status']==='expired') return [];
                    $job['status']=$job['to']===self::current()?'installed':'interrupted';
                    return ['job'=>$job,'lastRun'=>now(),'result'=>$job['status']]+self::completion($job);
                });
            } finally {fclose($lock);}
        }
        return self::view($state);
    }

    /** Détection automatique partagée. Le bouton de vérification appelle directement check(). */
    public static function discover(Store $s,?GitHubRelease $client=null): array {
        $refresh=false;
        self::state($s,static function($state) use (&$refresh) {
            if ((!self::classic() && !self::docker()) || self::active($state['job']) || self::recent($state['attempted'],900)
                || ($state['digest'] && self::recent($state['checked'],86400))) return [];
            $refresh=true;
            return ['attempted'=>now()];
        });
        if ($refresh) {
            try {return self::check($s,$client);}
            catch (\Throwable) {self::state($s,['unavailable'=>true]);}
        }
        return self::info($s);
    }
    public static function mode(Store $s,Identity $user,array $p): array {
        $user->administrator();
        ensure(!self::docker(),'Les conteneurs sont mis à jour depuis l’hôte Docker.',409);
        ensure(is_bool($p['automatic']??null) && count($p)===1,'Choisissez le mode de mise à jour.');
        $s->audit('',$user,'updates.mode',$p['automatic']?'auto':'manual');
        return self::view(self::state($s,$p));
    }

    public static function mailSettings(Store $s,Identity $user,array $p): array {
        $user->administrator();
        if (self::docker()) {
            ensure(count($p)===1 && is_bool($p['available']??null),'Choisissez la notification d’une nouvelle image.');
            $s->audit('',$user,'updates.mail',$p['available']?'available/docker':'-/docker');
            return self::view(self::state($s,static fn($state)=>['mail'=>$p+$state['mail']]));
        }
        ensure(count($p)===2 && is_bool($p['available']??null) && is_bool($p['installed']??null),
            'Choisissez les deux préférences de notification.');
        $s->audit('',$user,'updates.mail',($p['available']?'available':'-').'/'.($p['installed']?'installed':'-'));
        return self::view(self::state($s,['mail'=>$p]));
    }

    private static function completion(array $job): array {
        return $job['status']==='installed'
            ?['completed'=>['from'=>$job['from'],'to'=>$job['to'],'at'=>now()]]:[];
    }

    /** Réserver chaque envoi avant le premier appel SMTP. Aucune adresse dans le fichier de suivi. */
    public static function notify(Store $s,array $cfg,array &$data): void {
        try {
            if ((!$data['classic'] && !self::docker()) || self::active($data['job']) || UpdateMail::readiness($s,$cfg)!=='ready') return;
            foreach (self::docker()?['available']:['installed','available'] as $type) {
                $event=null;
                self::state($s,static function($state) use ($type,&$event) {
                    if (!$state['mail'][$type] || self::active($state['job'])) return [];
                    $current=self::current();
                    if ($type==='installed') {
                        $candidate=$state['completed'];
                        if (($candidate['to']??null)!==$current || !self::recent($candidate['at'],86400)) return [];
                    } else {
                        $latest=ConnectPlugin::release($state['latest']);
                        if (!$latest || (!self::docker() && $state['automatic'] && self::compatible($current,$latest)) || $state['unavailable'] || !$state['digest']
                            || !self::recent($state['checked'],86400) || !version_compare($latest,$current,'>')) return [];
                        $candidate=['from'=>$current,'to'=>$latest,'at'=>$state['checked']];
                    }
                    $notices=$state['notices'];
                    // Une réponse SMTP perdue est ambiguë. Ne jamais réémettre sur une autre visite.
                    if (isset($notices[$type]) && version_compare($candidate['to'],$notices[$type]['version'],'<=')) return [];
                    $event=$candidate;
                    $notices[$type]=['version'=>$event['to'],'status'=>'sending'];
                    return ['notices'=>$notices];
                });
                if (!$event) continue;
                try {$result=UpdateMail::send($s,$cfg,$type,$event);}
                catch (\Throwable) {$result='failed';}
                $state=self::state($s,static function($state) use ($type,$event,$result) {
                    $notices=$state['notices'];
                    if (($notices[$type]['version']??null)!==$event['to']) return [];
                    $notices[$type]['status']=$result;
                    return ['notices'=>$notices];
                });
                $data['mail']['notices']=$state['notices'];
            }
        } catch (\Throwable) {
            // Une panne de messagerie ne doit jamais transformer une installation réussie en échec.
        }
    }

    public static function check(Store $s,?GitHubRelease $client=null): array {
        try {$release=($client??self::client())->inspect();}
        catch (Problem $e) {throw $e;}
        catch (\Throwable) {throw new Problem(503,'Impossible de vérifier la dernière version stable sur GitHub. Réessayez plus tard.');}
        return self::view(self::state($s,['checked'=>now(),'latest'=>$release['version'],'digest'=>$release['hash'],
            'unavailable'=>false,'attempted'=>null]));
    }

    public static function active(?array $job): bool {
        return in_array($job['status']??null,self::ACTIVE,true);
    }

    public static function request(Store $s,Identity $user,array $p): array {
        $user->administrator();
        $to=ConnectPlugin::release($p['version']??null);
        ensure($to && !array_diff(array_keys($p),['version','offer','from','confirmSeries']) && is_string($p['offer']??null)
            && preg_match('/\A[a-f0-9]{64}\z/',$p['offer']),'Version ou vérification invalide.');
        $lock=maintenanceLock($s->root);
        try {
            $state=self::state($s,static function($state) use ($s,$user,$p,$to) {
                ensure(self::classic(),'Mise à jour réservée au ZIP classique.',409);
                $mode=self::ready($state)?'worker':'web';
                if ($mode==='web') {
                    $issue=ReleaseInstaller::webIssue();
                    ensure($issue==='',$issue,409);
                }
                ensure(!self::active($state['job']),'Une mise à jour est déjà demandée.',409);
                $from=self::current();
                ensure(self::manualCompatible($from,$to) && !$state['unavailable'] && $state['latest']===$to && $state['digest']===$p['offer']
                    && self::recent($state['checked'],86400),'Relancez la vérification de la version sur GitHub.',409);
                $job=['id'=>identifier(),'instance'=>self::instance(),'from'=>$from,'to'=>$to,'mode'=>$mode,
                    'digest'=>$state['digest'],'status'=>'queued','created'=>now(),'backup'=>null];
                if (self::compatible($from,$to)) {
                    ensure(count($p)===2,'Demande de correctif invalide.');
                } else {
                    ensure(($p['from']??null)===$from && ($p['confirmSeries']??null)===true,
                        'Vérifiez les deux versions et confirmez le changement de série.',409);
                    $job['seriesApproval']=[$from,$to,$state['digest']];
                }
                if ($mode==='worker') $job['runtime']=ReleaseInstaller::runtime();
                if ($state['job']) ReleaseInstaller::discard($s,$state['job']);
                $s->audit('',$user,'updates.request',$to);
                return ['job'=>$job];
            });
        } finally {fclose($lock);}
        return self::view($state);
    }

    public static function cancel(Store $s,Identity $user,array $p): array {
        $user->administrator();
        ensure(count($p)===1 && is_string($p['id']??null),'Demande invalide.');
        $lock=maintenanceLock($s->root);
        try {
            $state=self::state($s,static function($state) use ($s,$user,$p) {
                $job=$state['job'];
                ensure(in_array($job['status']??null,self::PREPARING,true) && $job['id']===$p['id']
                    && $job['instance']===self::instance(),'Cette demande n’est plus en attente. Vérifiez son état.',409);
                $job['status']='cancelled';
                $s->audit('',$user,'updates.cancel',$job['to']);
                return ['job'=>$job];
            });
            ReleaseInstaller::discard($s,$state['job']);
            return self::view($state);
        } finally {fclose($lock);}
    }

    /** Une étape par POST. L’appelant ne peut fournir ni chemin, ni ZIP, ni commande. */
    public static function advance(Store $s,Identity $user,array $p,?string $backupKey,mixed $gate,?\Closure $progress=null): array {
        $user->administrator();
        ensure(count($p)===2 && is_string($p['id']??null) && in_array($p['step']??null,self::PREPARING,true),
            'Étape de mise à jour invalide.');
        ensure(self::classic() && is_resource($gate) && ReleaseInstaller::webIssue()==='',
            'Installation web indisponible. Vérifiez le serveur ou utilisez la commande de secours.',409);
        $lock=maintenanceLock($s->root);
        try {
            $job=self::state($s)['job'];
            ensure(($job['mode']??null)==='web' && $job['instance']===self::instance() && $job['id']===$p['id']
                && $job['status']===$p['step'] && $job['from']===self::current() && self::approved($job),
                'Cette étape a expiré ou a déjà été traitée.',409);
            $download=$progress?static fn(int $percent)=>$progress($job['status'],$percent):null;
            self::perform($s,$job,$backupKey,self::client($download),$user,$gate,$progress);
            return self::view(self::state($s));
        } finally {fclose($lock);}
    }

    /** Un seul appel CLI, sous le verrou de maintenance. Aucune connexion réseau à vide. */
    public static function work(Store $s,?string $backupKey,?GitHubRelease $client=null): void {
        $root=dirname(__DIR__,2);
        ensure(PHP_SAPI==='cli' && self::classic() && is_writable($root)
            && !file_exists($root.'/.copro-updating'),'Vérifiez l’installation classique et les droits du compte de maintenance.');
        ensure(extension_loaded('curl') && extension_loaded('zip') && extension_loaded('pdo_sqlite'),
            'Activez cURL, ZIP et PDO SQLite dans PHP en ligne de commande.');
        $from=self::current();
        $state=self::state($s,static function($state) use ($from) {
            $job=$state['job'];
            $heartbeat=['heartbeat'=>now(),'instance'=>self::instance()];
            if (!self::active($job) || ($job['mode']??null)==='web') return $heartbeat;
            if ($job['instance']!==self::instance()) return [];
            if ($job['status']!=='queued') {
                // Le verrou CLI a été libéré sans compte rendu. Ne jamais rejouer un remplacement.
                $job['status']=$job['to']===$from?'installed':'interrupted';
                return $heartbeat+['job'=>$job,'lastRun'=>now(),'result'=>$job['status']]+self::completion($job);
            }
            if (($job['from']??null)!==$from || ($job['mode']??null)!=='worker'
                || !is_array($job['runtime']??null) || !self::approved($job)) {
                $job['status']='expired';
            } else {
                $job['status']='checking';
            }
            return $heartbeat+['job'=>$job];
        });
        $job=$state['job'];
        if (($job['mode']??null)==='web' || ($job['status']??null)!=='checking' || $job['instance']!==self::instance()) return;
        self::perform($s,$job,$backupKey,$client??self::client());
    }

    private static function perform(Store $s,array $job,?string $backupKey,GitHubRelease $client,
        ?Identity $admin=null,mixed $gate=null,?\Closure $progress=null): void {
        $root=dirname(__DIR__,2);
        $installer=new ReleaseInstaller($root,$client,$progress);
        $record=static function(string $status,?string $backup=null) use ($s,&$job,$progress) {
            if ($backup!==null) $job['backup']=$backup;
            $job['status']=$status;
            $done=!self::active($job);
            self::state($s,static function($state) use ($job,$done) {
                ensure($state['job']['id']===$job['id'],'Demande de mise à jour remplacée.',409);
                $changes=['job'=>$job];
                if (($job['mode']??null)!=='web') $changes['heartbeat']=now();
                if (in_array($job['status'],['changed','checkFailed'],true)) $changes['digest']=null;
                if ($done) {
                    $changes['lastRun']=now();
                    $changes['result']=$job['status']==='installed'?'installed':'failed';
                }
                return $changes+self::completion($job);
            });
            if ($progress && in_array($status,['checking','backup','replacing'],true)) $progress($status);
            if ($done) {
                ReleaseInstaller::discard($s,$job);
                $s->audit('',null,'updates.run',$job['status']);
            }
        };
        try {
            if (!$admin) {
                $installer->installWorker($s,$job,$backupKey,$record);
            } elseif ($job['status']==='queued') {
                $job['baseDigest']=$installer->prepare($s,$job,true);
                $record('sourceReady');
                return;
            } elseif ($job['status']==='sourceReady') {
                $installer->prepare($s,$job,false);
                $record('packagesReady');
                return;
            } else {
                $prepared=$job;
                $record('checking');
                $installer->installWeb($s,$admin,$prepared,$backupKey,$gate,$record);
            }
        } catch (\Throwable $e) {
            $reason=$e instanceof Problem?($e->details['update']??null):null;
            $record($reason??match ($job['status']) {
                'backup'=>'backupFailed','replacing'=>file_exists($root.'/.copro-updating')?'interrupted':'installFailed',
                default=>'checkFailed',
            });
            if (!$admin) throw $e;
            return;
        }
        $record('installed');
    }

    public static function report(Store $s,string $result,?string $from=null,?string $to=null): void {
        $event=$result==='installed' && $from && $to
            ?['job'=>null]+self::completion(['status'=>$result,'from'=>$from,'to'=>$to]):[];
        self::state($s,['lastRun'=>now(),'result'=>$result]+$event);
        $s->audit('',null,'updates.run',$result);
    }
}
