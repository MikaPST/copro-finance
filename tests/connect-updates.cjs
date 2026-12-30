const fs = require('node:fs')
const path = require('node:path')
const os = require('node:os')
const assert = require('node:assert/strict')
const { spawnSync } = require('node:child_process')
const source = path.resolve(process.env.TEST_WP_ROOT || '')
assert(process.env.TEST_WP_ROOT && !fs.existsSync(path.join(source, 'wp-config.php')) &&
  fs.existsSync(path.join(source, 'wp-content/plugins/sqlite-database-integration/db.copy')), 'Distribution WordPress vierge requise')
const testHome = fs.realpathSync(os.tmpdir())
const scratch = fs.mkdtempSync(path.join(testHome, 'connect-update-'))
const wp = path.join(scratch, 'wordpress')
const php = process.env.TEST_PHP || path.resolve('.tools/php/php.exe')
const args = process.env.TEST_PHP ? [] : ['-n', '-d', 'zend.exception_ignore_args=1', '-d', 'extension_dir=' + path.resolve('.tools/php/ext'),
  ...['pdo_sqlite', 'sqlite3', 'mysqli', 'zip', 'curl', 'mbstring', 'openssl'].flatMap(x => ['-d', 'extension=' + x])]
function run(code, uri = '/') {
  const prefix = String.raw`$_SERVER['HTTPS']='on'; $_SERVER['HTTP_HOST']='wordpress.example.test'; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['REQUEST_URI']=getenv('TEST_URI');`
  const result = spawnSync(php, [...args, '-d','disable_functions=mail','-r', prefix + code], {
    cwd: wp, env: { ...process.env, TEST_URI: uri }, encoding: 'utf8', windowsHide: true,
  })
  assert.equal(result.status, 0, (result.stderr + '\n' + result.stdout).slice(-1800))
  return result.stdout
}
try {
  fs.cpSync(source, wp, { recursive: true, filter: file => {
    assert(!fs.lstatSync(file).isSymbolicLink(), 'Lien inattendu dans la distribution vierge')
    return true
  } })
  fs.copyFileSync(path.join(wp, 'wp-content/plugins/sqlite-database-integration/db.copy'), path.join(wp, 'wp-content/db.php'))
  fs.cpSync(path.resolve('wordpress-integration/copro-finance-connect'), path.join(wp, 'wp-content/plugins/copro-finance-connect'), { recursive: true })
  const config = path.join(wp, 'wp-config.php')
  const template = String.raw`<?php
    define('DB_NAME','wordpress');define('DB_USER','test');define('DB_PASSWORD','');define('DB_HOST','localhost');
    define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');define('WP_HTTP_BLOCK_EXTERNAL',true);define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);
    if(!defined('CF_MAIL_TEST')){function wp_mail(...$args){return true;}}
    $table_prefix='wp_'; require_once __DIR__.'/wp-settings.php';`
  fs.writeFileSync(config, template, { flag: 'wx' })
  const installed = run(String.raw`
    define('WP_INSTALLING',true); require 'wp-load.php'; require_once 'wp-admin/includes/upgrade.php';
    $result=wp_install('Test','tests-admin','admin@example.test',false,'','Uniquement-test-fictif_2026');
    if(empty($result['user_id']))exit(2);
    echo 'installe';`)
  assert.match(installed,/installe/)
  const activated=run(String.raw`
    require 'wp-load.php';require_once 'wp-admin/includes/plugin.php';wp_set_current_user(1);
    $p='copro-finance-connect/copro-finance-connect.php';
    $r=activate_plugin($p);
    if(is_wp_error($r))exit(2);
    update_option('copro_finance_connect_v1',['test'=>'preserve']);
    echo 'actif';`)
  assert.match(activated,/actif/)
  const mailResult=run(String.raw`
    define('CF_MAIL_TEST',true);
    require 'wp-load.php';
    foreach(['Exception','PHPMailer','SMTP'] as $name) require_once ABSPATH.WPINC.'/PHPMailer/'.$name.'.php';
    $phpmailer=new class(true) extends \PHPMailer\PHPMailer\PHPMailer {
        public array $mails=[];
        public function send(): bool {
            if (!$this->preSend()) return false;
            $this->mails[]=$this->getSentMIMEMessage();
            return true;
        }
    };
    add_filter('pre_http_request',function($prev,$args,$url){
        if ($url!=='https://portal.example.test/?action=wordpressMailBrand') return new WP_Error('blocked');
        return ['response'=>['code'=>200],'body'=>json_encode(['name'=>'Horizon Finance','theme'=>'ocean',
            'logo'=>'iVBORw0KGgoAAAANSUhEUgAAABIAAAASCAIAAADZrBkAAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAG0lEQVQokWNUWd/EQDpgIkPPqLZRbaPa6KoNAG1zAXnVd8X0AAAAAElFTkSuQmCC'])];
    },10,3);
    $settings=['portal'=>'https://portal.example.test','client_id'=>'test'];
    update_user_meta(1,'locale','fr_FR');
    if (!\CoproFinance\Connect\AdminNotice::send('admin@example.test',42,$settings,1))exit(21);
    if (!str_contains($phpmailer->Body,'#123951') || !str_contains($phpmailer->Body,'#87D6E4')
        || !str_contains($phpmailer->Body,'cid:copro-access') || !str_contains($phpmailer->Body,'cid:copro-logo')
        || !str_contains($phpmailer->AltBody,'n° 42') || !str_contains($phpmailer->Subject,'Horizon Finance')
        || substr_count($phpmailer->mails[0],'Content-Disposition: inline')!==2)exit(22);
    update_user_meta(1,'locale','en_GB');
    if (!\CoproFinance\Connect\AdminNotice::send('admin@example.test',42,$settings,1)
        || !str_contains($phpmailer->Body,'lang="en"') || !str_contains($phpmailer->AltBody,'Account #42')
        || substr_count($phpmailer->mails[1],'Content-Disposition: inline')!==2)exit(24);
    if(!wp_mail('admin@example.test','WordPress','Message indépendant') || $phpmailer->AltBody!==''
        || $phpmailer->getAttachments() || $phpmailer->Body!=='Message indépendant')exit(23);
    echo 'WordPress · alerte Connect personnalisée, deux images et texte de secours, envoi suivant indépendant';`)
  assert.match(mailResult,/envoi suivant indépendant/)
  console.log(mailResult)
  const result=run(String.raw`
    require 'wp-load.php';require_once 'wp-admin/includes/admin.php';wp_set_current_user(1);
    $p='copro-finance-connect/copro-finance-connect.php';
    $version=get_plugin_data(WP_PLUGIN_DIR.'/'.$p,false,false)['Version'];
    $label=$version;
    $new='9.0.1';
    $dir=WP_PLUGIN_DIR.'/copro-finance-connect';
    $z=new ZipArchive();
    $z->open(ABSPATH.'essai.zip',ZipArchive::CREATE);
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS)) as $path){
      $name='copro-finance-connect/'.str_replace(chr(92),'/',substr($path->getPathname(),strlen($dir)+1));
      $b=file_get_contents($path->getPathname());
      if($name===$p)$b=str_replace('Version: '.$version,'Version: '.$new,$b);
      $z->addFromString($name,$b);
    }
    $z->close();$bytes=file_get_contents(ABSPATH.'essai.zip');
    $asset='https://github.com/MikaPST/copro-finance/releases/download/v9.0.0/copro-finance-connect.zip';
    add_filter('pre_http_request',function($prev,$args,$url)use(&$label,$asset,$bytes){
        if(str_contains($url,'api.wordpress.org/plugins/update-check')) $body=json_encode(['plugins'=>[],'translations'=>[],'no_update'=>[]]);
        elseif($url==='https://api.github.com/repos/MikaPST/copro-finance/releases/latest') {
            $body=json_encode(['tag_name'=>'v9.0.0','draft'=>false,'prerelease'=>false,'assets'=>[[
              'name'=>'copro-finance-connect.zip','label'=>'Copro Finance Connect '.$label,'state'=>'uploaded',
              'size'=>strlen($bytes),'browser_download_url'=>$asset,'digest'=>'sha256:'.hash('sha256',$bytes)]]]);
        } elseif($url===$asset) $body=$bytes;
        else return new WP_Error('simulation');
        return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>$body,'cookies'=>[]];
    },10,3);
    delete_site_transient('update_plugins');wp_update_plugins();
    $current=get_site_transient('update_plugins');
    if(!isset($current->no_update[$p]))exit(4);
    $label=$new; delete_site_transient('update_plugins');wp_update_plugins();
    $list=get_site_transient('update_plugins');
    if(($list->response[$p]->new_version??null)!==$new)exit(5);
    require_once 'wp-admin/includes/class-wp-upgrader.php';
    // Dans le parcours automatique, WordPress laisse le plugin actif pendant le remplacement.
    define('DOING_CRON',true);
    update_site_option('auto_update_plugins',[$p]);
    $skin=new Automatic_Upgrader_Skin();
    $r=(new Plugin_Upgrader($skin))->upgrade($p);
    if(is_wp_error($r)||!$r){echo join(' ',$skin->get_upgrade_messages());exit(6);}
    if(get_plugin_data(WP_PLUGIN_DIR.'/'.$p,false,false)['Version']!==$new)exit(7);
    if(!is_plugin_active($p))exit(8);
    if(get_option('copro_finance_connect_v1')!==['test'=>'preserve'])exit(9);
    echo 'WordPress '.$wp_version.' · détection et remplacement en place, liaison fictive et activation conservées';`)
  assert.match(result,/activation conservées/)
  console.log(result)
} finally {
  assert.equal(path.dirname(fs.realpathSync(scratch)), fs.realpathSync(testHome))
  fs.rmSync(scratch, { recursive: true, force: true, maxRetries: 3 })
}
