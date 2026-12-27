// Simuler une modification du script sans toucher aux fichiers suivis ni créer de ZIP.
import assert from 'node:assert/strict'
import {createHash} from 'node:crypto'
import {spawnSync} from 'node:child_process'
import {copyFileSync,existsSync,mkdirSync,mkdtempSync,readFileSync,rmSync,statSync,writeFileSync} from 'node:fs'
import {tmpdir} from 'node:os'
import {join,resolve} from 'node:path'

const portable=resolve('.tools/php/php.exe')
const binary=process.env.TEST_PHP||(process.platform==='win32'&&existsSync(portable)?portable:'php')
const php=/[\\/]/.test(binary)?resolve(binary):binary
const dir=mkdtempSync(join(tmpdir(),'copro-readme-'))
const script=join(dir,'bin/install-linux.sh'),readme=join(dir,'README.md')
const run=(option,failure)=>{
 const result=spawnSync(php,['bin/package.php'].concat(option),{cwd:dir,encoding:'utf8',timeout:10000})
 if(result.error)throw result.error
 if(failure){
  assert.notEqual(result.status,0)
  assert.match(result.stderr+result.stdout,failure)
 }else assert.equal(result.status,0,result.stderr)
 assert(!existsSync(join(dir,'dist')))
}
try{
 mkdirSync(join(dir,'bin'))
 copyFileSync('bin/package.php',join(dir,'bin/package.php'))
 const source=readFileSync('bin/install-linux.sh','utf8')+'\n# Test hors ligne\n'
 const digest=createHash('sha256').update(source).digest('hex')
 const original=readFileSync('README.md','utf8')
 const stale=original.replace(/sha256_script=[a-f0-9]{64}/,'sha256_script='+'0'.repeat(64))
 writeFileSync(script,source)
 writeFileSync(readme,stale)
 run('--frozen-readm',/Utilisation/)
 run(['--prepare-readme','--frozen-readme'],/Utilisation/)
 assert.equal(readFileSync(readme,'utf8'),stale)
 for(const newline of ['\n','\r\n']){
  const before=stale.replace(/\r?\n/g,newline)+newline+'Autre empreinte · '+'0'.repeat(64)
  writeFileSync(readme,before)
  run('--frozen-readme',/Empreinte du script Linux/)
  assert.equal(readFileSync(readme,'utf8'),before)
  run('--prepare-readme')
  assert.equal(readFileSync(readme,'utf8'),before.replace('0'.repeat(64),digest))
  const time=statSync(readme).mtimeMs
  run('--prepare-readme')
  assert.equal(statSync(readme).mtimeMs,time,'Une empreinte correcte laisse le fichier intact')
 }
 for(const invalid of [stale+stale,stale.replace('sha256_script=','inconnu='),'# README']){
  writeFileSync(readme,invalid)
  run('--prepare-readme',/Commande Linux/)
  assert.equal(readFileSync(readme,'utf8'),invalid)
 }
 writeFileSync(readme,stale)
 writeFileSync(script,source.replaceAll('\n','\r\n'))
 run('--prepare-readme',/fins de ligne LF/)
 assert.equal(readFileSync(readme,'utf8'),stale)
 console.log('README · empreinte synchronisée, contrôle en lecture seule et refus des commandes ambiguës')
}finally{
 rmSync(dir,{recursive:true,force:true})
}
