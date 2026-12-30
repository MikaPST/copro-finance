<?php
declare(strict_types=1);
namespace CoproFinance;

use PDO;

/**
 * Index privé de la seule installation locale, hors des sauvegardes d'exercices.
 * La base des comptes reste l'autorité sur les deux moteurs. Une révision
 * modifiée, même depuis la CLI, invalide un lien sans dépendre de cet index.
 */
final class LocalLinks {
    private PDO $db;

    public function __construct(Store $s) {
        $path=$s->root.'/local-access.sqlite';
        ensure(!is_link($path) && (!file_exists($path) || is_file($path)),'Stockage des invitations indisponible.',503);
        $this->db=new PDO('sqlite:'.$path,null,null,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec(<<<'SQL'
            PRAGMA busy_timeout=5000;
            CREATE TABLE IF NOT EXISTS names(account INTEGER PRIMARY KEY, label TEXT NOT NULL, boundary INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS links(
                account INTEGER PRIMARY KEY, rev INTEGER NOT NULL, purpose TEXT NOT NULL,
                digest TEXT UNIQUE, expires INTEGER NOT NULL, failed INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS address_changes(
                account INTEGER PRIMARY KEY, digest TEXT NOT NULL, expires INTEGER NOT NULL, remaining INTEGER NOT NULL
            );
            SQL);
    }

    private function query(string $sql,array $args=[]): \PDOStatement {
        $statement=$this->db->prepare($sql);
        $statement->execute($args);
        return $statement;
    }

    /** Garder la coupure exacte des noms composés sans dupliquer l'identité. */
    public function remember(int $id,string $name,string $first): void {
        $this->query('INSERT OR REPLACE INTO names VALUES(?,?,?)',[$id,hash('sha256',$name),strlen($first)]);
    }

    public function nameParts(int $id,string $name): array {
        $part=$this->query('SELECT label,boundary FROM names WHERE account=?',[$id])->fetch();
        return self::split($name,$part?:null);
    }

    private static function split(string $name,?array $part): array {
        if (!$part || $part['label']!==hash('sha256',$name)) return ['firstName'=>'','lastName'=>''];
        return ['firstName'=>substr($name,0,$part['boundary']),'lastName'=>substr($name,$part['boundary']+1)];
    }

    public function describe(array &$users): void {
        $names=$this->query('SELECT * FROM names')->fetchAll(PDO::FETCH_UNIQUE);
        $links=$this->query("SELECT account,rev,expires,failed FROM links WHERE purpose='activation'")->fetchAll(PDO::FETCH_UNIQUE);
        foreach ($users as &$user) {
            $id=$user['id'];
            $user+=self::split($user['name'],$names[$id]??null);
            $user['invitation']='';
            if ($user['mustChange'] && isset($links[$id])) {
                $link=$links[$id];
                $user['invitation']=$link['expires']<=time() || $link['rev']!==$user['rev']
                    ?'expired':($link['failed']?'failed':'pending');
            }
        }
    }

    /** Lier la demande aux deux boîtes, à la session et à la révision, sans conserver les codes. */
    private static function addressProof(array $user,string $email,#[\SensitiveParameter] array $codes): string {
        return LocalAuth::nonce(encode(['address',$user['id'],$user['rev'],$email,$codes]));
    }

    public static function addressMessage(#[\SensitiveParameter] string $code,bool $new,string $locale): array {
        return MailTemplate::render(
            topic:'Changement d’adresse de connexion',section:null,
            title:$new?'Confirmez votre nouvelle adresse':'Confirmez votre adresse actuelle',
            copy:$new?'Dans Mon profil, saisissez ce code dans le champ de votre nouvelle adresse.'
                :'Dans Mon profil, saisissez ce code dans le champ de votre adresse actuelle.',
            context:$code,note:'Ce code personnel est valable 10 minutes. Ne le communiquez à personne.',
            hint:'Si vous n’avez pas demandé ce changement, ignorez ce message et prévenez votre administrateur.',
            illustration:'password',locale:$locale
        );
    }

    public function sendAddressCodes(Store $s,array $cfg,array $user,string $email): void {
        $this->query('DELETE FROM address_changes WHERE account=? OR expires<=?',[$user['id'],time()]);
        $codes=[];
        try {
            $configure=null;
            ensure(Smtp::configure($s,false,static function(callable $setup) use (&$configure) {$configure=$setup;}),'SMTP indisponible.');
            Smtp::loadMailer($cfg);
            $locale=Language::forUser($s->root,(int)$user['id']);
            foreach ([$user['email'],$email] as $i=>$to) {
                $codes[]=(string)random_int(10000000,99999999);
                $mailer=new \PHPMailer\PHPMailer\PHPMailer(true);
                $configure($mailer);
                $mailer->Timeout=8;
                $mailer->addAddress($to);
                Smtp::message($mailer,self::addressMessage($codes[$i],$i===1,$locale));
                ensure($mailer->send(),'Envoi refusé.');
            }
        } catch (\Throwable) {
            throw new Problem(503,'Envoi des codes impossible. Votre adresse reste inchangée.');
        }
        $this->query('INSERT OR REPLACE INTO address_changes VALUES(?,?,?,5)',
            [$user['id'],self::addressProof($user,$email,$codes),time()+600]);
    }

    public function confirmAddress(array $user,string $email,#[\SensitiveParameter] array $input): void {
        $codes=[$input['oldCode']??null,$input['newCode']??null];
        foreach ($codes as $code) ensure(is_string($code) && preg_match('/^[0-9]{8}$/D',$code),'Chaque code doit contenir 8 chiffres.');
        $proof=self::addressProof($user,$email,$codes);
        $id=$user['id'];
        $now=time();
        // Une seule requête peut consommer la paire. Les échecs restent comptés hors transaction du portail.
        if ($this->query('DELETE FROM address_changes WHERE account=? AND digest=? AND expires>? AND remaining>0',
            [$id,$proof,$now])->rowCount()===1) return;
        $this->query('UPDATE address_changes SET remaining=remaining-1 WHERE account=? AND remaining>0',[$id]);
        throw new Problem(403,'Codes incorrects, expirés ou déjà utilisés. Après 5 essais, demandez de nouveaux codes.');
    }

    public function issue(array $user,bool $activation): string {
        $token=bin2hex(random_bytes(32));
        $this->query('INSERT OR REPLACE INTO links(account,rev,purpose,digest,expires) VALUES(?,?,?,?,?)',
            [$user['id'],$user['rev'],$activation?'activation':'recuperation',hash('sha256',$token),time()+($activation?86400:1800)]);
        return $token;
    }

    public function find(#[\SensitiveParameter] string $token): ?array {
        if (!preg_match('/\A[a-f0-9]{64}\z/',$token)) return null;
        return $this->query('SELECT account,rev,purpose FROM links WHERE digest=? AND expires>? AND failed=0',
            [hash('sha256',$token),time()])->fetch() ?: null;
    }

    public function forget(int $id): void {
        $this->query('DELETE FROM links WHERE account=?',[$id]);
    }

    public static function message(#[\SensitiveParameter] string $url,bool $activation,?string $locale=null): array {
        return MailTemplate::render(
            topic:$activation?'Invitation à rejoindre le portail':'Réinitialisation du mot de passe',
            section:null,
            title:$activation?'Bienvenue sur {name}':'Choisissez un nouveau mot de passe',
            copy:$activation
                ?'Un administrateur a créé votre compte. Choisissez votre mot de passe pour accéder au portail de votre résidence.'
                :'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte.',
            note:$activation?'Si vous n’attendiez pas cette invitation, contactez l’administrateur de votre résidence.'
                :'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message. Votre mot de passe reste inchangé.',
            hint:$activation?'Ce lien personnel est à usage unique et reste valable 24 heures. Ne le transférez pas.'
                :'Ce lien personnel est à usage unique et reste valable 30 minutes. Ne le transférez pas.',
            link:$url,action:$activation?'Activer mon compte':'Réinitialiser mon mot de passe',illustration:$activation?'invitation':'password',
            locale:$locale
        );
    }

    /** Remise après validation de la transaction, sans verrou de la base pendant le dialogue SMTP. */
    public function deliver(Store $s,array $cfg,string $email,#[\SensitiveParameter] string $token,bool $activation): bool {
        try {
            $link=$this->find($token);
            if (!$link) return false;
            $row=$s->one('SELECT id FROM accounts.users WHERE id=? AND rev=? AND email=? AND enabled=1',
                [$link['account'],$link['rev'],$email]);
            if (!$row) return false;
            $url=$cfg['portal'].'/?action=redeem#'.$link['purpose'].'='.$token;
            $configure=null;
            $ok=Smtp::configure($s,false,static function(callable $setup) use (&$configure) {$configure=$setup;});
            ensure($ok,'SMTP désactivé.');
            Smtp::loadMailer($cfg);
            $mailer=new \PHPMailer\PHPMailer\PHPMailer(true);
            $configure($mailer);
            $mailer->Timeout=8;
            $mailer->addAddress($email);
            Smtp::message($mailer,self::message($url,$activation,Language::forUser($s->root,(int)$row['id'])));
            if ($mailer->send()) return true;
        } catch (\Throwable) {
            // Une erreur du transport peut contenir le lien ou les identifiants SMTP.
        }
        $this->query('UPDATE links SET failed=1,digest=NULL WHERE digest=?',[hash('sha256',$token)]);
        return false;
    }
}
