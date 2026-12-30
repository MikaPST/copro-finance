// Exécuter le véritable installateur hors ligne dans des racines web jetables.
import assert from 'node:assert/strict'
import {execFileSync,spawnSync} from 'node:child_process'
import {lstatSync,mkdirSync,mkdtempSync,readFileSync,readdirSync,rmSync,symlinkSync,writeFileSync} from 'node:fs'
import {tmpdir} from 'node:os'
import {join} from 'node:path'
import {fileURLToPath} from 'node:url'

if(process.platform!=='linux')process.exit(0)
const root=fileURLToPath(new URL('../',import.meta.url))
const home=mkdtempSync(join(tmpdir(),'copro-install-'))
const env={HOME:home,PATH:home+':'+process.env.PATH,LANG:'C.UTF-8'}
function run(cwd,conflict){
 const result=spawnSync('bash',[join(root,'bin/install-linux.sh')],{cwd,env,encoding:'utf8',timeout:15000})
 if(result.error)throw result.error
 assert.equal(result.status,conflict?1:0,result.stderr)
 if(conflict)assert(result.stderr.includes('« '+conflict+' » existe déjà'),result.stderr)
}
try{
 // Le ZIP minimal permet de lancer bin/install.php prepare sans données de résidence.
 execFileSync('php',['-r',`
  $zip=new ZipArchive();
  if ($zip->open($argv[1],ZipArchive::CREATE)!==true) exit(1);
  foreach (['app/Services/Environment.php','app/Services/I18n.php','app/bootstrap.php','app/Http/Installer.php',
      'bin/install.php','config/example.php','public/index.php','public/.htaccess',
      'public/robots.txt','public/assets/style.css'] as $name) $zip->addFile($name,$name);
  if (!$zip->close()) exit(1);
 `,join(home,'fixture.zip')],{cwd:root,env})
 writeFileSync(join(home,'curl'),`#!/bin/bash
set -eu
case "\${!#}" in
  */latest) printf '%s' 'https://github.com/MikaPST/copro-finance/releases/tag/v9.0.0' ;;
  */Copro-Finance-9.0.0.zip) cp "$HOME/fixture.zip" Copro-Finance-9.0.0.zip ;;
  */Copro-Finance-9.0.0.zip.sha256) sha256sum Copro-Finance-9.0.0.zip > Copro-Finance-9.0.0.zip.sha256 ;;
  *) exit 2 ;;
esac
`,{mode:0o700})
 const site=join(home,'site')
 mkdirSync(site)
 mkdirSync(join(site,'.well-known'))
 const keep=['.htaccess','robots.txt','.user.ini','autre.txt']
 for(const name of keep)writeFileSync(join(site,name),'hébergeur '+name)
 run(site)
 for(const name of keep)assert.equal(readFileSync(join(site,name),'utf8'),'hébergeur '+name)
 for(const name of ['assets','index.php'])assert(lstatSync(join(site,name)).isSymbolicLink())
 run(site,'assets')
 const empty=join(home,'neuf')
 mkdirSync(empty)
 run(empty)
 for(const name of ['.htaccess','robots.txt','assets','index.php'])assert(lstatSync(join(empty,name)).isSymbolicLink())
 const other=join(home,'autre')
 mkdirSync(other)
 symlinkSync('cible-absente',join(other,'index.php'))
 run(other,'index.php')
 assert.deepEqual(readdirSync(other),['index.php'])
 assert(lstatSync(join(other,'index.php')).isSymbolicLink())
 console.log('Installation Linux · racine neuve, fichiers existants, conflits et liens cassés vérifiés.')
}finally{
 rmSync(home,{recursive:true,force:true})
}
