<?php
declare(strict_types=1);
namespace CoproFinance;

/** Préférences privées et indépendantes des exercices. Le navigateur ne fournit jamais d’identité. */
final class Language {
    private const IO='Les réglages de langue sont indisponibles. Vérifiez le stockage privé.';
    private const DENIED='Seul l’administrateur principal peut changer la langue du portail.';

    public static function valid(mixed $locale): bool {
        return I18n::valid($locale);
    }

    private static function path(string $root,int $id=0,bool $create=false): string {
        $dir=$root.'/.languages';
        clearstatcache(true,$dir);
        ensure(!is_link($dir),self::IO,503);
        if ($create && !file_exists($dir)) {
            ensure(@mkdir($dir,0700) || is_dir($dir),self::IO,503);
        }
        ensure(!file_exists($dir) || (!is_link($dir) && is_dir($dir)),self::IO,503);
        $path=$dir.($id===0?'/site.json':'/user-'.$id.'.json');
        clearstatcache(true,$path);
        ensure(!is_link($path) && (!file_exists($path) || is_file($path)),self::IO,503);
        return $path;
    }

    private static function read(string $root,int $id=0): ?array {
        $path=self::path($root,$id);
        if (!file_exists($path)) return null;
        $raw=@file_get_contents($path,false,null,0,257);
        ensure(is_string($raw) && strlen($raw)<=256,self::IO,503);
        $data=json_decode($raw,true,3);
        ensure(is_array($data) && self::valid($data['locale']??null),self::IO,503);
        if (!$id) ensure(is_int($data['principal']??null) && ($data['principal']===0 ||
            ($data['principal']>=Identity::LOCAL_MIN && $data['principal']<Identity::OIDC_MIN)),self::IO,503);
        return $data;
    }

    private static function write(string $root,int $id,array $data,bool $install=false): void {
        $path=self::path($root,$id,true);
        $tmp=$install?$path:$path.'.'.identifier().'.tmp';
        $file=@fopen($tmp,'xb');
        ensure($file!==false,self::IO,503);
        $done=false;
        try {
            $raw=encode($data);
            try {ensure(@fwrite($file,$raw)===strlen($raw) && fflush($file) && fsync($file),self::IO,503);}
            finally {fclose($file);}
            if (!$install) ensure(!is_link($path) && @rename($tmp,$path),self::IO,503);
            $done=true;
        } finally {if (!$done) @unlink($tmp);}
    }

    public static function install(string $root,string $locale,int $principalId): void {
        ensure(self::valid($locale),'Langue non prise en charge.');
        ensure($principalId===0 || ($principalId>=Identity::LOCAL_MIN && $principalId<Identity::OIDC_MIN),self::DENIED,403);
        self::write($root,0,['locale'=>$locale,'principal'=>$principalId],true);
    }

    public static function site(string $root): string {
        try {return self::read($root)['locale']??'fr';}
        catch (Problem) {return 'fr';}
    }

    public static function forUser(string $root,int $id): string {
        // Les comptes locaux et OIDC ont des plages d’identifiants distinctes et non réutilisées.
        if ($id>=Identity::LOCAL_MIN) {
            try {return self::read($root,$id)['locale']??self::site($root);}
            catch (Problem) {}
        }
        return self::site($root);
    }

