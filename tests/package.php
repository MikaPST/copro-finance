<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
$project=dirname(__DIR__);
$root=$project.'/.tools/unpacked-'.bin2hex(random_bytes(6));
mkdir($root,0700,true);
$zip=new ZipArchive();
$appVersion=require $project.'/app/version.php';
$path=$project.'/dist/Copro-Finance-'.$appVersion.'.zip';
$templates=['app/Locales/installation.json','app/Locales/mail.json','app/Locales/settings.json',
    'app/Locales/shared.json','app/Locales/portal.json','app/Locales/errors.json',
    'app/Locales/technical.json','app/Locales/documents.json','app/Locales/system.json','app/Locales/exports.json',
    'app/Services/ExportLocale.php','app/Locales/mcp.json',
    'templates/import-annuel/exercice.json','templates/import-annuel/lot.schema.json',
    'templates/import-annuel/depenses.csv','templates/import-annuel/budget-vote.csv'];
if (hash_file('sha256',$path)!==substr(file_get_contents($path.'.sha256'),0,64)) throw new RuntimeException('SHA');
if ($zip->open($path,ZipArchive::CHECKCONS)!==true) throw new RuntimeException('ZIP');
for ($i=0;$i<$zip->numFiles;$i++) {
    $name=$zip->getNameIndex($i);
    if (preg_match('~(?:^/|\.\.|\\\\|:|^var/|^tests/|^\.tools/|^config/local|\.pdf$|\.log$|\.sqlite|\.bak$|\.key$)~i',$name)
        || (preg_match('~\.(?:json|csv)$~i',$name) && $name!=='app/update.json' && !in_array($name,$templates,true))) {
        throw new RuntimeException('Entrée interdite');
    }
    if (hash_file('sha256',$project.'/'.$name)!==hash('sha256',$zip->getFromIndex($i))) throw new RuntimeException('Différence');
}
$classic=[];
for ($i=0;$i<$zip->numFiles;$i++) $classic[]=$zip->getNameIndex($i);
if (!$zip->extractTo($root)) throw new RuntimeException('Extraction');
$zip->close();
$extra=['Dockerfile','.dockerignore','compose.yaml','compose.mariadb.yaml','compose.image.yaml',
    'docker/apache.conf','docker/copro-finance.ini','docker/launch.c','docker/prepare.php','docker/health.php','docker/smoke.php'];
if (array_intersect($classic,$extra) || array_diff(['app/update.lock','app/update.json','bin/update.php','app/Services/ReleaseInstaller.php',
    'app/ThirdParty/PHPMailer/Exception.php','app/ThirdParty/PHPMailer/SMTP.php','app/ThirdParty/PHPMailer/PHPMailer.php',
    'app/ThirdParty/PHPMailer/LICENSE.txt',
    'app/Services/Updates.php','app/Services/UpdateMail.php','app/Services/MailTemplate.php',
    'wordpress-integration/copro-finance-connect/includes/Updates.php'],$classic))
    throw new RuntimeException('Contenu du ZIP classique incorrect');
