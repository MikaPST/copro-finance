<?php
declare(strict_types=1);
namespace Origine;

final readonly class Identity {
    public const COUNCIL_ROLE = 'origine_conseil_syndical';
    public const LOCAL_MIN = 1000000000000;
    public const OIDC_MIN = 10000000000000;

    public const ROLE_LABELS = [
        'administrator' => 'Administrateur',
        self::COUNCIL_ROLE => 'Conseil syndical',
        'origine_coproprietaire' => 'Copropriétaire',
        'origine_syndic' => 'Syndic',
    ];

    public bool $admin;
    public bool $edit;
    public bool $syndic;
    public string $roleLabel;

    public function __construct(public int $id, array $roles, public string $name = '',
        public readonly bool $local = false, public readonly bool $oidc = false,
        #[\SensitiveParameter] private ?string $oidcVersion = null) {
        $role = self::portalRole($roles);
        ensure($id > 0 && $role !== null,'Accès refusé',403);
        ensure(!$local || ($id>=self::LOCAL_MIN && $id<self::OIDC_MIN),'Identifiant local hors plage',403);
        ensure(!$oidc || ($id>=self::OIDC_MIN && $id<=99999999999999 && count($roles)===1),'Identifiant de connexion hors plage',403);
        $this->admin = $role === 'administrator';
        $this->edit = $this->admin || $role === self::COUNCIL_ROLE;
        $this->syndic = $role === 'origine_syndic';
        $this->roleLabel = self::ROLE_LABELS[$role];
    }

    private static function portalRole(array $roles): ?string {
        if (in_array('origine_syndic',$roles,true)) return count($roles)===1?'origine_syndic':null;
        foreach (array_keys(self::ROLE_LABELS) as $role) {
            if (in_array($role,$roles,true)) return $role;
        }
        return null;
    }

    /** Nom et statut observés dans la session qui effectue l'opération. */
    public function historicalProfile(): array {
        if (!$this->local && !$this->oidc) return [null,null];
        return [$this->name !== '' ? $this->name : null,$this->roleLabel];
    }

    public function editor(): void {ensure($this->edit,'Écriture interdite',403);}
    public function administrator(): void {ensure($this->admin,'Administration requise',403);}

    /** Valeur serveur issue de UserInfo, exclue de l'identité sérialisée et de l'historique. */
    public function oidcVersion(): ?string {
        return $this->admin && $this->oidc ? $this->oidcVersion : null;
    }
}
