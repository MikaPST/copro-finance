// Les chemins doivent être valides aussi dans les ZIP, sans serveur GitHub.
import {readFileSync,existsSync,readdirSync,mkdirSync,writeFileSync,realpathSync} from 'node:fs'
import {execFileSync} from 'node:child_process'
import {dirname,resolve,relative} from 'node:path'
import assert from 'node:assert/strict'
import {createHash} from 'node:crypto'
const documents=['README.md','NOTICE.md','SECURITY.md','CONTRIBUTING.md',...readdirSync('docs/wiki').filter(s=>s.endsWith('.md')).map(s=>'docs/wiki/'+s)]
const read=f=>readFileSync(f,'utf8')
const version=read('app/version.php').match(/return '([0-9.]+(?:-[a-zA-Z0-9.-]+)?)'/)[1]
const wordpress=read('wordpress-integration/copro-finance-connect/copro-finance-connect.php')
 .match(/Requires at least: ([\d.]+)/)[1]
const badges=[
 ['version','Version','v'+version,'146656'],
 ['licence','Licence','AGPL-3.0-only','44556b'],
 ['php','PHP','8.5','6469a2'],
 ['stockage','SQLite','MariaDB','146656'],
 ['docker','Docker','linux/amd64','1266a4'],
 ['wordpress','WordPress',wordpress+'+','206e8b']
]
// La préparation précède le commit. Sans option, vérifier aussi les ZIP extraits en lecture seule.
const prepare=process.argv.includes('--prepare-release')||process.argv.includes('--badges')
if(prepare){
 assert.equal(realpathSync('.'),realpathSync(new URL('../',import.meta.url)),'Préparez la livraison depuis la racine des sources')
 const portable=resolve('.tools/php/php.exe')
 const php=process.env.TEST_PHP||(process.platform==='win32'&&existsSync(portable)?portable:'php')
 execFileSync(php,['bin/package.php','--prepare-readme'],{stdio:'inherit'})
}
for(const [id,left,right,tone] of badges){
 const file='docs/badges/'+id+'.svg'
 const width=s=>Math.ceil(s.length*6.6)+14
 const x=width(left),w=x+width(right)
 const svg=`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="20" role="img" aria-label="${left} · ${right}">
  <title>${left} · ${right}</title>
  <clipPath id="corners"><rect width="${w}" height="20" rx="4"/></clipPath>
  <g clip-path="url(#corners)">
    <path fill="#303941" d="M0 0h${x}v20H0z"/>
    <path fill="#${tone}" d="M${x} 0H${w}v20H${x}z"/>
  </g>
  <g fill="#fff" font-family="Verdana,DejaVu Sans,sans-serif" font-size="11" text-anchor="middle">
    <text x="${x/2}" y="14">${left}</text>
    <text x="${(w+x)/2}" y="14">${right}</text>
  </g>
</svg>
`
 if(prepare){
  mkdirSync('docs/badges',{recursive:true})
  writeFileSync(file,svg)
 }
 assert.equal(read(file).replaceAll('\r\n','\n'),svg,'Actualisez les badges avec node tests/docs.mjs --prepare-release')
 assert(read('README.md').includes('src="'+file+'"'))
}
let total=0
for(const file of documents){
 const text=read(file)
 const links=[...text.matchAll(/\]\(([^)]+)\)|(?:href|src)="([^"]+)"/g)]
 for(const [,md,html] of links){
  const link=md||html
  if(/^https?:\/\//.test(link))continue
  const [name,anchor]=link.split('#')
  const target=resolve(dirname(file),name||file.split('/').pop())
  assert(!relative('.',target).startsWith('..')&&existsSync(target),file+' → '+link)
  if(anchor){
   const headings=read(target).split('\n').filter(l=>/^#+ /.test(l)).map(l=>l.replace(/^#+ /,'').toLowerCase().replace(/[^\p{L}0-9 -]/gu,'').replaceAll(' ','-'))
   assert(headings.includes(decodeURIComponent(anchor)),file+' → '+link)
  }
  total++
 }
}
const readme=read('README.md').replaceAll('\r\n','\n')
const install=readme.split('### Installation classique\n')[1]?.split('## Une place pour chaque membre')[0]
assert(install,'Parcours d’installation absent')
const docker=install.split('### Docker\n')[1]
assert(docker,'Section Docker absente')
const blocks=[...install.matchAll(/```bash\n([\s\S]*?)\n```/g)].map(match=>match[1])
for(const block of blocks)assert.doesNotMatch(block,/(?:\/v|copro-finance[:-])\d+\.\d+/i,'Version figée dans une commande d’installation')
const launchers=blocks.filter(b=>b.includes('/main/bin/install-linux.sh'))
assert.equal(launchers.length,1,'Une seule commande d’installation Linux est attendue')
const [launcher]=launchers
const scriptHash=createHash('sha256').update(readFileSync(new URL('../bin/install-linux.sh',import.meta.url))).digest('hex')
assert.equal(launcher.match(/sha256_script=([a-f0-9]{64}) &&\n/)?.[1],scriptHash,'Empreinte du script Linux à actualiser dans le README')
assert.equal(launcher,`(
  f=$(mktemp) && trap 'rm -f -- "$f"' EXIT &&
  curl -qfsSLo "$f" \\
    https://raw.githubusercontent.com/MikaPST/copro-finance/main/bin/install-linux.sh &&
  sha256_script=${scriptHash} &&
  printf '%s  %s\\n' "$sha256_script" "$f" | sha256sum -c - && bash "$f"
)`,'La commande Linux doit contrôler le script avant de le lancer')
const classic=blocks.find(b=>b.includes('php bin/install.php prepare'))
assert(classic?.includes('$base/latest')&&classic.includes('mkdir copro-finance'))
assert(classic.includes(`trap 'rm -f -- "$zip" "$zip.sha256"' EXIT`),'Nettoyage du ZIP et de son empreinte manquant')
assert.match(classic,/set -e[\s\S]*sha256sum --check --strict "\$zip\.sha256"[\s\S]*unzip -q "\$zip"[\s\S]*php bin\/install\.php prepare/)
for(const engine of ['sqlite','mariadb']){
 const block=blocks.find(b=>b.includes('php docker/prepare.php '+engine)&&b.includes('docker compose up'))
 assert(block?.includes('/releases/latest/download/compose.yaml'),'Fichier Compose stable absent pour '+engine)
 const imageLine='image="$(docker compose config --images web)"'
 assert(block.includes(imageLine)&&block.includes('COPRO_FINANCE_SECRETS_DIR=/secrets "$image"'))
 if(engine==='mariadb'){
  assert(block.includes('v${image##*:}')&&block.indexOf(imageLine)<block.indexOf('.env.mariadb.example'),'Lire la version du portail avant d’ajouter MariaDB')
 }
}
const image='ghcr.io/mikapst/copro-finance:latest'
assert(docker.includes('docker pull '+image+' &&')&&docker.includes('docker run -d'))
assert(docker.includes(image+' php docker/prepare.php sqlite'))
assert(docker.includes('COPRO_FINANCE_INSTALL_TOKEN_FILE=/var/lib/copro-finance/docker-sqlite/installation'))
const manual=read('compose.yaml').trim().replace('ghcr.io/mikapst/copro-finance:'+version,image)
assert.equal(docker.split('```yaml\n')[1]?.split('```')[0].trim(),manual,'Exemple Compose différent du fichier livré hors tag latest')
const shots=['installation','vue-ensemble','depenses','mobile','documents','actions','budgets','comparatifs','revue','travaux','mcp','contacts']
for(const shot of shots){
 const path='docs/captures/portail/'+shot+'.png'
 assert(readme.includes(path))
 const data=readFileSync(path)
 assert.equal(data.readUInt32BE(0),0x89504e47)
 assert(data.readUInt32BE(16)>=400 && data.readUInt32BE(20)>=750)
}
assert(read('LICENSE').includes('GNU AFFERO GENERAL PUBLIC LICENSE'))
assert(read('wordpress-integration/copro-finance-connect/LICENSE.txt').includes('Version 2, June 1991'))
console.log(total+' liens internes, '+shots.length+' captures et deux licences vérifiés.')