foreach ([...$templates,'docs/import-annuel.md','bin/annual-import.php','bin/import_annuel.py','app/Services/AnnualImport.php',
          'public/assets/meeting.css','public/assets/meeting.js',
          'public/assets/compare.css','public/assets/review.css','public/assets/pdf-signature.js',
          'public/assets/compare.js','public/assets/review-workspace.js','public/assets/section-art.js',
          'public/assets/assembly.js','public/assets/assembly.css',
          'public/assets/contacts.js','public/assets/contacts.css','app/Services/Contacts.php',
          'migrations/021.sql','migrations/mariadb/021.sql',
          'LICENSE','NOTICE.md','SECURITY.md','CONTRIBUTING.md','wordpress-integration/copro-finance-connect/LICENSE.txt',
          'app/Services/TaskReport.php','app/Services/ActionCarry.php','app/Services/ActionShare.php','app/Services/ActionSharePhotos.php','app/Services/ActionFiles.php',
          'app/Views/task-share.php','migrations/013.sql','migrations/mariadb/013.sql',
          'app/Services/ActionLabels.php','migrations/014.sql','migrations/mariadb/014.sql',
          'public/assets/analysis-insights.js','public/assets/task-files.js','public/assets/task-labels.js','public/assets/task-labels.css','public/assets/task-colors.js',
          'public/assets/task-dashboard.js','public/assets/task-dashboard.css','public/assets/task-share.js','public/assets/task-share.css',
          'public/assets/task-carry.js','public/assets/task-carry.css','public/assets/task-public.js','public/assets/task-card.js',
          'public/assets/receipt-image.js','public/assets/native-statement.js','public/assets/statement-review.js','public/assets/intake-period.js',
          'public/index.php','public/.htaccess','app/Http/Api.php','config/example.php','migrations/003.sql','migrations/004.sql',
          'app/Auth/Access.php','app/Auth/LocalAccounts.php','app/Auth/LocalAuth.php','app/Auth/WordPressDepartures.php',
          'app/Auth/SessionPolicy.php','app/Auth/OidcAuth.php','app/Auth/OidcFlow.php','app/Auth/OidcClient.php','app/Services/ConnectPlugin.php',
          'migrations/015.sql','migrations/mariadb/015.sql',
          'migrations/016.sql','migrations/mariadb/016.sql','public/assets/redaction-memory.js',
          'migrations/018.sql','migrations/mariadb/018.sql',
          'migrations/019.sql','migrations/mariadb/019.sql',
          'migrations/020.sql','migrations/mariadb/020.sql','app/Auth/CouncilDirectory.php','app/Services/ExerciseReopening.php',
          'migrations/017.sql','migrations/mariadb/017.sql','public/assets/review-draft.js','public/assets/review-list.js','app/Services/ReviewDraft.php',
          'app/Views/wordpress-repair.php','public/assets/wordpress-repair.css','public/assets/wordpress-repair.js',
          'app/Views/login.php','public/assets/login.css','public/assets/login.js','public/assets/accounts.js','public/assets/accounts.css','public/assets/local-profile.js','public/assets/theme.js',
          'public/assets/admin.css','public/assets/admin-page.js','public/assets/patrimoine.css',
          'public/assets/patrimoine.js','public/assets/patrimoine-forms.js',
          'public/assets/patrimoine-art.js','public/assets/patrimoine-model.js',
          'public/assets/contract-leads.js','public/assets/contract-review.js','public/assets/savings-comparison.js','public/assets/expense-proof.js',
          'README.md','docs/README.fr.md','docs/docker.md','docs/wiki/README.md','docs/wiki/demarrer.md','docs/wiki/import-et-publication.md','docs/wiki/questions.md',
          'docs/wiki/installer.md','docs/wiki/acces.md','docs/wiki/masques.md','docs/wiki/comptes.md','docs/wiki/coordination.md',
          'docs/wiki/assemblee.md','docs/wiki/publier.md','docs/wiki/assistants.md','docs/wiki/maintenance.md','docs/releases/'.$appVersion.'.md',
          'docs/captures/copro-finance.png',
          'docs/captures/portail/connect-fr.png','docs/captures/portail/connect-en.png',
          'docs/captures/portail/vue-ensemble-en.png','docs/captures/portail/mobile-en.png',
          'docs/captures/portail/actions-en.png','docs/captures/portail/depenses-en.png',
          'docs/captures/portail/documents-en.png','docs/captures/portail/comparatifs-en.png',
          'docs/captures/portail/budgets-en.png','docs/captures/portail/installation-en.png',
          'docs/captures/portail/budgets.png','docs/captures/portail/comparatifs.png','docs/captures/portail/revue.png',
          'docs/captures/portail/travaux.png','docs/captures/portail/mcp.png',
          'docs/captures/portail/vue-ensemble.png','docs/captures/portail/mobile.png',
          'bin/install.php','bin/wordpress.php','app/Auth/WordPressRecovery.php','app/Http/Installer.php','app/Repositories/MariaDb.php','app/Services/MariaSnapshot.php',
          'migrations/mariadb/001.sql','migrations/mariadb/012.sql','app/Views/brand.php','app/Views/landscape.php',
          'app/Views/install.php','app/Services/Branding.php','public/assets/branding.css','public/assets/install.css',
          'app/Services/WebAssets.php','app/Services/I18n.php','app/Services/Language.php',
          'public/assets/i18n-runtime.js','public/assets/i18n.js','public/assets/language-settings.js','public/assets/language-settings.css',
          'public/assets/install.js','public/assets/branding.js',
          'public/assets/fonts/LICENSE-inter.txt','public/assets/brand/copro.png','app/Services/Dashboard.php',
          'public/assets/dashboard.js','public/assets/dashboard-model.js','public/assets/dashboard-tables.js','public/assets/dashboard-visuals.js',
          'public/assets/finance.css','public/assets/finance-ui.js','public/assets/budget.js','public/assets/expenses.js','public/assets/expense-form.js',
          'public/assets/documents.css','public/assets/documents.js','public/assets/history.css','public/assets/history.js',
          'app/Services/DocumentIntake.php','app/Services/DocumentLibrary.php','app/version.php','public/assets/document-intake.js','public/assets/document-intake.css','public/assets/import-guide.js',
          'app/Services/DocumentDecisions.php','public/assets/document-checks.js',
          'public/assets/document-recap.js','public/assets/document-reader.js','public/assets/document-analysis.js',
          'public/assets/pdf-viewer.js','public/assets/pdf-redaction.js','public/assets/pdf-mask-hints.js','public/assets/pdf-mask-editor.js','public/assets/collective-pdf.js','public/assets/collective-review.js','app/Services/CollectiveCopy.php',
          'public/assets/syndic-tables.js','public/assets/syndic-review.js','public/assets/syndic-annex.js',
          'public/assets/recognition/openjpeg_nowasm_fallback.js','public/assets/recognition/LICENSE-openjpeg.txt',
    'public/assets/recognition/LICENSE-pdfjs-openjpeg.txt','public/assets/recognition/pdf.js','public/assets/recognition/pdf.worker.js',
          'public/assets/recognition/tesseract.esm.min.js','public/assets/recognition/worker.min.js',
          'public/assets/recognition/tesseract-core-lstm.wasm.js','public/assets/recognition/NOTICE.txt',
          'public/assets/exercise.css','public/assets/exercise.js','public/assets/reading.js','app/Services/ExerciseLifecycle.php','app/Services/ExerciseTransfer.php',
          'app/Services/Syndic.php','app/Services/Smtp.php','app/Services/TransferSelection.php','app/Views/syndic.php','public/assets/syndic.css',
          'migrations/005.sql','migrations/006.sql','migrations/007.sql','migrations/008.sql','migrations/009.sql','migrations/010.sql','migrations/011.sql','migrations/012.sql','public/assets/admin-settings.js',
          'app/Services/McpAccess.php','app/Services/McpReadTools.php','app/Http/McpServer.php','public/assets/mcp-read.js',
          'app/Services/McpTools.php','app/Services/McpDocuments.php','app/Services/McpDrafts.php','app/Services/McpEntries.php','app/Services/McpWorks.php','app/Services/McpActionImport.php','app/Services/McpChecks.php',
          'app/Services/Mcp.php','app/Services/McpClient.php','app/Services/McpDestinations.php','public/assets/mcp-admin.js','public/assets/mcp.css',
          'app/Services/DocumentModels.php','app/Services/ExerciseReport.php','public/assets/document-models.js',
          'app/Services/Modules.php','public/assets/actions.js','public/assets/actions.css','public/assets/archive-password.js','public/assets/import-indicators.js',
          'public/assets/syndic.js','public/assets/exchanges.js','public/assets/exchange-ui.js'] as $name) {
    if (!is_file($root.'/'.$name)) throw new RuntimeException('Entrée obligatoire absente');
}
foreach (['app/Auth/StrictWordPress.php','wordpress-integration/origine-finance.php'] as $retired) {
    if (file_exists($root.'/'.$retired)) throw new RuntimeException('Module retiré dans la distribution');
}
if (hash_file('sha256',$root.'/public/assets/recognition/fra.traineddata')!=='ced037562e8c80c13122dece28dd477d399af80911a28791a66a63ac1e3445ca') throw new RuntimeException('Modèle de français non conforme');
mkdir($root.'/storage',0700);
file_put_contents($root.'/config/local.php',"<?php return ['storage'=>__DIR__.'/../storage','auth_mode'=>'local'];");
// Le conteneur de construction possède aussi une configuration par défaut.
// La recette ne doit utiliser que la base vierge du déballage.
putenv('COPRO_FINANCE_CONFIG='.$root.'/config/local.php');
putenv('COPRO_FINANCE_DOCKER');
putenv('COPRO_FINANCE_STORAGE');
require $root.'/app/bootstrap.php';
$standalone=$project.'/dist/copro-finance-connect.zip';
if (hash_file('sha256',$standalone)!==substr(file_get_contents($standalone.'.sha256'),0,64)) throw new RuntimeException('SHA du connecteur');
foreach ([null,'https://MonSite.example.test/WordPress/'] as $site) {
    $file=$standalone;
    if ($site) {
        $file=$root.'/connect.zip';
        file_put_contents($file,CoproFinance\ConnectPlugin::archive($site,'https://finance.example.test'));
    }
    if ($zip->open($file,ZipArchive::CHECKCONS)!==true || $zip->numFiles!==count(CoproFinance\ConnectPlugin::FILES)+(int)(bool)$site)
        throw new RuntimeException('Archive du connecteur invalide');
    $header=$zip->getFromName('copro-finance-connect/copro-finance-connect.php');
    if (!preg_match('/^\s*\* Version: (\S+)\s*$/m',$header,$version) || $version[1] !== CoproFinance\ConnectPlugin::VERSION)
        throw new RuntimeException('Version du connecteur différente de celle annoncée par l’assistant');
    foreach (CoproFinance\ConnectPlugin::FILES as $name) {
        if ($zip->getFromName('copro-finance-connect/'.$name)!==file_get_contents($root.'/'.CoproFinance\ConnectPlugin::DIR.$name))
            throw new RuntimeException('Source du connecteur différente');
    }
    if ($site && CoproFinance\decode($zip->getFromName('copro-finance-connect/preset.json'))!==
        ['version'=>1,'issuer'=>'https://monsite.example.test/WordPress','portal'=>'https://finance.example.test'])
        throw new RuntimeException('Préréglage incorrect ou donnée inattendue');
    $zip->close();
}
$s=new CoproFinance\Store(CoproFinance\configuration()['storage'],true);
$s->tx(fn()=>$s->schema());
$s->tx(fn()=>$s->schema());
if (array_column($s->all('SELECT version FROM schema_migrations ORDER BY version'),'version')!==
    array_map('basename',glob($root.'/migrations/[0-9][0-9][0-9].sql'))) throw new RuntimeException('Schéma');
