<?php
declare(strict_types=1);
namespace CoproFinance;
use CoproFinance\Connect\ProfileIds;

/** Carnet de la résidence, indépendant des exercices et de leurs publications. */
final class Contacts {
    private const AUDIENCES=['council','owners','syndic'];
    private const REFRESH='Cette fiche a changé. Actualisez le carnet avant de la modifier.';
    private const PRIVATE='Cette fiche ne peut pas être modifiée.';
    private const CONNECT='Partage indisponible. Vérifiez le profil et la mise à jour de Copro Finance Connect.';

    public function __construct(private Portal $portal,private ?OidcClient $client=null,private string $issuer='') {}

    /** Ne jamais transférer un consentement d'un mandat à l'autre. */
    public static function withdraw(Store $s,int $id,?string $role): void {
        if ($s->hasTable('portal_contacts')) {
            $row=$s->one('SELECT details FROM portal_contacts WHERE account_id=?',[$id]);
            if (!$row) return;
            $details=decode($row['details']);
            unset($details['position']);
            $s->run('UPDATE portal_contacts SET kind=?,details=?,share_council=0,share_owners=0,share_syndic=0,binding=NULL,rev=rev+1 WHERE account_id=?',
                [self::profileKind($role),encode($details),$id]);
        }
    }

    private static function profileKind(?string $role): string {
        return match($role) {
            'administrator'=>'admin', ProfileIds::COUNCIL=>'council', ProfileIds::OWNER=>'owner', default=>'inactive',
        };
    }

    private function audience(): string {
        $u=$this->portal->user;
        return $u->syndic?'syndic':($u->edit?'council':'owners');
    }

    private function personalKind(): ?string {
        $u=$this->portal->user;
        return match(true) {
            $u->syndic=>null, $u->admin=>'admin', $u->edit=>'council', default=>'owner',
        };
    }

    /** Vérifier les profils des fiches accessibles et du compte connecté, sans envoyer les coordonnées. */
    private function bindings(bool $others): array {
        $s=$this->portal->s;
        $u=$this->portal->user;
        if (!$u->oidc || !$this->client || $this->issuer==='') return [];
        $filter=$u->admin?'account_id IS NOT NULL':'share_'.$this->audience().'=1 AND binding IS NOT NULL';
        $where=$others && $s->hasTable('portal_contacts')
            ?' OR id IN (SELECT account_id FROM portal_contacts WHERE '.$filter.')':'';
        $accounts=$s->all('SELECT id,wp_id,subject FROM oidc_accounts WHERE issuer=? AND (id=?'.$where.')',[$this->issuer,$u->id]);
        $subjects=[];
        foreach ($accounts as $row) $subjects[(int)$row['wp_id']]=$row['subject'];
        try {
            $active=$this->client->contactBindings($subjects);
        } catch (Problem) {
            // La gestion des fiches et les contacts professionnels restent disponibles avec un ancien Connect.
            return [];
        }
        $result=[];
        foreach ($accounts as $row) {
            $grant=$active[$row['subject']]??null;
            if ($grant) $result[(int)$row['id']]=$grant;
        }
        $mine=$result[$u->id]??null;
        if (!$mine || Identity::ROLE_LABELS[$mine['role']]!==$u->roleLabel) return [];
        return $result;
    }

