<?php
declare(strict_types=1);
namespace CoproFinance;
use ZipArchive;

final class Backups {
    public const WEB_LIMIT=134217728;
    private const PASSPHRASE_MAGIC="OF5\n";

    private static function folder(string $root): string {
        if (!file_exists($root.'/backups')) mkdir($root.'/backups',0700);
        return Vault::child($root,'backups',true);
    }
    private static function verifyDatabase(string $path): \PDO {
        $db=new \PDO('sqlite:'.$path);
        $db->exec('PRAGMA trusted_schema=OFF');
        ensure($db->query('PRAGMA integrity_check')->fetchColumn()==='ok' && !$db->query('PRAGMA foreign_key_check')->fetch(),'Intégrité de la sauvegarde en défaut',500);
        return $db;
    }
    private static function verifyArchive(string $path,?string $destination=null,bool $web=false): array {
        $z=new ZipArchive();
        ensure($z->open($path,ZipArchive::RDONLY)===true,'Sauvegarde indisponible');
        if ($web) {
            $size=0;
            ensure($z->numFiles<=10000,'Sauvegarde trop volumineuse',413);
            for ($i=0;$i<$z->numFiles;$i++) {
                $entry=$z->statIndex($i);
                $size+=$entry['size'];
                ensure($size<=8*self::WEB_LIMIT,'Sauvegarde trop volumineuse après décompression',413);
            }
        }
        $manifest=decode($z->getFromName('manifest.json')?:'null');
        ensure(isset($manifest['finance.sqlite']) && count($manifest)+1===$z->numFiles,'Inventaire incomplet');
        foreach ($manifest as $name=>$sha) {
            ensure((bool)preg_match('~^(?:finance\.sqlite|vault/[a-f0-9]{32}|exercises/\d{4}-\d{4}/(?:analyse\.json|documents/[^/\\\\:\x00-\x1f]+\.pdf))$~iD',$name),'Chemin de restauration interdit');
            $input=$z->getStream($name);
            ensure((bool)$input,'Pièce absente');
            $hash=hash_init('sha256');
            if ($destination) {
                $dest=$destination.'/'.$name;
                if (!is_dir(dirname($dest))) mkdir(dirname($dest),0700,true);
                $out=fopen($dest,'xb');
                ensure($out && stream_copy_to_stream($input,$out)!==false,'Restauration impossible');
                fclose($out);
                hash_update_file($hash,$dest);
            } else hash_update_stream($hash,$input);
            fclose($input);
            ensure(hash_equals($sha,hash_final($hash)),'Empreinte de sauvegarde invalide');
        }
        $z->close();
        return $manifest;
    }
    public static function create(Store $s,?string $publicKey=null,?array $exercises=null,
        ?array $pdfs=null,#[\SensitiveParameter] ?string $passphrase=null,?Identity $actor=null,?\Closure $progress=null): array {
        if ($exercises!==null) {
            ensure(($publicKey!==null && $publicKey!=='') || $passphrase!==null,'Configurer la clé publique de sauvegarde');
            ensure(array_is_list($exercises) && $exercises!==[],'Choisir au moins un exercice');
            foreach ($exercises as $id) ensure(is_string($id) && preg_match('/^\d{4}-\d{4}$/D',$id)===1,'Exercice invalide');
            ensure($exercises===array_values(array_unique($exercises)),'Choisir des exercices distincts');
        }
        $folder=self::folder($s->root);
        $name='copro-finance-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        $base=$folder.'/'.$name;
        $tmp=$base.'.sqlite';
        $archive=$base.'.part';
        $sealed=$base.'.sealed.part';
        try {
            if ($s->isMaria()) MariaSnapshot::write($s,$tmp);
            else $s->db->exec('VACUUM INTO '.$s->db->quote($tmp));
            $db=self::verifyDatabase($tmp);
            if ($exercises!==null) self::selectExercises($db,$exercises,$pdfs);
            else {
                $db->exec('PRAGMA secure_delete=ON');
                $cleared=self::clearExternalAccess($db);
                if (self::hasSmtpTable($db)) {$db->exec('DELETE FROM smtp_settings');$cleared=true;}
                if ($cleared) $db->exec('VACUUM');
            }
            if ($progress) $progress('attachments');
            $sources=['finance.sqlite'=>$tmp];
            foreach ($db->query('SELECT id,sha256 FROM files') as $file) {
                $path=Vault::child(Vault::child($s->root,'vault',true),$file['id']);
                ensure(hash_file('sha256',$path)===$file['sha256'],'Pièce altérée');
                $sources['vault/'.$file['id']]=$path;
            }
            foreach ($db->query('SELECT id,fingerprint,initial FROM exercises WHERE fingerprint IS NOT NULL') as $row) {
                $year=$row['id'];
                $dir=Vault::child(Vault::child($s->root,'exercises',true),$year,true);
                $json=Vault::child($dir,'analyse.json');
                ensure(hash_file('sha256',$json)===$row['fingerprint'],'Source initiale modifiée');
                $sources["exercises/$year/analyse.json"]=$json;
                foreach (decode($row['initial'])['sources'] as $namePdf) {
                    $sources["exercises/$year/documents/$namePdf"]=Vault::child(Vault::child($dir,'documents',true),$namePdf);
                }
            }
            $db=null;
            $manifest=[];
            $z=new ZipArchive();
            ensure($z->open($archive,ZipArchive::CREATE|ZipArchive::EXCL)===true,'Création de sauvegarde impossible');
            foreach ($sources as $key=>$path) {
                $manifest[$key]=hash_file('sha256',$path);
                ensure($z->addFile($path,$key),'Ajout impossible');
            }
            $z->addFromString('manifest.json',encode($manifest));
            if ($progress) {
                $progress('compressing');
                if (method_exists($z,'registerProgressCallback')) {
                    $z->registerProgressCallback(0.05,static fn(float $ratio)=>$progress('compressing',(int)($ratio*100)));
                }
            }
            ensure($z->close(),'Écriture de la sauvegarde impossible');
            if ($progress) $progress('verifyingBackup');
            self::verifyArchive($archive,null,$passphrase!==null);
            if ($exercises!==null) {
                self::seal($archive,$publicKey??'',$sealed,$passphrase);
                if ($passphrase!==null) ensure(filesize($sealed)<=self::WEB_LIMIT,'Sauvegarde trop volumineuse. Sélectionnez moins d’exercices ou de PDF.',413);
                $file=$name.'.zip.sealed';
                ensure(rename($sealed,$folder.'/'.$file),'Finalisation impossible');
                if ($actor===null) $s->audit('',null,'export chiffré',$name);
                else foreach ($exercises as $id) $s->audit($id,$actor,'export chiffré',$name);
                return ['file'=>$file,'exercises'=>$exercises,'count'=>count($manifest),'sha256'=>hash_file('sha256',$folder.'/'.$file),'sealed'=>true];
            }
            ensure(rename($archive,$base.'.zip'),'Finalisation impossible');
            if ($publicKey) self::seal($base.'.zip',$publicKey);
            $s->audit('',null,'sauvegarde',$name);
            return ['file'=>$name.'.zip','count'=>count($manifest),'sha256'=>hash_file('sha256',$base.'.zip'),'sealed'=>(bool)$publicKey];
        } finally {
            $db=null;
            foreach ([$tmp,$archive,$sealed] as $temp) if (is_file($temp)) unlink($temp);
        }
    }

