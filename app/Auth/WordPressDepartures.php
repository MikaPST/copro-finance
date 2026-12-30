<?php
declare(strict_types=1);
namespace CoproFinance;

/** Réception d'un départ confirmé et rattrapage si le portail était indisponible. */
final class WordPressDepartures {
    private const REFUSED = 'Notification WordPress refusée.';

    public static function receive(Store $s,array $cfg): void {
        ensure(($_SERVER['REQUEST_METHOD']??'')==='POST' && !isset($_SERVER['HTTP_ORIGIN'])
            && ($_SERVER['CONTENT_TYPE']??'')==='application/json',self::REFUSED,403);
        $body=file_get_contents('php://input',false,null,0,513);
        ensure(is_string($body),self::REFUSED,403);
        self::notice($s,$cfg,$body,$_SERVER['HTTP_X_COPRO_DEPARTURE']??'');
    }

    public static function notice(Store $s,#[\SensitiveParameter] array $cfg,#[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $proof): void {
        ensure(Access::mode($cfg)==='wordpress_oidc' && strlen($body)<=512 && strlen($proof)===64,self::REFUSED,403);
        $settings=OidcClient::settings($cfg['oidc']);
        $key=hash_hmac('sha256','copro-finance:departure:v1:'.$settings['client_id'],$settings['client_secret'],true);
        ensure(hash_equals(hash_hmac('sha256',$settings['issuer']."\n".$cfg['portal']."\n".$body,$key),$proof),self::REFUSED,403);
        $event=json_decode($body,true,4);
        ensure(is_array($event) && count($event)===3 && is_int($event['time']??null) && abs(time()-$event['time'])<=300
            && is_int($event['wp_id']??null) && $event['wp_id']>0 && $event['wp_id']<Identity::LOCAL_MIN
            && is_string($event['sub']??null) && preg_match('/^[a-f0-9]{32}$/D',$event['sub']),self::REFUSED,403);
        self::remove($s,$settings['issuer'],$event['wp_id'],$event['sub']);
    }

    public static function sync(Store $s,OidcClient $client,string $issuer,?int $wpId=null): int {
        $params=[$issuer];
        if ($wpId!==null) $params[]=$wpId;
        $rows=$s->all('SELECT wp_id,subject FROM oidc_accounts WHERE issuer=?'.($wpId===null?'':' AND wp_id=?').
            ' ORDER BY wp_id,id',$params);
        $total=0;
        $batch=[];
        // Deux identités successives portant le même numéro ne sont jamais confondues.
        $send=static function(array $batch) use ($client,$s,$issuer,&$total): void {
            foreach ($client->departures($batch) as $id=>$sub) {
                if (self::remove($s,$issuer,$id,$sub)) ++$total;
            }
        };
        foreach ($rows as $row) {
            $id=(int)$row['wp_id'];
            if (isset($batch[$id]) || count($batch)===64) {
                $send($batch);
                $batch=[];
            }
            $batch[$id]=$row['subject'];
        }
        if ($batch) $send($batch);
        return $total;
    }

    public static function refresh(Store $s,OidcClient $client,string $issuer,bool $force=false,?int $wpId=null): void {
        // Les anciens connecteurs n'acceptent pas cette opération. Ne rien effacer en cas d'erreur.
        $path=$s->root.'/.wordpress-departures.lock';
        if (is_link($path)) return;
        $lock=@fopen($path,'c+');
        if (!$lock) return;
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) return;
            if (!$force && (int)fgets($lock,20)>time()-300) return;
            if ($wpId===null) {
                rewind($lock);
                ftruncate($lock,0);
                fwrite($lock,(string)time());
            }
            self::sync($s,$client,$issuer,$wpId);
        } catch (Problem $e) {
            if (!in_array($e->getCode(),[401,403,502,503],true)) throw $e;
        } finally {fclose($lock);}
    }

    private static function remove(Store $s,string $issuer,int $wpId,string $sub): bool {
        return $s->tx(static function() use ($s,$issuer,$wpId,$sub) {
            $row=$s->one('SELECT id FROM oidc_accounts WHERE issuer=? AND wp_id=? AND subject=?',[$issuer,$wpId,$sub]);
            if (!$row) return false;
            $id=(int)$row['id'];
            ensure($id>=Identity::OIDC_MIN,self::REFUSED,403);
            McpAccess::invalidateAccount($s,$id);
            ExerciseReopening::invalidateAccount($s,$id);
            foreach (['portal_contacts'=>'account_id','review_drafts'=>'actor','mcp_previews'=>'author',
                'notifications'=>'user','preferences'=>'user','oidc_sessions'=>'account'] as $table=>$field) {
                if ($s->hasTable($table)) $s->run("DELETE FROM $table WHERE $field=?",[$id]);
            }
            // Conserver les actes du conseil, sans le profil ni le nom de l'ancien titulaire.
            foreach (['events','history','audit'] as $table) {
                $s->run("UPDATE $table SET author=-1,author_name='Ancien membre',author_role=NULL WHERE author=?",[$id]);
            }
            $s->run("UPDATE audit SET target='Ancien membre' WHERE target=? OR (target=? AND action LIKE 'wordpress.%')
                OR (action LIKE '%MCP%' AND (target=? OR target LIKE ?))",['compte:'.$id,'wp:'.$wpId,(string)$id,$id.' · %']);
            $s->run('UPDATE publications SET author=-1 WHERE author=?',[$id]);
            if ($s->hasTable('portal_modules')) $s->run('UPDATE portal_modules SET author=-1 WHERE author=?',[$id]);
            // Le déclencheur des dépenses s'exécute aussi lors d'un simple changement d'auteur.
            $status=$s->all("SELECT id,actual_status FROM exercises WHERE id IN
                (SELECT exercise FROM records WHERE kind='expense' AND author=?)",[$id]);
            $s->run('UPDATE records SET author=-1 WHERE author=?',[$id]);
            foreach ($status as $year) $s->run('UPDATE exercises SET actual_status=? WHERE id=?',[$year['actual_status'],$year['id']]);
            $s->run('DELETE FROM oidc_accounts WHERE id=?',[$id]);
            $s->audit('',null,'wordpress.départ');
            Language::forget($s->root,$id);
            return true;
        });
    }
}
