<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un lien révocable par exercice. Le lecteur ne voit jamais une fiche du Conseil. */
final class ActionShare {
    private const STATES=['À faire','En cours','Terminé'];
    private const HOURS=[1,24,168,720];
    private const UNAVAILABLE='Ce lien est indisponible ou a expiré.';

    /** Une seule source CSP HTTPS. Ne jamais interpoler l’URL reçue telle quelle. */
    private static function origin(mixed $value): ?string {
        if ($value==='') return '';
        if (!is_string($value) || !preg_match('~^https://([a-z0-9.-]{1,253})(?::([1-9][0-9]{0,4}))?/?$~iD',$value,$parts)) return null;
        $host=strtolower($parts[1]);
        $port=(int)($parts[2]??443);
        if ($port>65535 || str_ends_with($host,'.') || !filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) return null;
        // Une adresse IP n’est pas une source CSP portable, à l’exception de 127.0.0.1.
        // Écarter aussi les variantes numériques que les navigateurs convertissent en IPv4.
        if ($host!=='127.0.0.1' && preg_match('/(?:^|\.)(?:\d+|0x[a-f0-9]*)$/D',$host)) return null;
        return 'https://'.$host.($port===443?'':':'.$port);
    }

    private static function publicSnapshot(array $stored): array {
        return array_intersect_key($stored,['year'=>true,'counts'=>true,'months'=>true,'cards'=>true,'scope'=>true,'stats'=>true]);
    }

    /** Les intégrations antérieures au choix des vues permettent la navigation. */
    private static function display(array $selection): array {
        return ['embedView'=>($selection['embedView']??null)==='dashboard'?'dashboard':'board',
            'embedSwitch'=>($selection['embedSwitch']??true)===true];
    }

    /** Le navigateur ne reçoit que les données de la vue autorisée, y compris dans l’aperçu. */
    private static function project(array $snapshot,array $selection): array {
        $display=self::display($selection);
        if ($display['embedSwitch'] || ($snapshot['scope']??null)!=='board') return $snapshot;
        $base=['year'=>$snapshot['year'],'counts'=>$snapshot['counts']];
        if ($display['embedView']==='board') return $base+['scope'=>'kanban','cards'=>$snapshot['cards']];
        $tags=[];
        foreach ($snapshot['cards'] as $card) {
            foreach ($card['labels'] as $label) {
                $key=mb_strtolower($label['name']);
                $tags[$key]??=['name'=>$label['name'],'color'=>$label['color'],'total'=>0,'done'=>0];
                $tags[$key]['total']++;
                if ($card['status']===2) $tags[$key]['done']++;
            }
        }
        return $base+['scope'=>'dashboard','months'=>$snapshot['months'],'stats'=>$snapshot['stats'],
            'tagTotals'=>array_values($tags)];
    }

    private static function proof(Identity $admin,array $selection): string {
        static $cliKey;
        $payload=encode([$admin->id,$selection]);
        // Hors HTTP, les deux opérations sont limitées au même processus de maintenance.
        $key=PHP_SAPI==='cli'?($cliKey??=random_bytes(32)):Access::nonce($admin,'action-share-'.hash('sha256',$payload));
        return hash_hmac('sha256',$payload,$key);
    }

    /** Un ancien client qui ne prévisualise que quelques intitulés ne peut pas publier le tableau complet. */
    private static function settings(array $p,string $origin): array {
        ensure(($p['scope']??null)==='board' && !array_key_exists('cards',$p),
            'Actualisez la page et vérifiez l’aperçu du tableau complet avant de partager.',409);
        $live=array_key_exists('live',$p)?$p['live']:false;
        ensure(is_bool($live) && (!$live || $origin!==''),'Le suivi automatique nécessite une intégration autorisée.');
        // Un ancien formulaire décoché doit montrer le nouvel aperçu avant de diffuser les mois.
        ensure(!array_key_exists('calendar',$p) || $p['calendar']===true,
            'Les échéances par mois sont désormais incluses. Actualisez la page et relisez l’aperçu.',409);
        ensure(!array_key_exists('embedView',$p) || ($origin!=='' && in_array($p['embedView'],['board','dashboard'],true)),
            'Choisissez le tableau Kanban ou le bilan pour une intégration autorisée.');
        ensure(!array_key_exists('embedSwitch',$p) || ($origin!=='' && is_bool($p['embedSwitch'])),
            'Le changement de vue nécessite une intégration et un choix valide.');
        return ['scope'=>'board','live'=>$live,'calendar'=>true]+($origin!==''?self::display($p):[]);
    }