    public static function selectExercises(\PDO $db,array $exercises,?array $pdfs=null): void {
        $keys=implode(',',array_fill(0,count($exercises),'?'));
        $found=$db->prepare("SELECT count(*) FROM exercises WHERE id IN ($keys)");
        $found->execute($exercises);
        ensure((int)$found->fetchColumn()===count($exercises),'Un des exercices est indisponible',404);
        $found->closeCursor();
        $db->exec('PRAGMA foreign_keys=ON; PRAGMA secure_delete=ON');
        $db->beginTransaction();
        foreach (['fields','history','records','publications','events','audit','imports','notifications','files'] as $table) {
            $remove=$db->prepare("DELETE FROM $table WHERE exercise IS NULL OR exercise NOT IN ($keys)");
            $remove->execute($exercises);
        }
        $remove=$db->prepare("DELETE FROM exercises WHERE id NOT IN ($keys)");
        $remove->execute($exercises);
        $db->exec('DELETE FROM preferences');
        if (self::hasSmtpTable($db)) $db->exec('DELETE FROM smtp_settings');
        self::clearExternalAccess($db);
        if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='portal_modules'")->fetchColumn()) {
            $db->exec('DELETE FROM portal_modules');
        }
        foreach (['document_models','document_redactions','portal_session_policy','portal_contacts'] as $table) {
            if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='$table'")->fetchColumn()) {
                $db->exec("DELETE FROM $table");
            }
        }
        if ($pdfs!==null) {
            TransferSelection::filterPdfs($db,$pdfs);
            // Le catalogue web couvre les versions du coffre. Les doublons des sources initiales restent hors de cette sélection.
            $db->exec('UPDATE exercises SET fingerprint=NULL');
        }
        $db->commit();
        $db->exec('VACUUM');
    }

    private static function hasSmtpTable(\PDO $db): bool {
        return (bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='smtp_settings'")->fetchColumn();
    }

    private static function clearExternalAccess(\PDO $db): bool {
        // Les comptes sont exclus des sauvegardes applicatives, ainsi que leurs coordonnées et consentements.
        $contacts=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='portal_contacts'")->fetchColumn();
        if ($contacts) $db->exec('DELETE FROM portal_contacts WHERE account_id IS NOT NULL');
        $reopen=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='exercise_reopen_access'")->fetchColumn();
        if ($reopen) $db->exec('DELETE FROM exercise_reopen_access');
        $reviews=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='review_drafts'")->fetchColumn();
        if ($reviews) $db->exec('DELETE FROM review_drafts');
        $oidc=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='oidc_accounts'")->fetchColumn();
        if ($oidc) $db->exec('DELETE FROM oidc_sessions; DELETE FROM oidc_accounts');
        $shares=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='action_shares'")->fetchColumn();
        if ($shares) $db->exec('DELETE FROM action_shares');
        $access=$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='mcp_read_access'")->fetchColumn();
        if ($access) {
            if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='mcp_grant_options'")->fetchColumn()) {
                $db->exec('DELETE FROM mcp_draft_requests; DELETE FROM mcp_grant_options');
            }
            $db->exec('DELETE FROM mcp_read_scope; DELETE FROM mcp_read_access');
        }
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='mcp_settings'")->fetchColumn()) return $shares || $access || $oidc || $reviews || $reopen || $contacts;
        $db->exec('DELETE FROM mcp_previews; DELETE FROM mcp_settings');
        if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='mcp_destinations'")->fetchColumn()) {
            $db->exec('DELETE FROM mcp_destinations');
        }
        return true;
    }

    public static function extractTransfer(string $archive,#[\SensitiveParameter] string $pair,string $destination,bool $web=false): array {
        $plain=$destination.'/.transfer.zip';
        self::unseal($archive,$pair,$plain,$web);
        try {
            $manifest=self::verifyArchive($plain,$destination,$web);
            $db=self::verifyDatabase($destination.'/finance.sqlite');
            foreach ($db->query('SELECT id,sha256 FROM files') as $file) {
                ensure(($manifest['vault/'.$file['id']]??null)===$file['sha256'],'Pièce restaurée incohérente');
            }
            $db=null;
            return $manifest;
        } finally {unlink($plain);}
    }
    public static function restore(Store $s,string $name): array {
        ensure((bool)preg_match('/^(?:copro-finance|origine)-\d{8}-\d{6}-[a-f0-9]{8}\.zip$/D',$name),'Nom de sauvegarde incorrect');
        $source=Vault::child(self::folder($s->root),$name);
        self::verifyArchive($source);
        $folder='restore-'.identifier();
        $dest=$s->root.'/'.$folder;
        ensure(mkdir($dest,0700),'Dossier de restauration impossible');
        $manifest=self::verifyArchive($source,$dest);
        $db=self::verifyDatabase($dest.'/finance.sqlite');
        foreach ($db->query('SELECT id,sha256 FROM files') as $file) ensure(($manifest['vault/'.$file['id']]??null)===$file['sha256'],'Pièce restaurée incohérente');
        $s->audit('',null,'restauration isolée',$name);
        return ['directory'=>$folder,'verified'=>count($manifest)];
    }
    public static function purge(Store $s): array {
        $n=0;
        $dir=self::folder($s->root);
        foreach (scandir($dir) as $name) {
            if (!preg_match('/^(?:copro-finance|origine)-\d{8}-\d{6}-[a-f0-9]{8}\.zip(?:\.sealed)?$/D',$name)) continue;
            $file=Vault::child($dir,$name);
            if (filemtime($file)<time()-30*86400 && unlink($file)) ++$n;
        }
        return $s->tx(function() use ($s,$n) {
            $cut=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('-3 years')->format('c');
            $audit=$s->run('DELETE FROM audit WHERE changed<?',[$cut])->rowCount();
            $s->audit('',null,'purge',"audit=$audit fichiers=$n");
            return ['files'=>$n,'audit'=>$audit];
        });
    }
    // Clé publique seulement sur le serveur. Chiffrement par blocs authentifiés, sans transfert.
    private static function seal(string $archive,string $key,?string $output=null,#[\SensitiveParameter] ?string $passphrase=null): void {
        if ($passphrase===null) {
            $public=base64_decode($key,true);
            ensure(is_string($public) && strlen($public)===SODIUM_CRYPTO_BOX_PUBLICKEYBYTES,'Clé publique invalide');
            $secret=sodium_crypto_secretstream_xchacha20poly1305_keygen();
            $prefix="OF4\n".sodium_crypto_box_seal($secret,$public);
        } else {
            $salt=random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
            $secret=self::derive($passphrase,$salt);
            $prefix=self::PASSPHRASE_MAGIC.$salt;
        }
        [$state,$head]=sodium_crypto_secretstream_xchacha20poly1305_init_push($secret);
        $in=fopen($archive,'rb');
        $out=fopen($output??$archive.'.sealed','xb');
        ensure(is_resource($in) && is_resource($out),'Ouverture de la sauvegarde impossible');
        $header=$prefix.$head;
        sodium_memzero($secret);
        ensure(fwrite($out,$header)===strlen($header),'Écriture impossible');
        do {
            $block=fread($in,65536);
            ensure(is_string($block),'Lecture impossible');
            $final=feof($in);
            $cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$block,'',$final?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:0);
            ensure(fwrite($out,$cipher)===strlen($cipher),'Écriture impossible');
        } while (!$final);
        fclose($in);fclose($out);
    }
    private static function derive(#[\SensitiveParameter] string $password,string $salt): string {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,$password,$salt,
            2,64*1024*1024,SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }

    public static function credential(string $archive,#[\SensitiveParameter] mixed $input): string {
        $value=plain($input,1024);
        $magic=file_get_contents($archive,false,null,0,4);
        if ($magic===self::PASSPHRASE_MAGIC) return $value;
        ensure($magic==="OF4\n",'Format de sauvegarde inconnu. Choisissez un fichier .zip.sealed créé par le portail.');
        $key=base64_decode(trim($value),true);
        ensure(is_string($key) && strlen($key)===SODIUM_CRYPTO_BOX_KEYPAIRBYTES,'Clé de restauration invalide');
        return $key;
    }

    public static function unseal(string $source,#[\SensitiveParameter] string $pair,string $destination,bool $web=false): void {
        $directory=realpath(dirname($destination));
        ensure(!file_exists($destination) && !is_link($destination) && $directory!==false && is_file($source),
            'Destination ou sauvegarde invalide');
        $in=fopen($source,'rb');
        ensure(is_resource($in),'Sauvegarde illisible');
        $temp=null;
        try {
            $magic=fread($in,4);
            ensure($magic==="OF4\n" || $magic===self::PASSPHRASE_MAGIC,'Sauvegarde chiffrée invalide');
            $password=$magic===self::PASSPHRASE_MAGIC;
            $keyLength=$password?SODIUM_CRYPTO_PWHASH_SALTBYTES:
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES+SODIUM_CRYPTO_BOX_SEALBYTES;
            $sealedKey=fread($in,$keyLength);
            $headerLength=SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
            $header=fread($in,$headerLength);
            ensure(is_string($sealedKey) && strlen($sealedKey)===$keyLength &&
                is_string($header) && strlen($header)===$headerLength,'En-tête chiffré incomplet');
            $secret=$password?self::derive($pair,$sealedKey):sodium_crypto_box_seal_open($sealedKey,$pair);
            ensure(is_string($secret),'Clé privée incorrecte');
            try {
                $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,$secret);
            } finally {sodium_memzero($secret);}
            $temp=tempnam($directory,'.of-unseal-');
            ensure(is_string($temp) && realpath(dirname($temp))===$directory,'Dossier de sortie indisponible');
            $out=fopen($temp,'wb');
            ensure(is_resource($out),'Écriture impossible');
            try {
                self::decryptBlocks($in,$out,$state);
                ensure(fflush($out),'Écriture impossible');
            } finally {fclose($out);}
            self::verifyArchive($temp,null,$web);
            // Réserver le nom avant le renommage, y compris si une autre tentative s’est terminée pendant la vérification.
            $reservation=@fopen($destination,'xb');
            ensure(is_resource($reservation),'Destination indisponible');
            fclose($reservation);
            if (!@rename($temp,$destination)) {
                unlink($destination);
                throw new Problem(500,'Finalisation impossible');
            }
            $temp=null;
        } finally {
            fclose($in);
            if (is_string($temp)) unlink($temp);
        }
    }

    private static function decryptBlocks($in,$out,string $state): void {
        $size=65536+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
        do {
            $cipher=fread($in,$size);
            ensure(is_string($cipher) && $cipher!=='','Fichier de sauvegarde incomplet');
            $result=sodium_crypto_secretstream_xchacha20poly1305_pull($state,$cipher);
            ensure(is_array($result),'Impossible de déchiffrer la sauvegarde. Vérifiez le mot de passe, la clé ou le fichier.');
            [$block,$tag]=$result;
            ensure(fwrite($out,$block)===strlen($block),'Écriture impossible');
        } while ($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        ensure(fgetc($in)===false && feof($in),'Données inattendues');
    }
}
