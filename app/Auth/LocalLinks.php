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

    public function describe(array &$users): void {
        $names=$this->query('SELECT * FROM names')->fetchAll(PDO::FETCH_UNIQUE);
        $links=$this->query("SELECT account,rev,expires,failed FROM links WHERE purpose='activation'")->fetchAll(PDO::FETCH_UNIQUE);
        foreach ($users as &$user) {
            $id=$user['id'];
            $part=$names[$id]??null;
            $user['firstName']=$user['lastName']=$user['invitation']='';
            if ($part && $part['label']===hash('sha256',$user['name'])) {
                $user['firstName']=substr($user['name'],0,$part['boundary']);
                $user['lastName']=substr($user['name'],$part['boundary']+1);
            }
            if ($user['mustChange'] && isset($links[$id])) {
                $link=$links[$id];
                $user['invitation']=$link['expires']<=time() || $link['rev']!==$user['rev']
                    ?'expired':($link['failed']?'failed':'pending');
            }
        }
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
            $logo=false;
            if (method_exists($mailer,'addStringEmbeddedImage')) {
                $custom=Branding::favicon();
                $png=$custom===null ? file_get_contents(dirname(__DIR__,2).'/public/assets/brand/copro.png')
                    : base64_decode(substr($custom,strlen('data:image/png;base64,')),true);
                if ($png) $logo=(bool)$mailer->addStringEmbeddedImage($png,'copro-logo','logo.png','base64','image/png');
            }
            $brand=Branding::current();
            $message=MailTemplate::render(
                topic:$activation?'Invitation à rejoindre le portail':'Réinitialisation du mot de passe',
                section:$brand['residence'],
                title:$activation?'Bienvenue sur '.$brand['name']:'Choisissez un nouveau mot de passe',
                copy:$activation
                    ?'Un administrateur a créé votre compte. Choisissez votre mot de passe pour accéder au portail de votre résidence.'
                    :'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte.',
                note:$activation?'Si vous n’attendiez pas cette invitation, contactez l’administrateur de votre résidence.'
                    :'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message. Votre mot de passe reste inchangé.',
                hint:'Ce lien personnel est à usage unique et reste valable '.($activation?'24 heures.':'30 minutes.').' Ne le transférez pas.',
                link:$url,action:$activation?'Activer mon compte':'Réinitialiser mon mot de passe',embeddedLogo:$logo
            );
            Smtp::message($mailer,$message);
            if ($mailer->send()) return true;
        } catch (\Throwable) {
            // Une erreur du transport peut contenir le lien ou les identifiants SMTP.
        }
        $this->query('UPDATE links SET failed=1,digest=NULL WHERE digest=?',[hash('sha256',$token)]);
        return false;
    }
}