$inbox=new CoproFinance\Portal($s,new CoproFinance\Identity(2,['copro_finance_syndic']));
if (CoproFinance\Syndic::inbox($inbox)!==[]) throw new RuntimeException('La boîte du syndic doit être vide');
$p=new CoproFinance\Portal($s,new CoproFinance\Identity(1,['administrator']));
$s->tx(fn()=>$p->create(['id'=>'2045-2046','title'=>'Test installation','start'=>'2045-07-01','end'=>'2046-06-30']));
$s->run("INSERT INTO mcp_settings VALUES(1,1,'test',1)");
$s->run("INSERT INTO mcp_previews VALUES(1,'jeton-fictif',?,1,'{}','[]')",[time()+60]);
$s->run("INSERT INTO mcp_destinations VALUES('test','Service fictif','https://mcp.exemple.invalid/mcp','secret-fictif',1)");
$s->run("INSERT INTO mcp_read_access VALUES(1,'fictif','empreinte-fictive',?)",[time()+60]);
$s->run("INSERT INTO mcp_read_scope VALUES(1,'2045-2046')");
$s->run("INSERT INTO exercise_reopen_access VALUES('2045-2046',2)");
$s->run("INSERT INTO mcp_grant_options VALUES(1,2,1,1,'{}')");
$s->run("INSERT INTO mcp_draft_requests VALUES('fictif',1,'2045-2046','requete','empreinte','pending','action','{}','fictif')");
$s->run("INSERT INTO action_shares VALUES('2045-2046','exemple','exemple',?,'{}')",[time()+60]);
$s->run("INSERT INTO oidc_accounts VALUES(10000000000001,'https://login.example.test','exemple',123,'administrator')");
$s->run("INSERT INTO oidc_sessions VALUES('exemple',10000000000001,?,'administrator','exemple')",[time()+60]);
$copy=CoproFinance\Backups::create($s);
if (!str_starts_with($copy['file'],'copro-finance-')) throw new RuntimeException('Préfixe de la sauvegarde');
$oldName='origine-'.substr($copy['file'],strlen('copro-finance-'));
if (!copy($s->root.'/backups/'.$copy['file'],$s->root.'/backups/'.$oldName)) throw new RuntimeException('Copie de test');
$oldRestore=CoproFinance\Backups::restore($s,$oldName);
if (!is_file($s->root.'/'.$oldRestore['directory'].'/finance.sqlite')) throw new RuntimeException('Ancienne sauvegarde');
$restored=CoproFinance\Backups::restore($s,$copy['file']);
$restoredStore=new CoproFinance\Store($s->root.'/'.$restored['directory']);
if ($restoredStore->all('SELECT * FROM oidc_sessions') || $restoredStore->all('SELECT * FROM oidc_accounts') ||
    count($s->all('SELECT * FROM oidc_sessions'))!==1) throw new RuntimeException('Sessions du connecteur restaurées');
