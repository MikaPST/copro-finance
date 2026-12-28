// Les chemins doivent être valides aussi dans les ZIP, sans serveur GitHub.
import {readFileSync,existsSync,readdirSync,mkdirSync,writeFileSync,realpathSync} from 'node:fs'
import {execFileSync} from 'node:child_process'
import {dirname,resolve,relative} from 'node:path'
import assert from 'node:assert/strict'
import {createHash} from 'node:crypto'
const documents=['README.md','docs/docker.md','NOTICE.md','SECURITY.md','CONTRIBUTING.md',...readdirSync('docs/wiki').filter(s=>s.endsWith('.md')).map(s=>'docs/wiki/'+s)]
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
// Vérifier les trois parcours visibles, y compris les deux qui créent leur propre .env.
const visible=docker.split(/<details\b|#### Compose avec MariaDB/i)[0]
const profiles=[...visible.matchAll(/```bash\n([\s\S]*?)\n```/g)].map(m=>m[1])
assert.equal(profiles.length,3,'Trois commandes Docker directement accessibles')
const [pc,lan,proxy]=profiles
assert(!pc.includes('.env')&&!pc.includes('COPRO_FINANCE_'),'Boucle locale par défaut')
assert(lan.includes('COPRO_FINANCE_BIND_IP=$ip')&&lan.includes('COPRO_FINANCE_PORT=8589')&&
 lan.includes('COPRO_FINANCE_PORTAL=http://$ip:8589')&&lan.includes('COPRO_FINANCE_ALLOW_HTTP_LAN=1'))
assert(proxy.includes('COPRO_FINANCE_PORTAL=https://$domaine')&&proxy.includes('COPRO_FINANCE_PROXY_CIDR=$proxy/32'))
assert.doesNotMatch(proxy,/COPRO_FINANCE_(?:BIND_IP|ALLOW_HTTP_LAN)/,'Seul le proxy local expose le portail')
for(const file of ['compose.yaml','compose.mariadb.yaml']){
 const url='https://github.com/MikaPST/copro-finance/releases/latest/download/'+file
 const commands=blocks.filter(b=>b.includes('curl -fsSLo compose.yaml '+url))
 if(file==='compose.yaml')assert.deepEqual(commands,profiles,'Trois commandes SQLite visibles')
 else assert.equal(commands.length,1,'Commande MariaDB')
 for(const block of commands){
  if(block===lan||block===proxy){
   assert.match(block,/^\(\n +set -e\n[\s\S]*mkdir -m 700 copro-finance\n +cd \.\/copro-finance\n/)
   assert.match(block,/> \.env\n +docker compose up -d --wait\n[\s\S]*docker compose exec web copro-code\n\)$/)
  }else{
   assert(block.startsWith('mkdir -m 700 copro-finance && cd ./copro-finance &&'),'Un dossier neuf par installation')
   assert(block.endsWith('docker compose up -d --wait &&\ndocker compose exec web copro-code'))
  }
  assert(!block.includes('docker run')&&!block.includes('prepare.php')&&(block.match(/curl /g)||[]).length===1,'Un seul fichier à télécharger')
 }
 const config=read(file)
 assert(config.includes('ghcr.io/mikapst/copro-finance:'+version+'}"'))
 for(const [,name] of config.matchAll(/\$\{(COPRO_FINANCE_\w+)/gm)){
  assert(docker.includes('`'+name+'`'),'Variable manquante '+name)
 }
 for(const [,name] of config.matchAll(/^\s+(MARIADB_\w+|COPRO_FINANCE_\w+):/gm))assert(docker.includes('`'+name+'`'),name)
}
const runBlock=blocks.find(b=>b.includes('docker run -d'))
assert(runBlock?.includes('ghcr.io/mikapst/copro-finance:latest') && runBlock.includes('127.0.0.1:8080:8080'))
assert(runBlock.includes('copro-finance-data:/var/lib/copro-finance')&&runBlock.includes('--cap-drop ALL'))
assert(docker.includes('docker exec copro-finance copro-code')&&!docker.includes('php docker/prepare.php'))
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
