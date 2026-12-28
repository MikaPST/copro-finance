<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un seul fournisseur choisi dans la configuration privée, jamais par un paramètre HTTP. */
final class Access {
    public const MODES=['local','wordpress_oidc'];

    public static function mode(array $cfg): string {
        $mode=$cfg['auth_mode']??null;
        ensure(in_array($mode,self::MODES,true),
            'Mode de connexion absent ou incompatible. Demandez à l’administrateur de configurer les comptes locaux ou Copro Finance Connect.',503);
        return $mode;
    }

    public static function localOrigin(array $cfg): string {
        $origin=$cfg['portal']??'';
        $loopback=PHP_SAPI==='cli-server' && ($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1'
            && ($_SERVER['SERVER_NAME']??'')==='127.0.0.1'
            && $origin==='http://127.0.0.1:'.($_SERVER['SERVER_PORT']??'');
        if (Installer::dockerLoopback()) $loopback=$origin===Environment::get('PORTAL');
        $lan=Installer::dockerLan() && $origin===Environment::lanOrigin() && self::mode($cfg)==='local';
        ensure($loopback || $lan || (is_string($origin) && preg_match('~^https://[a-z0-9.-]+$~iD',$origin)===1
            && in_array(strtolower($_SERVER['HTTPS']??''),['on','1'],true)),'Portail HTTPS requis',403);
        ensure(strtolower($_SERVER['HTTP_HOST']??'')===strtolower(explode('://',$origin,2)[1]),'Hôte du portail incorrect',403);
        return $origin;
    }

    public static function nonce(Identity $user,string $purpose): string {
        ensure($user->local!==$user->oidc,'Session non reconnue',403);
        return $user->local?LocalAuth::nonce($purpose):OidcAuth::nonce($purpose);
    }

    public static function verify(Identity $user,string $purpose,mixed $value): bool {
        return is_string($value) && hash_equals(self::nonce($user,$purpose),$value);
    }

    public static function links(Identity $user): array {
        return ['authMode'=>$user->local?'local':'wordpress_oidc','logout'=>'/?action=logout',
            'logoutNonce'=>self::nonce($user,'account')];
    }

    /** À utiliser en maintenance lors d'un changement de fournisseur, même pour un retour arrière. */
    public static function revoke(Store $s,array $args): array {
        ensure(PHP_SAPI==='cli' && count($args)===3 && $args[2]==='--confirmer',
            'Ajoutez --confirmer pour révoquer les sessions locales et les accès MCP de lecture.');
        $local=$s->isMaria()?$s->hasTable('accounts_sessions'):is_file($s->root.'/accounts.sqlite');
        if ($local) new LocalAccounts($s);
        return $s->tx(function() use ($s,$local) {
            $sessions=$local?$s->run('DELETE FROM accounts.sessions')->rowCount():0;
            $oidc=$s->hasTable('oidc_sessions')?$s->run('DELETE FROM oidc_sessions')->rowCount():0;
            $grants=$s->hasTable('mcp_read_access')
                ?$s->run('DELETE FROM mcp_read_access')->rowCount():0;
            $s->audit('',null,'révocation des sessions locales et des accès MCP',"sessions=$sessions, OIDC=$oidc, MCP=$grants");
            return ['localSessions'=>$sessions,'mcpAccess'=>$grants]+($oidc?['oidcSessions'=>$oidc]:[]);
        });
    }
}