if ($restoredStore->all('SELECT * FROM action_shares') || count($s->all('SELECT * FROM action_shares'))!==1)
    throw new RuntimeException('Lien public actif après restauration');
if ($restoredStore->all('SELECT * FROM mcp_settings') || $restoredStore->all('SELECT * FROM mcp_previews') ||
    $restoredStore->all('SELECT * FROM mcp_destinations') ||
    $restoredStore->all('SELECT * FROM mcp_read_access') || $restoredStore->all('SELECT * FROM mcp_read_scope') ||
    $restoredStore->all('SELECT * FROM exercise_reopen_access') ||
    $restoredStore->all('SELECT * FROM mcp_grant_options') || $restoredStore->all('SELECT * FROM mcp_draft_requests') ||
    count($s->all('SELECT * FROM mcp_previews'))!==1) throw new RuntimeException('Paramètres MCP inclus dans la sauvegarde');
$info=CoproFinance\ExerciseLifecycle::state($p,'2045-2046');
if (!$info['canDelete'] || $info['hasData']) throw new RuntimeException('État du brouillon');
CoproFinance\ExerciseLifecycle::delete($p,'2045-2046',['rev'=>1,'confirm'=>true]);
if ($p->years() || count(CoproFinance\ExerciseLifecycle::state($p,'')['deletions'])!==1) throw new RuntimeException('Audit absent');
echo "ZIP conforme, base neuve, schéma idempotent, création, sauvegarde, restauration et suppression auditée OK\n";
