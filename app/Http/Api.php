<?php
declare(strict_types=1);
namespace CoproFinance;

final class Api {
    private const MAX_PAYLOAD=131072;
    private const MAX_DOCUMENT_PAYLOAD=1048576;

    public function __construct(public Portal $portal,private array $cfg,private ?LocalAccounts $accounts=null,
        private ?OidcAuth $oidc=null,private mixed $updateGate=null) {}
    public function dispatch(string $action,?\Closure $updateProgress=null): mixed {
        $portal=$this->portal;
        $s=$portal->s;
        $u=$portal->user;
        ensure((Access::mode($this->cfg)==='local')===$u->local,'Mode de connexion incohérent',403);
        ensure((Access::mode($this->cfg)==='wordpress_oidc')===$u->oidc,'Mode de connexion incohérent',403);
        $syndicAction=in_array($action,['syndicInbox','syndicReply','syndicPdf'],true);
        $languageWrite=in_array($action,['userLanguage','siteLanguage'],true);
        $profile=in_array($action,['localProfile','localProfileName','localProfileEmail','localProfileConfirm','localProfilePassword'],true);
        ensure($profile || $languageWrite || in_array($action,['sessionActivity','contacts','updatesDiscover'],true) || $syndicAction===$u->syndic,'Accès refusé',403);
        $transferUpload=in_array($action,['transferPreview','transferImport'],true);
        if (in_array($action,['branding','brandingSave'],true)) $u->administrator();
        $smtpWrite=in_array($action,['smtpSave','smtpTest'],true);
        if ($transferUpload || $smtpWrite || in_array($action,['transferCatalog','transferExport','smtpSettings'],true)) $u->administrator();
        if ($transferUpload || $smtpWrite || in_array($action,['transferCatalog','transferExport'],true)) {
            ensure(extension_loaded('sodium'),'Le chiffrement Sodium est indisponible sur ce serveur',503);
        }
        $post=$transferUpload || $smtpWrite || in_array($action,['sessionActivity','contactSave','save','create','transition','deleteExercise','record','upload','preview','import','undo','restore','export','preferences','seen','metadata','syndicReply','syndicManage','transferExport'],true);
        $manageLocal=in_array($action,['localUsers','localUserCreate','localUserUpdate','localUserReset','localUserInvite'],true);
        if ($languageWrite) {
            if ($action==='siteLanguage') $u->administrator();
            $post=true;
        }
        if ($profile) {
            ensure($u->local && $this->accounts!==null,'Compte local requis.',403);
            $post=$action!=='localProfile';
        }
        $updates=in_array($action,['updates','updatesDiscover','updatesCheck','updatesMode','updatesMail','updatesInstall','updatesStep','updatesCancel'],true);
        if ($updates) {
            if ($action!=='updatesDiscover') $u->administrator();
            $post=$action!=='updates';
        }
        if (in_array($action,['reopenAccess','reopenAccessSave'],true)) {
            $u->administrator();
            $post=$action==='reopenAccessSave';
        }
        if (in_array($action,['wordpressAccess','wordpressPlugin','wordpressPluginStatus'],true)) {
            $u->administrator();
            ensure($u->oidc && $this->oidc!==null,'Gestion WordPress indisponible',403);
            $post=true;
        }
        if ($manageLocal) {
            $u->administrator();
            ensure($u->local && $this->accounts!==null,'Gestion locale indisponible',403);
            $post=$action!=='localUsers';
        }
        if (in_array($action,['sessionPolicySave','modulesSave','actionPurge','documentApproval','brandingSave','actionCarry','actionShare'],true)) {
            $u->administrator();
            $post=true;
        }
        if (in_array($action,['mcpSettings','mcpSave','mcpPreview','mcpApply','mcpDestinationSave','mcpDestinationTest',
            'mcpDecision'],true)) {
            $u->administrator();
            $post=$action!=='mcpSettings';
        }
        if (in_array($action,['mcpReadSettings','mcpReadIssue','mcpReadRevoke'],true)) {
            $u->editor();
            ensure(!Installer::dockerLan(),'L’accès MCP sur le réseau nécessite HTTPS.',403);
            $post=$action!=='mcpReadSettings';
        }
        if (in_array($action,['documentReview','documentModel','documentProbe','documentApply','documentVote','documentReconcile','documentFinding','documentTrash','documentRestore','documentRestrict','actionTrash','actionRestore','actionFiles','actionLabel'],true)) {
            $u->editor();
            $post=true;
        }
        ensure($_SERVER['REQUEST_METHOD']===($post?'POST':'GET'),'Méthode interdite',405);
        ensure(($_GET['v']??'1')==='1','Version inconnue',404);
        $year=$_GET['exercise']??'';
        ensure(is_string($year) && ($year==='' || preg_match('/^\d{4}-\d{4}$/D',$year)),'Exercice inconnu',404);
        if ($syndicAction || ($languageWrite && $u->syndic)) ensure($year==='','Exercice interdit sur cette route',400);
        $p=[];
        if ($post) {
            ensure(in_array($_SERVER['HTTP_SEC_FETCH_SITE']??'none',['same-origin','none'],true),'Origine de requête refusée',403);
            ensure(Access::verify($u,'finance-'.$year,$_SERVER['HTTP_X_FINANCE_NONCE']??null),'Session ou jeton expiré',403);
            $payloadLimit=match($action){'documentApply','documentReview'=>self::MAX_DOCUMENT_PAYLOAD,'brandingSave'=>800000,default=>self::MAX_PAYLOAD};
            $contentType=strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'',2)[0]));
            if ($transferUpload || in_array($action,['upload','preview','import','actionFiles'],true) || (in_array($action,['syndicReply','documentApply'],true) && $contentType==='multipart/form-data')) {
                ensure($contentType==='multipart/form-data','Dépôt multipart attendu',415);
                $limit=$transferUpload?self::transferLimit():Vault::MAX;
                ensure((int)($_SERVER['CONTENT_LENGTH']??0)<=($limit+$payloadLimit+131072),'Fichier trop lourd',413);
                $raw=$_POST['payload']??'{}';
                ensure(is_string($raw),'Objet attendu',400);
                $p=self::payload($raw,$payloadLimit);
            } else {
                ensure($contentType==='application/json','JSON attendu',415);
                $raw=file_get_contents('php://input',false,null,0,$payloadLimit+1);
                ensure(is_string($raw),'Lecture de la requête impossible',400);
                $p=self::payload($raw,$payloadLimit);
            }
        }
        if ($languageWrite) {
            ensure(!array_diff(array_keys($_GET),['action','v','exercise']),'Seule la langue peut être modifiée.');
            return Language::save($s,$u,$p,$action==='siteLanguage');
        }
        if ($profile) return (new LocalAuth($s,$this->accounts))->profile($u,$action,$p,$year);
        if ($action==='smtpTest') return Smtp::test($portal,$p,$this->cfg);
        if (in_array($action,['contacts','contactSave'],true)) {
            $contacts=new Contacts($portal,$u->oidc?new OidcClient($this->cfg['oidc'],$this->cfg['portal']):null,
                $this->cfg['oidc']['issuer']??'');
            return $post?$contacts->save($p):$contacts->listing();
        }
        if ($updates) {
            if (in_array($action,['updatesDiscover','updatesCheck'],true)) ensure($p===[],'Aucun paramètre attendu.');
            $data=match($action) {
                'updates'=>Updates::info($s),
                'updatesDiscover'=>Updates::discover($s),
                'updatesCheck'=>Updates::check($s),
                'updatesMode'=>Updates::mode($s,$u,$p),
                'updatesMail'=>Updates::mailSettings($s,$u,$p),
                'updatesInstall'=>Updates::request($s,$u,$p),
                'updatesStep'=>Updates::advance($s,$u,$p,$this->cfg['backup_public_key']??null,$this->updateGate,$updateProgress),
                'updatesCancel'=>Updates::cancel($s,$u,$p),
            };
            if ($action==='updatesStep' && $data['job']['status']==='installed' && is_resource($this->updateGate)) {
                // Rouvrir le portail avant d’attendre le serveur SMTP.
                flock($this->updateGate,LOCK_SH);
            }
            if (in_array($action,['updatesDiscover','updatesCheck','updatesStep'],true)) {
                Updates::notify($s,$this->cfg,$data);
            }
            if (!$u->admin) return ['ok'=>true];
            $data['mail']['ready']=UpdateMail::readiness($s,$this->cfg);
            return $data;
        }
        if ($action==='wordpressPluginStatus') {
            return ConnectPlugin::status($this->cfg['oidc']['issuer'],$this->oidc->connectVersion());
        }
        if ($action==='wordpressPlugin') {
            $blob=ConnectPlugin::archive($this->cfg['oidc']['issuer'],$this->cfg['portal']);
            ob_clean();
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="copro-finance-connect-'.ConnectPlugin::VERSION.'.zip"');
            echo $blob;
            exit;
        }
        if ($action==='wordpressAccess') {
            $result=$this->oidc->directory($this->cfg,$p);
            if (isset($result['applied'])) {
                $s->audit('', $u, 'wordpress.'.$result['applied'],isset($result['id'])?'wp:'.$result['id']:'');
                if ($result['applied']==='exclude' && isset($result['id'])) {
                    WordPressDepartures::refresh($s,new OidcClient($this->cfg['oidc'],$this->cfg['portal']),
                        $this->cfg['oidc']['issuer'],true,(int)$result['id']);
                }
            }
            return $result;
        }
        if ($manageLocal) return $this->accounts->manage($u,$action,$p);
        if ($action==='sessionActivity') return ['ok'=>true];
        if ($action==='sessionPolicySave') SessionPolicy::prepare($s);
        if ($action==='reopenAccessSave' && ($p['confirm']??null)===true && $s->isMaria()
            && !$s->hasTable('exercise_reopen_access')) $s->schema();
        if ($action==='mcpReadIssue' && $u->admin && ($p['confirm']??null)===true
            && $s->isMaria() && !$s->hasTable('mcp_grant_options')) {
            $s->schema();
        }
        if ($action==='branding') return Branding::current();
        if ($action==='brandingSave') return Branding::save($s,$u,$p);
        if ($action==='documentReview' && ($p['op']??'')==='save' && $s->isMaria() && !$s->hasTable('review_drafts')) {
            ensure($s->year($year)['state']!=='Archivé','Exercice archivé',403);
            $s->schema();
        }
        if (($p['confirm']??null)===true &&
            (($action==='actionLabel' && !$s->hasTable('action_labels')) ||
            ($action==='actionShare' && ($p['mode']??'')==='create' && !$s->hasTable('action_shares')))) {
            Modules::check($s,'action');
            if ($s->isMaria()) $s->schema();
            else $s->tx(fn()=>$s->schema());
        }
        if ($action==='transferExport') {
            [$years,$pdfs]=TransferSelection::checked($p['exercises']??null,$p['pdfs']??null);
            $password=plain($p['secret']??null,1024);
            unset($p['secret']);
            ensure(mb_strlen($password)>=12,'Choisissez un mot de passe de 12 caractères minimum.');
            try {$result=Backups::create($s,exercises:$years,pdfs:$pdfs,passphrase:$password,actor:$u);}
            finally {sodium_memzero($password);}
            $path=Vault::child(Vault::child($s->root,'backups',true),$result['file']);
            register_shutdown_function(static fn()=>unlink($path));
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="'.$result['file'].'"');
            header('Content-Length: '.filesize($path));
            ob_end_clean();
            readfile($path);
            exit;
        }
        if ($transferUpload) {
            $file=self::upload();
            ensure(filesize($file)<=self::transferLimit(),'Sauvegarde trop volumineuse',413);
            $secret=Backups::credential($file,$p['secret']??null);
            unset($p['secret']);
            try {
                if ($action==='transferPreview') {
                    $report=ExerciseTransfer::import($s,$file,$secret,actor:$u);
                    return $report+['token'=>Access::nonce($u,'transfer-'.$report['sha256'])];
                }
                $sha=plain($p['sha256']??null,64);
                $token=plain($p['token']??null,200);
                ensure(preg_match('/^[a-f0-9]{64}$/D',$sha)===1 && Access::verify($u,'transfer-'.$sha,$token) &&
                    ($p['confirm']??null)===true,'Recalculez puis confirmez l’aperçu.',409);
                $selection=TransferSelection::checked($p['exercises']??null,$p['pdfs']??null);
                return ExerciseTransfer::import($s,$file,$secret,$sha,$selection,$u);
            } finally {sodium_memzero($secret);}
        }
        if (in_array($action,['pdf','syndicPdf','syndicCouncilPdf'],true)) {
            $path=$s->tx(function() use ($action,$s,$year,$portal,$u) {
                if ($action!=='pdf') Modules::check($s,'syndic');
                if ($action==='syndicPdf') return Syndic::pdf($portal,$_GET['reference']??null);
                if ($action==='syndicCouncilPdf') return Syndic::receivedPdf($portal,$year,$_GET['reference']??null);
                $id=plain($_GET['file']??null,255);
                $version=isset($_GET['version'])?plain($_GET['version'],64):null;
                return Vault::resolve($s,$year,$portal->view($year),$id,$version,$u->edit);
            },false);
            header('Content-Type: application/pdf');
            header('Content-Disposition: '.(isset($_GET['download'])?'attachment':'inline').'; filename="document.pdf"');
            header('Content-Length: '.filesize($path));
            ob_end_clean();
            readfile($path);
            exit;
        }
        if ($action==='export') {
            [$ext,$body]=$s->tx(fn()=>Exports::generate($portal,$year,plain($p['format']??null)));
            header('Content-Type: '.(['pdf'=>'application/pdf','csv'=>'text/csv; charset=utf-8','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','zip'=>'application/zip','json'=>'application/json'][$ext]));
            $prefix=Branding::filename().'-';
            if (in_array($p['format'],['annual','annualPublic'],true)) {
                $names=match(I18n::code()) {
                    'en'=>['internal-report','published-report'],
                    'it'=>['rendiconto-interno','rendiconto-pubblicato'],
                    'es'=>['informe-interno','informe-publicado'],
                    'de'=>['interner-bericht','veroeffentlichter-bericht'],
                    'pt'=>['relatorio-interno','relatorio-publicado'],
                    default=>['bilan-interne','bilan-publie']
                };
                $prefix=$names[$u->edit && $p['format']==='annual'?0:1].'-';
            }
            header('Content-Disposition: attachment; filename="'.$prefix.$year.'.'.$ext.'"');
            ob_end_clean();
            echo $body;
            exit;
        }
        if ($action==='deleteExercise') return ExerciseLifecycle::delete($portal,$year,$p);
        if ($action==='mcpPreview') return Mcp::preview($portal,$this->cfg,$p);
        if ($action==='mcpDestinationTest') return Mcp::testDestination($portal,$this->cfg,$p);
        return $s->tx(function() use ($action,$portal,$s,$u,$year,$p) {
            if (in_array($action,['syndicReply','syndicList','syndicManage'],true)) Modules::check($s,'syndic');
            switch ($action) {
                case 'actionCarry': return ActionCarry::apply($portal,$year,$p);
                case 'actionLabel': return ActionLabels::manage($portal,$year,$p);
                case 'actionShare': return ActionShare::manage($portal,$year,$p);
                case 'sessionPolicySave': return SessionPolicy::save($portal,$p);
                case 'modulesSave': return Modules::save($portal,$p);
                case 'documentModel': return DocumentModels::manage($portal,$year,$p);
                case 'transferCatalog': return ['exercises'=>TransferSelection::describe($s->db),'maxBytes'=>self::transferLimit()];
                case 'smtpSettings': return Smtp::settings($s);
                case 'smtpSave': return Smtp::save($portal,$p);
                case 'mcpSettings': return Mcp::settings($portal,$this->cfg);
                case 'mcpReadSettings': return McpAccess::settings($portal,$this->cfg);
                case 'mcpReadIssue': return McpAccess::issue($portal,$this->cfg,$p);
                case 'mcpReadRevoke': return McpAccess::revoke($portal,$this->cfg,$p);
                case 'mcpDecision': return McpDrafts::decide($portal,$this->cfg,$p);
                case 'mcpSave': return Mcp::save($portal,$this->cfg,$p);
                case 'mcpApply': return Mcp::apply($portal,$this->cfg,$p);
                case 'mcpDestinationSave': return McpDestinations::save($portal,$this->cfg,$p);
                case 'syndicInbox':
                    $enabled=Modules::settings($s)['enabled']['syndic'];
                    return ['user'=>['id'=>$u->id,'name'=>$u->name,'role'=>$u->roleLabel,'syndic'=>true],
                        'language'=>Language::settings($s,$u),
                        'nonce'=>Access::nonce($u,'finance-')]+Access::links($u)+
                        ['rows'=>$enabled?Syndic::inbox($portal):[]]+($enabled?[]:['disabled'=>true]);
                case 'syndicReply': return Syndic::reply($portal,$p,self::pdfUploads());
                case 'syndicList': return ['rows'=>Syndic::forExercise($portal,$year)];
                case 'syndicManage': return Syndic::manage($portal,$year,$p);
                case 'state':
                    $language=Language::settings($s,$u);
                    $years=$portal->years();
                    $id=$year?:Finance::activePeriod($years,(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Paris')))->format('Y-m-d'));
                    $modules=Modules::settings($s);
                    $policy=$u->admin?SessionPolicy::settings($s)+['renewable'=>!$u->oidc || ($this->oidc?->renewable()??false)]:null;
                    $connect=$u->admin && $u->oidc && $this->oidc!==null
                        ? ['wordpressConnect'=>ConnectPlugin::status($this->cfg['oidc']['issuer'],$this->oidc->connectVersion())] : [];
                    // Un retrait change la vue des lecteurs même si la publication n'a pas changé de révision.
                    $restricted=$u->edit||!$id?[]:DocumentLibrary::restricted($s,$id);
                    $models=$u->edit?['documentModels'=>DocumentModels::list($portal)]:[];
                    $share=$id && $u->edit && $modules['enabled']['action']?ActionShare::indicator($s,$id,$u->admin):[];
                    $canReopen=$id && $u->edit && (array_column($years,'state','id')[$id]??null)==='Publié'
                        && ExerciseReopening::allowed($s,$id,$u);
                    $stamp=hash('sha256',encode([$years,$id,$u->id,$u->edit,$u->admin,$u->name,$modules['rev'],$policy,$connect,$restricted,$models,$share,$canReopen,
                        $language,Access::mode($this->cfg),Access::nonce($u,'stamp')]));
                    $syndicCount=$u->edit&&$modules['enabled']['syndic']?['syndicPending'=>(int)$s->one(
                        "SELECT count(*) n FROM syndic_exchanges x JOIN exercises e ON e.id=x.exercise
                         WHERE x.exercise=? AND e.state<>'Archivé' AND x.status='answered'",[$id])['n']]:[];
                    if (($_GET['stamp']??'')===$stamp) return ['unchanged'=>true,'nonce'=>Access::nonce($u,'finance-'.$id)]+$syndicCount;
                    $view=$id?$portal->view($id):null;
                    if ($view) {
                        $view['totals']=Finance::totals($view);
                        unset($view['financialSummary']);
                    }
                    if ($view && $u->edit) $view+=ExerciseLifecycle::publicationStatus($portal,$view);
                    if ($view && $u->edit && $modules['enabled']['action']) $view['actionLabels']=ActionLabels::catalog($s,$id);
                    if ($view && $u->edit && $view['exercise']['state']!=='Archivé') {
                        $view['library']=DocumentLibrary::state($portal,$view);
                        if ($modules['enabled']['action']) $view['actionTrash']=Records::actionTrash($s,$id);
                        $view+=$share;
                    }
                    if ($view) $view=Modules::visible($view,$modules);
                    return ['stamp'=>$stamp,'language'=>$language,'years'=>$years,'view'=>$view,'modules'=>$modules,'schema'=>Records::schema(),'chartKeys'=>Dashboard::chartKeys($portal,$years),
                        'user'=>['id'=>$u->id,'name'=>$u->name,'role'=>$u->roleLabel,'edit'=>$u->edit,'admin'=>$u->admin]
                            +($canReopen?['canReopen'=>true]:[])
                            +(!Installer::dockerLan() && McpAccess::delegated($portal)?['mcpDelegated'=>true]:[]),
                        'nonce'=>Access::nonce($u,'finance-'.$id)]+Access::links($u)
                        +$models+$syndicCount+$connect+($u->admin?['sessionPolicy'=>$policy,'lifecycle'=>ExerciseLifecycle::state($portal,$id)]:[]);
                case 'read': return (object)$portal->view($year)['fields'];
                case 'documentCatalog':
                    $u->editor();
                    $catalog=$s->all("SELECT r.id,f.id AS file,json_extract(r.data,'$.title') AS title,
                        json_extract(r.data,'$.category') AS category,json_extract(r.data,'$.originalPages') AS originalPages,
                        json_extract(r.data,'$.originalCount') AS originalCount FROM records r JOIN files f
                        ON f.exercise=r.exercise AND f.document=r.id AND f.id=json_extract(r.data,'$.file')
                        WHERE r.exercise=? AND r.kind='document' AND r.deleted=0
                        AND NOT EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)
                        ORDER BY title COLLATE NOCASE",[$year]);
                    foreach ($catalog as $i=>$entry) {
                        if ($entry['originalPages']===null) unset($catalog[$i]['originalPages'],$catalog[$i]['originalCount']);
                        else $catalog[$i]['originalPages']=decode($entry['originalPages']);
                    }
                    return ['documents'=>$catalog];
                case 'dashboard': return Modules::visible(Dashboard::forYear($portal,$year),Modules::settings($s));
                case 'save': return Fields::save($s,$u,$year,$p);
                case 'history': return Collaboration::history($portal,$year,plain($_GET['mode']??'events'),(int)($_GET['page']??1),plain($_GET['group']??'',80,false));
                case 'restore': return Collaboration::restore($portal,$year,$p);
                case 'preferences': case 'seen': case 'notifications': return Collaboration::notices($portal,$year,$action,$p);
                case 'record': return Records::save($portal,$year,$p);
                case 'actionFiles':
                    ensure(array_keys($_FILES)===['files'],'Déposez les pièces de l’action au format PDF.');
                    return ActionFiles::save($portal,$year,$p,array_column(self::pdfUploads(),'path'));
                case 'actionTrash': case 'actionRestore': return Records::moveAction($portal,$year,$p,$action==='actionRestore');
                case 'actionPurge': return Records::purgeActions($portal,$year,$p);
                case 'preview': case 'import': return Imports::prepare($portal,$year,self::upload(),$p,$action==='import');
                case 'undo': return Imports::undo($portal,$year,plain($p['batch']??null));
                case 'technical':
                    $u->administrator();
                    $smtp=Smtp::settings($s);
                    return ['backup'=>$s->one("SELECT changed FROM audit WHERE action='sauvegarde' AND result='OK' ORDER BY id DESC LIMIT 1")['changed']??null,
                        'imports'=>$s->all('SELECT batch FROM imports WHERE exercise=? AND active=1',[$year]),
                        'release'=>require dirname(__DIR__).'/version.php','php'=>PHP_VERSION,'driver'=>$s->isMaria()?'MariaDB':'SQLite',
                        'databaseVersion'=>$s->version(),'sqlite'=>$s->isMaria()?null:$s->version(),
                        'schema'=>$s->all('SELECT version FROM schema_migrations'),'mail'=>$smtp['rev']>0?$smtp['enabled']:(bool)$this->cfg['mail']];
                case 'documentProbe': return DocumentIntake::probe($portal,$year,$p);
                case 'documentReview': return ReviewDraft::manage($portal,$year,$p);
                case 'documentVote': return DocumentIntake::confirmVote($portal,$year,$p);
                case 'documentReconcile': return DocumentDecisions::apply($portal,$year,$p);
                case 'documentApproval': return DocumentIntake::confirmApproval($portal,$year,$p);
                case 'documentFinding': return DocumentIntake::finding($portal,$year,$p);
                case 'documentTrash': case 'documentRestore': return DocumentLibrary::move($portal,$year,$p,$action==='documentRestore');
                case 'documentRestrict': return DocumentLibrary::restrict($portal,$year,$p);
                case 'documentApply':
                    if (in_array($p['type']??null,['contract','quote'],true)) Modules::checkRecord($s,$p['type'],null);
                    return DocumentIntake::apply($portal,$year,$p,isset($_FILES['file'])?self::upload():null);
                case 'upload':
                    $u->editor();
                    ensure(($p['kind']??'')==='document','Document attendu');
                    return Records::save($portal,$year,$p,self::upload());
                case 'create': return $portal->create($p);
                case 'metadata': return $portal->metadata($year,$p);
                case 'compare':
                    Modules::check($s,'compare');
                    $list=[];
                    foreach ($portal->years() as $item) {
                        $v=$portal->view($item['id']);
                        $list[]=['exercise'=>$item,'totals'=>Finance::totals($v)];
                    }
                    return $list;
                case 'transition': return $portal->transition($year,$p);
                case 'reopenAccess': return ExerciseReopening::settings($portal,$year,$this->cfg);
                case 'reopenAccessSave': return ExerciseReopening::save($portal,$year,$this->cfg,$p);
                case 'projection':
                    $u->administrator();
                    return Modules::visible(Publication::snapshot($portal->view($year)),Modules::settings($s));
                default: throw new Problem(404,'Action inconnue');
            }
        },$post);
    }

    private static function payload(string $raw,int $limit=self::MAX_PAYLOAD): array {
        ensure(strlen($raw)<=$limit,'Requête trop volumineuse',413);
        $p=decode($raw);
        ensure(is_array($p) && str_starts_with(ltrim($raw),'{'),'Objet attendu',400);
        return $p;
    }

    private static function upload(): string {
        $file=$_FILES['file']??[];
        ensure(!in_array($file['error']??null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true),
            'Le fichier dépasse la limite de dépôt du serveur. Aucun document enregistré. Vérifiez la taille autorisée par l’hébergement.',413);
        ensure(($file['error']??1)===UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']),'Dépôt invalide, vérifier la taille');
        return $file['tmp_name'];
    }

    private static function transferLimit(): int {
        $upload=ini_parse_quantity((string)ini_get('upload_max_filesize'));
        $post=ini_parse_quantity((string)ini_get('post_max_size'));
        return min(Backups::WEB_LIMIT,$upload>0?$upload:PHP_INT_MAX,
            $post>0?max(0,$post-262144):PHP_INT_MAX);
    }

    private static function pdfUploads(): array {
        $files=$_FILES['files']??null;
        if ($files===null) return [];
        $names=$files['name']??null;
        ensure(is_array($names) && array_is_list($names) && count($names)<=5,'Jusqu’à 5 PDF par envoi.');
        $result=[];
        $size=0;
        foreach ($names as $i=>$name) {
            $path=$files['tmp_name'][$i]??null;
            ensure(!in_array($files['error'][$i]??null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true),
                'Une pièce dépasse la limite de dépôt du serveur. Aucun fichier enregistré.',413);
            ensure(($files['error'][$i]??1)===UPLOAD_ERR_OK && is_string($name) && is_string($path) && is_uploaded_file($path),
                'Dépôt PDF invalide, vérifier la taille');
            $size+=filesize($path);
            ensure($size<=Vault::MAX,'Les PDF sont limités à 20 Mio au total',413);
            $result[]=['title'=>$name,'path'=>$path];
        }
        return $result;
    }
}