    public function listing(): array {
        $u=$this->portal->user;
        $s=$this->portal->s;
        $active=$this->bindings(true);
        $ready=!$u->oidc || isset($active[$u->id]);
        $out=['mine'=>null,'cards'=>[],'canShare'=>$ready,'manage'=>$u->edit,
            'personalKind'=>$this->personalKind()];
        if (!$s->hasTable('portal_contacts')) return $out;
        // Relire les consentements après le contrôle externe, sans garder de verrou pendant l'appel réseau.
        // La visibilité des organisations est fixe. Seules les personnes choisissent leurs destinataires.
        $business=($u->edit || $u->syndic)?"kind IN ('syndic','professional')":"kind='syndic'";
        $where=$business.' OR (account_id IS NOT NULL AND share_'.$this->audience().'=1)'.($u->syndic?'':' OR account_id=?');
        $rows=$u->admin?$s->all('SELECT * FROM portal_contacts'):
            $s->all('SELECT * FROM portal_contacts WHERE '.$where,$u->syndic?[]:[$u->id]);
        foreach ($rows as $row) {
            $account=$row['account_id']===null?null:(int)$row['account_id'];
            $mine=$account===$u->id && !$u->syndic;
            $kind=$row['kind'];
            $current=true;
            if ($account!==null) {
                $grant=$active[$account]??null;
                $current=$u->oidc
                    ?($grant!==null && $row['binding']===$grant['version'])
                    :($account<Identity::OIDC_MIN && $row['binding']===null);
                if (!$mine && !$current && !$u->admin) continue;
                if ($u->admin && !$mine && $u->oidc) $kind=self::profileKind($grant['role']??null);
                if ($mine && $kind!==$out['personalKind']) $current=false;
            }
            $item=['kind'=>$mine?$out['personalKind']:$kind,'details'=>decode($row['details'])];
            if ($account!==null && (!self::council($item['kind']) || $item['kind']!==$row['kind'])) {
                unset($item['details']['position']);
            }
            if ($mine || $u->admin || ($account===null && $u->edit)) {
                $item+=['id'=>$row['id'],'rev'=>(int)$row['rev'],'share'=>[]];
                if (!$mine && $account!==null) $item['member']=true;
                if ($current) foreach (self::AUDIENCES as $a) {
                    if ((int)$row['share_'.$a]===1) $item['share'][]=$a;
                }
            }
            if ($mine) $out['mine']=$item;
            else $out['cards'][]=$item;
        }
        return $out;
    }

    private static function council(string $kind): bool {
        return in_array($kind,['council','admin'],true);
    }

    private static function details(mixed $input,bool $personal,string $kind): array {
        $fields=['firstName'=>120,'lastName'=>120,'mobile'=>32,'phone'=>32,'email'=>254];
        if (!$personal) $fields+=['company'=>180,'position'=>120];
        elseif (self::council($kind)) $fields['position']=120;
        ensure(is_array($input) && !array_diff_key($input,$fields),'Champs de contact inconnus.');
        $data=[];
        foreach ($fields as $key=>$max) {
            $position=$personal && $key==='position';
            $v=plain($input[$key]??'',$position?4*$max:$max,false);
            if ($position) ensure(mb_strlen($v,'UTF-8')<=$max,'La fonction est limitée à 120 caractères.');
            ensure(!preg_match('/[\p{Cc}\p{Cf}]/u',$v),'Utilisez une seule ligne par champ.');
            $data[$key]=trim($v);
        }
        if ($personal) ensure($data['firstName']!=='' && $data['lastName']!=='','Indiquez votre prénom et votre nom.');
        else ensure($data['company']!=='','Indiquez le nom du cabinet ou de l’entreprise.');
        ensure($data['email']!=='' || $data['mobile']!=='' || $data['phone']!=='','Indiquez au moins un téléphone ou une adresse e-mail.');
        ensure($data['email']==='' || filter_var($data['email'],FILTER_VALIDATE_EMAIL)!==false,'Adresse e-mail invalide.');
        foreach (['phone','mobile'] as $key) {
            $number=preg_replace('/[\s().-]/u','',$data[$key]);
            ensure($data[$key]==='' || preg_match('/^\+?[0-9]{6,15}$/D',$number)===1,'Numéro de téléphone invalide.');
        }
        return $data;
    }

