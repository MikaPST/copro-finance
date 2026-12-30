<?php
declare(strict_types=1);
// Paquet par liste positive. Exclure les données, le simulateur, les configurations et les outils locaux.
if (PHP_SAPI!=='cli') exit(1);
$root=dirname(__DIR__);
$option=$argv[1]??null;
if ($argc>2 || !in_array($option,[null,'--manifest','--prepare-readme','--frozen-readme'],true)) {
    fwrite(STDERR,"Utilisation : php bin/package.php [--manifest | --prepare-readme | --frozen-readme]\n");
    exit(2);
}

// Préparer la commande publiée avant de figer les sources. Le script reste hors du ZIP.
const READMES=['README.md','docs/README.fr.md'];
function prepareInstallerHash(string $root, bool $frozen): void {
    $script=$root.'/bin/install-linux.sh';
    if (!is_file($script) || is_link($script)) throw new RuntimeException('Script Linux manquant ou lié.');
    $bytes=file_get_contents($script);
    if ($bytes===false || !str_starts_with($bytes,"#!/usr/bin/env bash\n") || str_contains($bytes,"\r")) {
        throw new RuntimeException('Conservez le script Linux en UTF-8 sans BOM avec des fins de ligne LF.');
    }
    $url='https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh';
    $pattern='~'.preg_quote($url,'~').' &&\r?\n  sha256_script=([a-f0-9]{64}) &&\r?$~m';
    $digest=hash('sha256',$bytes);
    // Contrôler les deux commandes avant la première écriture.
    $changes=[];
    foreach (READMES as $name) {
        $path=$root.'/'.$name;
        if (!is_file($path) || is_link($path) || is_link(dirname($path))) {
            throw new RuntimeException('Source manquante ou liée · '.$name);
        }
        $readme=file_get_contents($path);
        if ($readme===false || substr_count($readme,$url)!==1 || !preg_match($pattern,$readme,$match,PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException('Commande Linux absente, modifiée ou en double dans '.$name);
        }
        [$old,$offset]=$match[1];
        if ($digest===$old) continue;
        if ($frozen) throw new RuntimeException('Empreinte du script Linux à actualiser dans '.$name.' avant publication.');
        $changes[$name]=[$readme,substr_replace($readme,$digest,$offset,64)];
    }
    foreach ($changes as $name=>[$original,$updated]) {
        replaceReadme($root.'/'.$name,$original,$updated);
        echo "$name · empreinte SHA-256 du script Linux actualisée.\n";
    }
}

function replaceReadme(string $path,string $readme,string $updated): void {
    $tmp=$path.'.'.bin2hex(random_bytes(8)).'.tmp';
    try {
        if (file_put_contents($tmp,$updated)!==strlen($updated) || !chmod($tmp,fileperms($path)&0777)
            || file_get_contents($path)!==$readme || !rename($tmp,$path)) {
            throw new RuntimeException('Impossible d’actualiser le README. Vérifiez le fichier avant de relancer la préparation.');
        }
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
}

if ($option!=='--manifest') prepareInstallerHash($root,$option==='--frozen-readme');
if ($option==='--prepare-readme') exit(0);

require $root.'/app/bootstrap.php';
$dist=$root.'/dist';
$version=require $root.'/app/version.php';
$target=$dist.'/Copro-Finance-'.$version.'.zip';
$dockerOnly=['Dockerfile','.dockerignore','compose.yaml','compose.mariadb.yaml','compose.image.yaml',
    'docker/apache.conf','docker/copro-finance.ini','docker/launch.c','docker/prepare.php','docker/health.php','docker/smoke.php'];
$files=[...$dockerOnly,...READMES,'CHANGELOG.md','config/example.php',
    'docs/badges/version.svg','docs/badges/licence.svg','docs/badges/php.svg',
    'docs/badges/stockage.svg','docs/badges/docker.svg','docs/badges/wordpress.svg',
    'LICENSE','NOTICE.md','SECURITY.md','CONTRIBUTING.md',
    'app/Auth/SessionPolicy.php','app/Auth/OidcAuth.php','app/Auth/OidcClient.php','app/Auth/OidcFlow.php','app/Services/ConnectPlugin.php',
    'docs/docker.md',
    'docs/wiki/README.md','docs/wiki/README.fr.md',
    'docs/wiki/installation.md','docs/wiki/installer.md',
    'docs/wiki/languages.md','docs/wiki/langues.md',
    'docs/wiki/access.md','docs/wiki/acces.md',
    'docs/wiki/getting-started.md','docs/wiki/demarrer.md',
    'docs/wiki/documents.md','docs/wiki/import-et-publication.md',
    'docs/wiki/redaction.md','docs/wiki/masques.md',
    'docs/wiki/finances.md','docs/wiki/comptes.md',
    'docs/wiki/council.md','docs/wiki/coordination.md',
    'docs/wiki/meetings.md','docs/wiki/assemblee.md',
    'docs/wiki/publishing.md','docs/wiki/publier.md',
    'docs/wiki/ai-assistants.md','docs/wiki/assistants.md',
    'docs/wiki/maintenance.en.md','docs/wiki/maintenance.md',
    'docs/wiki/faq.md','docs/wiki/questions.md',
    'docs/releases/'.$version.'.md',
    'docs/captures/copro-finance.png',
    'docs/captures/portail/connect-fr.png','docs/captures/portail/connect-en.png',
    'docs/captures/portail/vue-ensemble-en.png','docs/captures/portail/mobile-en.png',
    'docs/captures/portail/actions-en.png','docs/captures/portail/depenses-en.png',
    'docs/captures/portail/documents-en.png','docs/captures/portail/comparatifs-en.png',
    'docs/captures/portail/budgets-en.png','docs/captures/portail/installation-en.png',
    'docs/captures/portail/budgets.png','docs/captures/portail/comparatifs.png','docs/captures/portail/revue.png',
    'docs/captures/portail/travaux.png','docs/captures/portail/mcp.png','docs/captures/portail/contacts.png',
    'docs/captures/portail/vue-ensemble.png','docs/captures/portail/depenses.png','docs/captures/portail/documents.png',
    'docs/captures/portail/actions.png','docs/captures/portail/mobile.png','docs/captures/portail/installation.png',
    'bin/update.php','app/update.lock','app/update.json','app/Services/Updates.php','app/Services/UpdateMail.php','app/Services/ReleaseInstaller.php',
    'bin/install.php','bin/wordpress.php','bin/owner.php','app/Auth/WordPressAuthority.php','app/Auth/WordPressRecovery.php','app/Http/Installer.php','app/Repositories/MariaDb.php','app/Services/MariaSnapshot.php',
    'app/Views/brand.php','app/Views/install.php','app/Views/landscape.php','app/Services/Branding.php','app/Services/Environment.php',
    'app/Services/WebAssets.php',
    'app/Services/I18n.php','app/Services/Language.php','public/assets/language-settings.css',
    'app/Locales/installation.json','app/Locales/mail.json','app/Locales/settings.json',
    'app/Locales/shared.json','app/Locales/portal.json','app/Locales/errors.json',
    'app/Services/ExportLocale.php','app/Locales/exports.json',
    'app/Locales/technical.json','app/Locales/documents.json',
    'app/Locales/system.json','app/Locales/mcp.json',
    'public/assets/branding.css','public/assets/install.css','public/assets/patrimoine.css','public/assets/meeting.css',
    'public/assets/compare.css','public/assets/review.css','public/assets/assembly.css',
    'public/assets/task-labels.css','public/assets/task-dashboard.css','public/assets/task-carry.css','public/assets/task-share.css',
    'app/Services/ActionFiles.php','app/Services/ActionCarry.php','app/Services/ActionLabels.php','app/Services/TaskReport.php','app/Services/ActionShare.php','app/Services/ActionSharePhotos.php','app/Views/task-share.php',
    'app/bootstrap.php','app/version.php','public/index.php','public/.htaccess','public/robots.txt','public/assets/style.css',
    'app/Auth/Identity.php','app/Domain/Fields.php','app/Domain/Finance.php','app/Domain/Records.php',
    'app/Auth/Access.php','app/Auth/LocalAccounts.php','app/Auth/LocalAuth.php','app/Auth/LocalLinks.php',
    'app/Views/wordpress-repair.php','public/assets/wordpress-repair.css',
    'app/Views/login.php','public/assets/login.css','public/assets/accounts.css','public/assets/admin.css',
    'app/Http/Api.php','app/Policies/Publication.php','app/Repositories/Store.php','app/Views/shell.php',
    'app/Services/AnnualImport.php','app/Services/Backups.php','app/Services/Collaboration.php','app/Services/Dashboard.php','app/Services/Exports.php',
    'app/Services/Imports.php','app/Services/LegacyCopy.php','app/Services/Migration.php','app/Services/Portal.php',
    'app/Services/Sheets.php','app/Services/Vault.php','app/Services/ExerciseLifecycle.php','app/Services/ExerciseTransfer.php',
    'app/Auth/CouncilDirectory.php','app/Auth/WordPressDepartures.php','app/Services/ExerciseReopening.php',
    'app/Services/Smtp.php','app/Services/MailTemplate.php','app/Services/TransferSelection.php','app/Services/Modules.php',
    'app/ThirdParty/PHPMailer/Exception.php','app/ThirdParty/PHPMailer/PHPMailer.php',
    'app/ThirdParty/PHPMailer/SMTP.php','app/ThirdParty/PHPMailer/LICENSE.txt',
    'app/Services/Mcp.php','app/Services/McpClient.php','app/Services/McpDestinations.php','app/Services/DocumentModels.php','app/Services/ExerciseReport.php',
    'app/Services/McpAccess.php','app/Services/McpReadTools.php','app/Http/McpServer.php',
    'app/Services/McpTools.php','app/Services/McpDocuments.php','app/Services/McpDrafts.php','app/Services/McpEntries.php','app/Services/McpWorks.php','app/Services/McpActionImport.php','app/Services/McpChecks.php','app/Services/DocumentDecisions.php',
    'app/Services/DocumentIntake.php','app/Services/DocumentLibrary.php','app/Services/CollectiveCopy.php','app/Services/ReviewDraft.php','public/assets/document-intake.css',
    'public/assets/noble/hashes-2.5.1/LICENSE.txt','public/assets/noble/hashes-2.5.1/sha2.js',
    'public/assets/noble/hashes-2.5.1/utils.js','public/assets/noble/hashes-2.5.1/_md.js',
    'public/assets/noble/hashes-2.5.1/_u64.js','public/assets/noble/hashes-2.5.1/hkdf.js','public/assets/noble/hashes-2.5.1/hmac.js',
    'public/assets/noble/ciphers-2.5.0/LICENSE.txt','public/assets/noble/ciphers-2.5.0/aes.js',
    'public/assets/noble/ciphers-2.5.0/_polyval.js','public/assets/noble/ciphers-2.5.0/utils.js',
    'public/assets/recognition/openjpeg_nowasm_fallback.js','public/assets/recognition/LICENSE-openjpeg.txt',
    'public/assets/recognition/LICENSE-pdfjs-openjpeg.txt','public/assets/recognition/pdf.js','public/assets/recognition/pdf.worker.js',
    'public/assets/recognition/tesseract.esm.min.js','public/assets/recognition/worker.min.js',
    'public/assets/recognition/tesseract-core-lstm.wasm.js','public/assets/recognition/fra.traineddata',
    'public/assets/recognition/NOTICE.txt','public/assets/recognition/LICENSE-core.txt',
    'public/assets/recognition/LICENSE-pdfjs.txt','public/assets/recognition/LICENSE-tesseract.txt',
    'public/assets/recognition/tesseract.min.js.LICENSE.txt','public/assets/recognition/worker.min.js.LICENSE.txt',
    'public/assets/documents.css','public/assets/actions.css','public/assets/history.css','public/assets/syndic.css','public/assets/finance.css','public/assets/exercise.css','public/assets/mcp.css',
    'app/Services/Syndic.php','app/Views/syndic.php','app/Services/Contacts.php','public/assets/contacts.css',
    'public/assets/brand/copro.png',
    'bin/finance.php','bin/copy-v3.php','bin/decrypt.php','bin/annual-import.php','bin/import_annuel.py',
    'templates/import-annuel/exercice.json','templates/import-annuel/lot.schema.json',
    'templates/import-annuel/depenses.csv','templates/import-annuel/budget-vote.csv',
    'docs/api.md','docs/exploitation.md','docs/installation.md',
    'docs/modele.md','docs/recette.md','docs/securite.md','docs/utilisation.md','docs/import-annuel.md','docs/stockage.md'];
foreach (['migrations/[0-9][0-9][0-9].sql','migrations/mariadb/[0-9][0-9][0-9].sql','public/assets/*.js','public/assets/fonts/*.woff2',
    'public/assets/fonts/LICENSE-*.txt'] as $pattern) {
    foreach (glob($root.'/'.$pattern) as $path) $files[]=str_replace('\\','/',substr($path,strlen($root)+1));
}
require_once $root.'/'.CoproFinance\ConnectPlugin::DIR.'includes/MailLayout.php';
foreach (array_keys(CoproFinance\Connect\Palette::THEMES) as $theme) {
    foreach (['smtp','maintenance','reminder','invitation','password'] as $kind) {
        $files[]='public/assets/brand/'.CoproFinance\Connect\MailLayout::artwork($kind,$theme);
    }
}
foreach (CoproFinance\ConnectPlugin::FILES as $name) $files[]=CoproFinance\ConnectPlugin::DIR.$name;
sort($files);
if ($option==='--manifest') {
    echo json_encode($files,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
    exit(0);
}
if (!is_dir($dist)) mkdir($dist,0700);
$zip=new ZipArchive();
if ($zip->open($target,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Archive indisponible');
foreach ($files as $rel) {
    $path=$root.'/'.$rel;
    if (!is_file($path) || is_link($path) || !str_starts_with(realpath($path),realpath($root).DIRECTORY_SEPARATOR)) throw new RuntimeException('Source inattendue');
    if (!in_array(pathinfo($rel,PATHINFO_EXTENSION),['png','woff2'],true)) {
        $text=file_get_contents($path);
        if ($rel==='public/assets/recognition/tesseract-core-lstm.wasm.js') {
            // Le binaire WebAssembly encodé en base64 contient des suites ressemblant à des clés.
            // Vérifier le fichier officiel complet de tesseract.js-core 7.0.0 et analyser son enveloppe JS.
            if (hash('sha256',$text)!=='eef5f8b2f8e20e150680b20adaec4a60babafee3adbe8a94583c81fee46e8680') {
                throw new RuntimeException('Moteur OCR modifié, vérifier la distribution avant intégration');
            }
            $text=preg_replace('~AGFzbQEAAAA[A-Za-z0-9+/=]+~','',$text);
        }
        if (preg_match('/-----BEGIN (?:[A-Z0-9 ]+ )?PRIVATE KEY-----|(?:AKIA|ASIA)[A-Z0-9]{16}|gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{40,}|ofr_[a-f0-9]{64}|sk-[A-Za-z0-9_-]{40}|TEST_(?:COPRO_FINANCE|ORIGINE)_ROOT|TEMOIN_PRIVE_SYNTHETIQUE|DB_PASSWORD\s*[,=]/',$text)) {
            throw new RuntimeException("Contrôle manuel requis dans $rel");
        }
    }
    if (!in_array($rel,$dockerOnly,true) && !$zip->addFile($path,$rel)) throw new RuntimeException('Erreur enregistrement');
}
if (!$zip->close()) throw new RuntimeException('Erreur ZIP');
$plugin=$dist.'/copro-finance-connect.zip';
if (file_put_contents($plugin,CoproFinance\ConnectPlugin::archive())===false) throw new RuntimeException('Erreur ZIP du connecteur');
foreach ([$target,$plugin] as $package) {
    $sum=hash_file('sha256',$package);
    $line=$sum.'  '.basename($package)."\n";
    if (file_put_contents($package.'.sha256',$line)!==strlen($line)) throw new RuntimeException('Erreur empreinte');
    echo $line;
}

// Activation locale uniquement. Les installations du portail ne transportent ni ce réglage ni le dépôt Git.
$local = $root.'/.tools/reprise-locale.json';
if (is_file($local)) {
    $job = json_decode(file_get_contents($local), true, 8, JSON_THROW_ON_ERROR);
    $python = $job['python'] ?? '';
    if (!is_string($python) || !is_file($python) || !is_file($root.'/reprise/archives.py')) {
        throw new RuntimeException('ZIP créés. Vérifiez la configuration de la sauvegarde de développement.');
    }
    $run = proc_open([$python, '-I', '-X', 'utf8', $root.'/reprise/archives.py', 'release'],
        [0=>STDIN, 1=>STDOUT, 2=>STDERR], $pipes, $root, null, ['bypass_shell'=>true]);
    if (!is_resource($run) || proc_close($run) !== 0) {
        throw new RuntimeException('ZIP créés. Sauvegarde de la livraison non confirmée. Relancez la commande de reprise release.');
    }
}
