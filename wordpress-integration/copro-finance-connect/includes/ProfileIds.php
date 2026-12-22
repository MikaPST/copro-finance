<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

/** Identifiants du portail. Ne jamais traduire les noms de rôles libres d’un site WordPress. */
final class ProfileIds {
    public const COUNCIL = 'copro_finance_conseil_syndical';
    public const OWNER = 'copro_finance_coproprietaire';
    public const MANAGER = 'copro_finance_syndic';
    private const PREVIOUS = [
        self::COUNCIL => 'origine_conseil_syndical',
        self::OWNER => 'origine_coproprietaire',
        self::MANAGER => 'origine_syndic',
    ];

    public static function current(string $profile): string {
        return array_search($profile, self::PREVIOUS, true) ?: $profile;
    }

    public static function previous(string $profile): string {
        return self::PREVIOUS[$profile] ?? $profile;
    }

    /** Seuls les champs de profil changent sur le fil. Les slugs, libellés, identifiants et droits restent intacts. */
    public static function previousReply(array $body): array {
        $translate = static function (array $row): array {
            foreach (['copro_role', 'profile', 'next'] as $key) {
                if (is_string($row[$key] ?? null)) $row[$key] = self::previous($row[$key]);
            }
            return $row;
        };
        foreach (['roles', 'members', 'changes'] as $key) {
            if (isset($body[$key])) $body[$key] = array_map($translate, $body[$key]);
        }
        if (isset($body['member'])) $body['member'] = $translate($body['member']);
        return $translate($body);
    }
}