    /** Les versions antérieures distinguent le compte créé par l’assistant ou par la première commande CLI. */
    private static function localPrincipal(Store $s,?array $site): ?int {
        if (!empty($site['principal'])) return $site['principal'];
        $proof=$s->all("SELECT target FROM audit WHERE exercise='' AND author=0 AND rev=1 AND result='OK'
            AND action IN (?,?) LIMIT 2",['création du premier administrateur','création de compte local']);
        if (count($proof)!==1 || !preg_match('/^[1-9][0-9]{12}$/D',$proof[0]['target'])) return null;
        return (int)$proof[0]['target'];
    }

    private static function activeLocal(Store $s,int $id): array {
        $account=$s->one('SELECT id,role FROM accounts.users WHERE id=? AND enabled=1 AND temporary_until=0',[$id]);
        ensure((bool)$account,'Compte indisponible',403);
        return $account;
    }

    /** Reprise uniquement depuis l’hébergement et sans remplacement d’un titulaire déjà établi. */
    public static function confirmLocalPrincipal(Store $s,int $id): void {
        ensure(PHP_SAPI==='cli' && $id>=Identity::LOCAL_MIN && $id<Identity::OIDC_MIN,self::DENIED,403);
        $s->tx(static function() use ($s,$id) {
            $site=self::read($s->root);
            ensure(self::localPrincipal($s,$site)===null,'Un titulaire est déjà identifié.',409);
            ensure(self::activeLocal($s,$id)['role']==='administrator',self::DENIED,403);
            $s->audit('',null,'confirmation du titulaire local',(string)$id);
            self::write($s->root,0,['locale'=>$site['locale']??'fr','principal'=>$id]);
        });
    }

    public static function settings(Store $s,Identity $user): array {
        try {
            $site=self::read($s->root);
            $default=$site['locale']??'fr';
            $personal=self::read($s->root,$user->id)['locale']??null;
            $canChange=$needsProof=false;
            if ($user->admin && $user->local) {
                $owner=self::localPrincipal($s,$site);
                $canChange=$owner===$user->id;
                $needsProof=$owner===null;
            } elseif ($user->admin && $user->oidc) {
                $canChange=WordPressAuthority::isPrincipal($s,$user);
            }
            return ['site'=>$default,'personal'=>$personal,'effective'=>$personal??$default,
                'canChange'=>$canChange,'needsProof'=>$needsProof];
        } catch (Problem) {
            return ['site'=>self::site($s->root),'personal'=>null,'effective'=>self::forUser($s->root,$user->id),
                'canChange'=>false,'unavailable'=>true];
        }
    }

    public static function save(Store $s,Identity $user,array $input,bool $site=false): array {
        ensure($user->local!==$user->oidc,'Session non reconnue',403);
        if ($site) $user->administrator();
        ensure(array_keys($input)===['locale'],'Seule la langue peut être modifiée.');
        $locale=$input['locale'];
        ensure(self::valid($locale) || (!$site && $locale===null),'Langue non prise en charge.');
        // Même verrou d’écriture que les départs et désactivations, avec nouvelle lecture du compte.
        $save=static fn()=>$s->tx(static function() use ($s,$user,$locale,$site) {
            if ($user->local) $account=self::activeLocal($s,$user->id);
            else ensure((bool)$s->one('SELECT 1 FROM oidc_accounts WHERE id=?',[$user->id]),'Compte indisponible',403);
            if ($site) {
                $current=self::read($s->root);
                $principal=$current['principal']??0;
                if ($user->local) {
                    ensure($account['role']==='administrator' && self::localPrincipal($s,$current)===$user->id,self::DENIED,403);
                    $principal=$user->id;
                } else ensure(WordPressAuthority::isPrincipal($s,$user),self::DENIED,403);
                $s->audit('',$user,'langue du portail',$locale);
                self::write($s->root,0,['locale'=>$locale,'principal'=>$principal]);
            } elseif ($locale===null) self::remove($s->root,$user->id);
            else self::write($s->root,$user->id,['locale'=>$locale]);
            return ['ok'=>true];
        });
        return $site && $user->oidc?WordPressAuthority::withAuthorityLock($s,$save):$save();
    }

    private static function remove(string $root,int $id): void {
        ensure($id>=Identity::LOCAL_MIN,self::IO,503);
        $path=self::path($root,$id);
        if (is_file($path)) ensure(@unlink($path),self::IO,503);
    }

    public static function forget(string $root,int $id): void {
        // Un défaut de stockage ne doit pas empêcher la révocation des accès.
        try {self::remove($root,$id);}
        catch (Problem) {error_log('Copro Finance · Suppression de la préférence de langue impossible. Vérifiez le stockage privé.');}
    }
}
