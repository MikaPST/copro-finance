<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Une liste de candidats pour les administrateurs. Le rôle se vérifie à chaque utilisation. */
final class CouncilDirectory {
    public static function members(Store $s,array $cfg): array {
        if (Access::mode($cfg)==='wordpress_oidc') {
            if (!$s->hasTable('oidc_accounts')) return [];
            $issuer=OidcClient::settings($cfg['oidc']??[])['issuer'];
            $rows=$s->all('SELECT id,wp_id FROM oidc_accounts WHERE issuer=? AND last_role IN (?,?) ORDER BY wp_id',
                [$issuer,Identity::COUNCIL_ROLE,ProfileIds::previous(Identity::COUNCIL_ROLE)]);
            return array_map(fn($r)=>['id'=>(int)$r['id'],'name'=>'WordPress n° '.$r['wp_id']],$rows);
        }
        if (!$s->isMaria() && !in_array('accounts',array_column($s->all('PRAGMA database_list'),'name'),true)) return [];
        return $s->all('SELECT id,name FROM accounts.users WHERE enabled=1 AND temporary_until=0 AND role IN (?,?) ORDER BY name,id',
            [Identity::COUNCIL_ROLE,ProfileIds::previous(Identity::COUNCIL_ROLE)]);
    }
}