    /** Même liste de champs pour l’aperçu, le lien et l’iframe. Les anciens partages gardent leur portée. */
    private static function summary(Store $s,string $year,array $selection,array $photos=[]): array {
        $board=($selection['scope']??null)==='board';
        $colors=$board?ActionLabels::colors($s,$year):[];
        $counts=[0,0,0];
        $months=$cards=$pinned=$facts=[];
        $period=$board && $selection['calendar']
            ? $s->one('SELECT start,end FROM exercises WHERE id=?',[$year]) : null;
        if (empty($period['start']) || empty($period['end'])) $period=null;
        $before=$after=0;
        $due=($board||$selection['calendar'])?",json_extract(data,'$.due') AS task_due":'';
        $byAction=[];
        foreach ($photos as $key=>$action) $byAction[$action][]=$key;
        $fields=$board?"id,json_extract(data,'$.title') AS title,json_extract(data,'$.description') AS description,
            json_extract(data,'$.labels') AS labels,json_extract(data,'$.pinned') AS pinned,json_extract(data,'$.priority') AS priority":'id';
        $rows=$s->run("SELECT $fields,json_extract(data,'$.status') AS task_status$due
            FROM records WHERE kind='action' AND exercise=? AND deleted=0 ORDER BY id",[$year]);
        foreach ($rows as $row) {
            $status=array_search($row['task_status'],self::STATES,true);
            ensure($status!==false,'Statut de tâche inconnu.');
            $counts[$status]++;
            if ($selection['calendar'] && !empty($row['task_due'])) {
                $day=dateISO($row['task_due']);
                // Même bornage au jour près que dans le bilan annuel, y compris les mois partiels.
                if ($period && $day<$period['start']) ++$before;
                elseif ($period && $day>$period['end']) ++$after;
                else {
                    $month=substr($day,0,7);
                    $months[$month]??=[0,0,0];
                    $months[$month][$status]++;
                }
            }
            if ($board) {
                $facts[]=['due'=>$row['task_due']??'','status'=>$row['task_status'],'priority'=>$row['priority']];
                $labels=[];
                foreach (ActionLabels::names($row) as $key=>$name) $labels[]=['name'=>$name,'color'=>$colors[$key]??''];
                $card=['title'=>$row['title'],'status'=>$status,'description'=>$row['description']??'','labels'=>$labels];
                if (isset($byAction[$row['id']])) $card['photos']=$byAction[$row['id']];
                if (in_array($row['pinned'],[1,'1',true,'true'],true)) $pinned[]=$card;
                else $cards[]=$card;
            } elseif (isset($selection['labels'][$row['id']])) {
                $cards[]=['label'=>$selection['labels'][$row['id']],'status'=>$status];
            }
        }
        ksort($months);
        if ($pinned) $cards=array_merge($pinned,$cards);
        $snapshot=compact('year','counts','months','cards');
        if (!$board) return $snapshot;
        $stats=TaskReport::publicIndicators($facts);
        if ($period) $stats['calendar']=['first'=>substr($period['start'],0,7),'last'=>substr($period['end'],0,7),
            'before'=>$before,'after'=>$after];
        return $snapshot+['scope'=>'board','stats'=>$stats];
    }

    private static function live(array $stored): bool {
        return ($stored['selection']['live']??false)===true && !empty($stored['embedOrigin']);
    }

    private static function filterPhotos(array $snapshot,array $allowed=[]): array {
        foreach ($snapshot['cards']??[] as $i=>$card) {
            if (!isset($card['photos'])) continue;
            $keys=array_values(array_intersect($card['photos'],array_keys($allowed)));
            if ($keys) $snapshot['cards'][$i]['photos']=$keys;
            else unset($snapshot['cards'][$i]['photos']);
        }
        return $snapshot;
    }

    private static function current(Store $s,string $year,array $stored): array {
        $photos=ActionSharePhotos::allowed($s,$year,$stored['selection']['photos']??[]);
        if (self::live($stored)) return self::summary($s,$year,$stored['selection'],$photos);
        $snapshot=self::publicSnapshot($stored);
        return isset($stored['selection']['photos'])?self::filterPhotos($snapshot,$photos):$snapshot;
    }

    /** Seule une iframe explicitement autorisée peut ne pas avoir d’échéance. */
    private static function permanent(array $stored): bool {
        $site=$stored['embedOrigin']??'';
        return ($stored['permanent']??false)===true && $site!=='' && self::origin($site)===$site;
    }

    private static function linkExpiry(int $expires,array $stored): int {
        // Revenir au temporaire ne doit jamais rouvrir ni prolonger un ancien lien simple.
        return min($expires,$stored['linkExpires']??$expires);
    }

    private static function existing(Store $s,string $year,bool $prune=false): ?array {
        if (!$s->hasTable('action_shares')) return null;
        $row=$s->one('SELECT link_id,expires,snapshot FROM action_shares WHERE exercise=?',[$year]);
        if (!$row) return null;
        $row['stored']=decode($row['snapshot']);
        if ($row['expires']>time() || self::permanent($row['stored'])) return $row;
        if ($prune) $s->run('DELETE FROM action_shares WHERE exercise=? AND link_id=?',[$year,$row['link_id']]);
        return null;
    }

    public static function indicator(Store $s,string $year,bool $admin): array {
        $row=self::existing($s,$year);
        if (!$row) return [];
        $stored=$row['stored'];
        $indicator=$admin?(self::permanent($stored)?['actionSharePermanent'=>true]:['actionShareUntil'=>$row['expires']]):[];
        if (self::live($stored) && ($stored['selection']['scope']??null)==='board') {
            $view=self::display($stored['selection']);
            $indicator[!$view['embedSwitch'] && $view['embedView']==='dashboard'?'actionDashboardLive':'actionBoardLive']=true;
        }
        return $indicator;
    }

    public static function manage(Portal $portal,string $year,array $p): array {
        $portal->user->administrator();
        $s=$portal->s;
        Modules::check($s,'action');
        $exercise=$s->year($year);
        ensure($exercise['state']!=='Archivé','Les liens sont fermés pour une archive.',403);
        $mode=$p['mode']??'';
        if ($mode==='photoChoices') return ['items'=>ActionSharePhotos::choices($s,$year)];
        if ($mode==='photo') {
            ensure(is_string($p['key']??null) && preg_match('/^[0-9a-f]{64}$/D',$p['key']),'Photo indisponible.',404);
            return ActionSharePhotos::image($s,$year,$p['key'],($p['thumbnail']??false)===true);
        }
        $old=self::existing($s,$year,true);
        $id=$old['link_id']??'';
        $prior=$old['stored']??[];
        $version=$old?hash('sha256',encode([$old['expires'],$old['snapshot']])):'';
        $origin=self::origin($prior['embedOrigin']??'')??'';
        $wasPermanent=self::permanent($prior);
        $linkExpires=$old?self::linkExpiry($old['expires'],$prior):null;
        $sharedAccess=$origin!=='' && !isset($prior['embedTokenHash']);
        if ($mode==='status') {
            return ['id'=>$id,'version'=>$version,'expires'=>$wasPermanent?null:($old['expires']??null),
                'permanent'=>$wasPermanent,'linkExpires'=>$linkExpires,
                'snapshot'=>$old?self::project(self::current($s,$year,$prior),$prior['selection']??[]):null,
                'embedOrigin'=>$origin,'sharedAccess'=>$sharedAccess,
                'selection'=>$origin!==''?($prior['selection']??null):null];
        }
        ensure(($p['previous']??null)===$id,'Le partage a changé. Rouvrez la fenêtre.',409);
        if ($mode==='revoke') {
            ensure($old!==null && ($p['confirm']??null)===true,'Confirmez l’arrêt du partage.');
            $s->run('DELETE FROM action_shares WHERE exercise=?',[$year]);
            $s->audit($year,$portal->user,'Fin du partage des actions','action',$exercise['rev']);
            return ['revoked'=>true];
        }
        ensure(in_array($mode,['preview','create','previewUpdate','update'],true),'Commande de partage inconnue.');
        $update=in_array($mode,['previewUpdate','update'],true);
        if ($update) {
            ensure($old && $origin!=='' && ($p['version']??null)===$version,'Cette intégration a changé ou a expiré. Rouvrez le partage.',409);
            ensure(!array_key_exists('hours',$p) && !array_key_exists('embedOrigin',$p),
                'Un autre site ou une nouvelle durée du lien simple nécessite un nouveau lien.',409);
            ensure(!$wasPermanent || array_key_exists('permanent',$p),'Confirmez la durée de l’intégration.',409);
            $embedOrigin=$origin;
            $p+=self::display($prior['selection']??[]);
            $hours=null;
        } else {
            $hours=$p['hours']??null;
            ensure(in_array($hours,self::HOURS,true),'Durée de partage invalide.');
            $embedOrigin=self::origin(array_key_exists('embedOrigin',$p)?$p['embedOrigin']:'');
            ensure($embedOrigin!==null,'Indiquez une seule origine HTTPS sans chemin, par exemple https://www.example.org.');
        }
        $permanent=array_key_exists('permanent',$p)?$p['permanent']:false;
        ensure(is_bool($permanent) && (!$permanent || $embedOrigin!==''),'Le partage permanent nécessite une intégration HTTPS autorisée.');
        $temporary=$update && $wasPermanent && !$permanent;
        $embedHours=$p['embedHours']??null;
        ensure($temporary?in_array($embedHours,self::HOURS,true):!array_key_exists('embedHours',$p),
            'Choisissez une durée valide pour revenir à une intégration temporaire.');
        ensure(($p['exerciseRev']??null)===$exercise['rev'],'L’exercice a changé. Rouvrez l’aperçu.',409);
        $selection=self::settings($p,$embedOrigin);
        $live=$selection['live'];
        $view=$embedOrigin!==''?self::display($selection):[];
        $keys=array_key_exists('photos',$p)?$p['photos']:[];
        ensure(is_array($keys) && array_is_list($keys),'Sélection de photos invalide.');
        if ($keys) {
            ensure($embedOrigin!=='' && (!$update || !$sharedAccess) && ($view['embedSwitch'] || $view['embedView']==='board'),
                'Les photos nécessitent une iframe distincte avec accès au tableau.');
            foreach ($keys as $key) ensure(is_string($key) && preg_match('/^[0-9a-f]{64}$/D',$key),'Photo invalide.');
            $selection['photos']=array_values(array_unique($keys));
            sort($selection['photos']);
        }
        $photos=ActionSharePhotos::allowed($s,$year,$selection['photos']??[],true);
        // Un changement de vue seul ne doit pas republier les tâches modifiées depuis l'instantané.
        $viewOnly=$update && ($prior['selection']['scope']??null)==='board' && ($prior['selection']['calendar']??false)
            && $permanent===$wasPermanent && $live===self::live($prior)
            && $view!==self::display($prior['selection'])
            && ((!$selection['embedSwitch'] && $selection['embedView']==='dashboard')
                || ($selection['photos']??[])===($prior['selection']['photos']??[]));
        $snapshot=$viewOnly?self::current($s,$year,$prior):self::summary($s,$year,$selection,$photos);
        ensure($update || array_sum($snapshot['counts'])>0,'Ajoutez une action avant de partager le tableau.');
        $stored=$viewOnly?$prior:$snapshot+['embedOrigin'=>$embedOrigin];
        // Passer au bilan seul retire les photos sans remplacer les textes du tableau figé.
        if ($viewOnly && !$photos && isset($prior['selection']['photos'])) $stored=self::filterPhotos($stored);
        if ($embedOrigin!=='') $stored['selection']=$selection;
        if ($update && isset($prior['embedTokenHash'])) {
            $stored['embedTokenHash']=$prior['embedTokenHash'];
            // Une prévisualisation restreinte ne valide pas de nouvelles fiches pour le lien complet.
            if (!$viewOnly && !$selection['embedSwitch'] && $linkExpires>time()) {
                $stored['simpleSnapshot']=self::filterPhotos($prior['simpleSnapshot']??self::publicSnapshot($prior));
            }
        }
        if ($permanent) $stored['permanent']=true;
        if ($update && ($temporary || isset($prior['linkExpires']))) $stored['linkExpires']=$linkExpires;
        $proof=self::proof($portal->user,[$update,$version,$hours,$embedHours,$stored,$exercise['rev'],$id]);
        if ($mode==='preview'||$mode==='previewUpdate') {
            $snapshot=self::project($snapshot,$selection);
            return compact('snapshot','proof','embedOrigin','live','permanent','viewOnly')+$view+['sharedAccess'=>$update && $sharedAccess];
        }
        ensure($s->hasTable('action_shares'),'Mettez à jour le schéma de l’installation.',409);
        ensure(($p['confirm']??null)===true && is_string($p['proof']??null) && hash_equals($proof,$p['proof']),
            'Relisez l’aperçu avant de partager.',409);
        if ($update) {
            ensure($wasPermanent || $old['expires']>time(),'Cette intégration a expiré.',409);
            $expires=$temporary?time()+3600*$embedHours:$old['expires'];
            // Le code d’intégration et le site autorisé restent inchangés.
            $s->run('UPDATE action_shares SET snapshot=?,expires=? WHERE exercise=? AND link_id=?',[encode($stored),$expires,$year,$id]);
            $event=match(true) {
                $viewOnly=>'Modification des vues de l’iframe',
                $temporary=>'Retour au partage temporaire des actions',
                $permanent && !$wasPermanent=>'Partage permanent des actions sur le site autorisé',
                default=>$live?'Suivi automatique des actions':'Bilan figé des actions',
            };
            $s->audit($year,$portal->user,$event,'action',$exercise['rev']);
            return compact('live','embedOrigin')+$view+($permanent?['permanent'=>true,'expires'=>null,'linkExpires'=>$linkExpires]:compact('expires'));
        }
        $token=bin2hex(random_bytes(32));
        // Le lien simple peut ouvrir les deux vues. Son accès reste distinct de celui du site.
        if ($embedOrigin!=='') {
            $embedToken=bin2hex(random_bytes(32));
            $stored['embedTokenHash']=hash('sha256',$embedToken);
            $view['embedToken']=$embedToken;
        }
        $linkId=identifier();
        $expires=time()+3600*$hours;
        $s->run('DELETE FROM action_shares WHERE exercise=?',[$year]);
        $s->run('INSERT INTO action_shares(exercise,link_id,token_hash,expires,snapshot) VALUES(?,?,?,?,?)',
            [$year,$linkId,hash('sha256',$token),$expires,encode($stored)]);
        $s->audit($year,$portal->user,$permanent?'Partage permanent des actions sur le site autorisé':'Partage temporaire des actions','action',$exercise['rev']);
        return compact('token','linkId','embedOrigin','live')+$view+($permanent?['permanent'=>true,'expires'=>null,'linkExpires'=>$expires]:compact('expires'));
    }

    /** Le GET ne connaît que l’identifiant public. Le POST exige toujours le secret. */
    private static function active(Store $s,?string $token,?string $embed): array {
        ensure($token!==null || $embed!==null,self::UNAVAILABLE,404);
        if ($token!==null) ensure(preg_match('/^[0-9a-f]{64}$/D',$token)===1,self::UNAVAILABLE,404);
        if ($embed!==null) ensure(preg_match('/^[0-9a-f]{32}$/D',$embed)===1,self::UNAVAILABLE,404);
        ensure($s->hasTable('action_shares'),self::UNAVAILABLE,404);
        $column=$embed!==null?'link_id':'token_hash';
        $value=$embed??hash('sha256',$token);
        $row=$s->one("SELECT a.exercise,a.link_id,a.token_hash,a.snapshot,a.expires FROM action_shares a JOIN exercises e ON e.id=a.exercise
            WHERE a.$column=? AND e.state<>'Archivé'",[$value]);
        ensure($row!==null,self::UNAVAILABLE,404);
        $row['snapshot']=decode($row['snapshot']);
        if ($embed!==null) {
            if ($token!==null) {
                $expected=$row['snapshot']['embedTokenHash']??$row['token_hash'];
                ensure(is_string($expected) && hash_equals($expected,hash('sha256',$token)),self::UNAVAILABLE,404);
            }
            $origin=$row['snapshot']['embedOrigin']??'';
            ensure($row['link_id']===$embed && is_string($origin) && $origin!=='' && self::origin($origin)===$origin,
                self::UNAVAILABLE,404);
            if (self::permanent($row['snapshot'])) $row['expires']=null;
        } else {
            $row['expires']=self::linkExpiry($row['expires'],$row['snapshot']);
        }
        ensure(($row['expires']===null || $row['expires']>time()) && Modules::settings($s)['enabled']['action'],self::UNAVAILABLE,404);
        return $row;
    }

    public static function frameOrigin(Store $s,string $embed): string {
        return self::active($s,null,$embed)['snapshot']['embedOrigin'];
    }

    public static function read(Store $s,string $token,?string $embed=null,?string $photo=null): array {
        $row=self::active($s,$token,$embed);
        $stored=$row['snapshot'];
        if ($photo!==null) {
            $selection=$stored['selection']??[];
            ensure($embed!==null && isset($stored['embedTokenHash']) && ($selection['scope']??null)==='board'
                && (($selection['embedSwitch']??false) || ($selection['embedView']??null)==='board')
                && in_array($photo,$selection['photos']??[],true),self::UNAVAILABLE,404);
            return ActionSharePhotos::image($s,$row['exercise'],$photo);
        }
        // Le lien de consultation classique conserve le dernier aperçu explicitement approuvé.
        $live=$embed!==null && self::live($stored);
        $snapshot=$embed!==null?self::current($s,$row['exercise'],$stored)
            :self::filterPhotos(self::publicSnapshot($stored['simpleSnapshot']??$stored));
        $view=$embed!==null?self::display($stored['selection']??[]):[];
        // Avec un ancien code, l’adresse de l’iframe et le lien simple partagent le même accès.
        // Retirer le paramètre embed ne doit jamais rouvrir une vue masquée.
        if ($embed!==null || !isset($stored['embedTokenHash'])) {
            $snapshot=self::project($snapshot,$stored['selection']??[]);
        }
        return compact('snapshot')+['expires'=>$row['expires'],'now'=>time()]+$view+($live?['live'=>true]:[])
            +($row['expires']===null?['permanent'=>true]:[]);
    }

    public static function serve(array $config): never {
        // Le fragment du lien reste côté navigateur. Seul un POST de lecture transmet le jeton.
        header('Referrer-Policy: no-referrer');
        $test=PHP_SAPI==='cli-server' && ($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1' &&
            ($_SERVER['HTTP_HOST']??'')==='127.0.0.1:'.($_SERVER['SERVER_PORT']??'');
        $portal=$test?'http://'.$_SERVER['HTTP_HOST']:Access::localOrigin($config);
        $embed=$_GET['embed']??null;
        ensure($embed===null || is_string($embed),self::UNAVAILABLE,404);
        $method=$_SERVER['REQUEST_METHOD'];
        if ($method==='GET') {
            if ($embed!==null) {
                $s=new Store($config['storage'],readOnly:true,database:$config['database']??null);
                $origin=$s->tx(fn()=>self::frameOrigin($s,$embed),false);
            }
            header('Content-Type: text/html; charset=UTF-8');
            require dirname(__DIR__).'/Views/task-share.php';
            if ($embed!==null) {
                // Remplacer la CSP par défaut uniquement après les contrôles du lien
                // et le rendu de la page publique. Les erreurs conservent DENY.
                $nonce=COPRO_FINANCE_ASSET_NONCE;
                header("Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-$nonce'; style-src 'self'; connect-src 'self'; img-src 'self' data:; font-src 'self'; base-uri 'none'; form-action 'none'; object-src 'none'; sandbox allow-scripts allow-same-origin allow-popups; frame-ancestors $origin",true);
                header_remove('X-Frame-Options');
            }
            exit;
        }
        ensure($method==='POST','Méthode interdite',405);
        ensure(in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'none',['same-origin','none'],true),'Origine interdite',403);
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            ensure($_SERVER['HTTP_ORIGIN']===$portal || ($_SERVER['HTTP_ORIGIN']==='null' && ($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='same-origin'),
                'Origine interdite',403);
        }
        ensure(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]==='text/plain','Contenu inattendu',415);
        // La clé de la photo reste dans le corps du POST, comme le jeton de l’intégration.
        $body=(string)file_get_contents('php://input',false,null,0,130);
        ensure(preg_match('/^([0-9a-f]{64})(?:\n([0-9a-f]{64}))?$/D',$body,$parts)===1,self::UNAVAILABLE,404);
        $s=new Store($config['storage'],readOnly:true,database:$config['database']??null);
        $data=$s->tx(fn()=>self::read($s,$parts[1],$embed,$parts[2]??null),false);
        header('Content-Type: application/json; charset=UTF-8');
        echo encode($data);
        exit;
    }
}