    public function save(array $p): array {
        $u=$this->portal->user;
        $s=$this->portal->s;
        $member=($p['kind']??null)==='member';
        $personal=$member || ($p['kind']??null)==='personal';
        ensure(!$u->syndic && ($personal || $u->edit) && (!$member || $u->admin),self::PRIVATE,403);
        $kind=$personal?$this->personalKind():($p['kind']??'');
        ensure($personal || in_array($kind,['syndic','professional'],true),'Type de fiche inconnu.');
        $id=$p['id']??null;
        $rev=$p['rev']??null;
        $delete=($p['op']??null)==='delete';
        ensure($delete || ($p['op']??null)==='save','Opération inconnue.');
        ensure((!$member && !$delete) || $id!=='','Sélectionnez une fiche existante.');
        $keys=['op','kind','id','rev'];
        if (!$delete) array_push($keys,'details','share');
        ensure(!array_diff(array_keys($p),$keys),'Paramètre inattendu.');
        ensure(is_string($id) && is_int($rev) && (($id==='' && $rev===0) ||
            (preg_match('/^[a-f0-9]{32}$/D',$id) && $rev>0)),'Référence de fiche invalide.');
        $share=$p['share']??[];
        // Une correction administrative ne vaut pas accord de diffusion du titulaire.
        if ($member) ensure($share===[],self::PRIVATE,403);
        if (!$personal) ensure($share===[],'La visibilité des fiches professionnelles est fixe.',403);
        $allowed=$u->edit?self::AUDIENCES:['council','syndic'];
        ensure(is_array($share) && array_is_list($share) && count($share)<=count($allowed),'Partage invalide.');
        foreach ($share as $a) ensure(in_array($a,$allowed,true),'Destinataire interdit.',403);
        $binding=null;
        if ($personal && $share && $u->oidc) {
            $binding=$this->bindings(false)[$u->id]['version']??null;
            ensure($binding!==null,self::CONNECT,409);
        }
        if (!$s->hasTable('portal_contacts')) {
            if ($s->isMaria()) $s->schema();
            else $s->tx(fn()=>$s->schema());
        }
        return $s->tx(function() use ($s,$u,$id,$kind,$rev,$personal,$member,$delete,$p,$share,$binding) {
            if ($personal && $u->oidc) {
                ensure($s->one('SELECT 1 FROM oidc_accounts WHERE id=? AND issuer=?',[$u->id,$this->issuer])!==null,self::PRIVATE,403);
            }
            if ($id!=='') {
                $row=$s->one('SELECT account_id,kind,rev FROM portal_contacts WHERE id=?',[$id]);
                ensure($row && match(true) {
                    $member=>$row['account_id']!==null && (int)$row['account_id']!==$u->id,
                    $personal=>(int)$row['account_id']===$u->id,
                    default=>$row['account_id']===null && $row['kind']===$kind,
                },self::PRIVATE,403);
                if ($member) $kind=$row['kind'];
                ensure((int)$row['rev']===$rev,self::REFRESH,409);
            } else {
                if ($personal) ensure(!$s->one('SELECT 1 FROM portal_contacts WHERE account_id=?',[$u->id]),self::REFRESH,409);
                $id=identifier();
            }
            if ($delete) {
                $s->run('DELETE FROM portal_contacts WHERE id=?',[$id]);
            } else {
                $details=self::details($p['details']??null,$personal,$kind);
                $args=[$kind,encode($details),(int)in_array('council',$share,true),
                    (int)in_array('owners',$share,true),(int)in_array('syndic',$share,true),$binding,$id];
                if ($rev===0) {
                    $s->run('INSERT INTO portal_contacts(kind,details,share_council,share_owners,share_syndic,binding,id,account_id)
                        VALUES(?,?,?,?,?,?,?,?)',[...$args,$personal?$u->id:null]);
                } else {
                    $s->run('UPDATE portal_contacts SET kind=?,details=?,share_council=?,share_owners=?,share_syndic=?,binding=?,rev=rev+1 WHERE id=?',$args);
                }
            }
            $action=$delete?'contact.suppression':($rev?'contact.modification':'contact.creation');
            $s->audit('',$u,$member?$action.'.admin':$action,$id,$rev+1);
            return ['ok'=>true];
        });
    }
}
