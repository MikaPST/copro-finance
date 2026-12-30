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
const script=join(dir,'bin/install-linux.sh'),guides=['README.md','docs/README.fr.md']
const paths=guides.map(name=>join(dir,name))
const snapshot=()=>paths.map(name=>readFileSync(name,'utf8'))
const write=items=>items.forEach((text,i)=>writeFileSync(paths[i],text))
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
 mkdirSync(join(dir,'docs'))
 const stale=guides.map(name=>readFileSync(name,'utf8').replace(/sha256_script=[a-f0-9]{64}/,'sha256_script='+'0'.repeat(64)))
 writeFileSync(script,source)
 write(stale)
 run('--frozen-readm',/Utilisation/)
 run(['--prepare-readme','--frozen-readme'],/Utilisation/)
 assert.deepEqual(snapshot(),stale)
 for(const newline of ['\n','\r\n']){
  const before=stale.map(text=>text.replace(/\r?\n/g,newline)+newline+'Autre empreinte · '+'0'.repeat(64))
  write(before)
  run('--frozen-readme',/Empreinte du script Linux/)
  assert.deepEqual(snapshot(),before)
  run('--prepare-readme')
  const after=before.map(text=>text.replace('0'.repeat(64),digest))
  assert.deepEqual(snapshot(),after)
  const times=paths.map(path=>statSync(path).mtimeMs)
  run('--prepare-readme')
  assert.deepEqual(paths.map(path=>statSync(path).mtimeMs),times,'Une empreinte correcte laisse les deux fichiers intacts')
  write([after[0],before[1]])
  run('--frozen-readme',/Empreinte du script Linux/)
  assert.deepEqual(snapshot(),[after[0],before[1]])
  run('--prepare-readme')
  assert.deepEqual(snapshot(),after)
 }
 for(const i of [0,1]){
  for(const invalid of [stale[i]+stale[i],stale[i].replace('sha256_script=','inconnu='),'# README']){
   const before=stale.with(i,invalid)
   write(before)
   run('--prepare-readme',/Commande Linux/)
   assert.deepEqual(snapshot(),before,'Valider les deux langues avant de modifier la première')
  }
 }
 write(stale)
 writeFileSync(script,source.replaceAll('\n','\r\n'))
 run('--prepare-readme',/fins de ligne LF/)
 assert.deepEqual(snapshot(),stale)
 console.log('README EN/FR · empreintes synchronisées, contrôle en lecture seule et refus des commandes ambiguës')
}finally{
 rmSync(dir,{recursive:true,force:true})
}
