// Les chemins doivent être valides aussi dans les ZIP, sans serveur GitHub.
import {readFileSync,existsSync,readdirSync,mkdirSync,writeFileSync,realpathSync} from 'node:fs'
import {execFileSync} from 'node:child_process'
import {dirname,resolve,relative} from 'node:path'
import assert from 'node:assert/strict'
import {createHash} from 'node:crypto'
const guides=['README.md','docs/README.fr.md']
// Une rubrique par ligne. Le sommaire sert aussi de page d'accueil sur GitHub.
const wikiPairs=[
 ['README.md','README.fr.md'],
 ['installation.md','installer.md'],
 ['languages.md','langues.md'],
 ['access.md','acces.md'],
 ['getting-started.md','demarrer.md'],
 ['documents.md','import-et-publication.md'],
 ['redaction.md','masques.md'],
 ['finances.md','comptes.md'],
 ['council.md','coordination.md'],
 ['meetings.md','assemblee.md'],
 ['publishing.md','publier.md'],
 ['ai-assistants.md','assistants.md'],
 ['maintenance.en.md','maintenance.md'],
 ['faq.md','questions.md']
]
const wikiFiles=readdirSync('docs/wiki').filter(s=>s.endsWith('.md'))
const documents=[...guides,'docs/docker.md','NOTICE.md','SECURITY.md','CONTRIBUTING.md',...wikiFiles.map(s=>'docs/wiki/'+s)]
const read=f=>readFileSync(f,'utf8')
assert.deepEqual(wikiPairs.flat().sort(),wikiFiles.sort(),'Chaque page du wiki doit avoir un équivalent dans l’autre langue')
for(const [locale,guide] of guides.entries()){
 const home=wikiPairs[0][locale]
 const source=read(guide)
 const folder=locale?'wiki/':'docs/wiki/'
 assert(source.includes('href="'+folder+home+'"'),guide+' · lien du menu vers le wiki')
 const pages=new Set(wikiPairs.map(pair=>pair[locale]))
 const index=read('docs/wiki/'+home)
 for(const pair of wikiPairs){
  const name=pair[locale],alternate=pair[1-locale]
  const text=read('docs/wiki/'+name).replaceAll('\r\n','\n')
  const [header,...body]=text.split('\n')
  const toggle=locale?'[English]('+alternate+') · **Français**':'**English** · [Français]('+alternate+')'
  assert(header.endsWith(toggle),name+' · sélecteur attendu vers '+alternate)
  if(name!==home){
   assert(header.startsWith('[Wiki]('+home+')'),name+' · retour au sommaire')
   assert(index.includes(']('+name+')')||index.includes(']('+name+'#'),home+' · rubrique absente '+name)
  }
  for(const [,target] of body.join('\n').matchAll(/\]\(([^/#)]+\.md)(?:#|\))/g)){
   assert(pages.has(target),name+' · changement de langue involontaire vers '+target)
  }
 }
 for(const [,target] of source.matchAll(/(?:\]\(|href=")(?:docs\/)?wiki\/([^#")]+\.md)/g)){
  assert(pages.has(target),guide+' · langue du lien vers '+target)
 }
}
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
 for(const guide of guides)assert(read(guide).includes('src="'+relative(dirname(guide),file).replaceAll('\\','/')+'"'),guide+' · '+file)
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
const scriptHash=createHash('sha256').update(readFileSync(new URL('../bin/install-linux.sh',import.meta.url))).digest('hex')
const composeFiles=['compose.yaml','compose.mariadb.yaml'].map(read)
function checkInstall(readme,locale){
 const [title,end,ip]=locale==='fr'
  ? ['Installation classique','Mettre à jour une installation classique','IP-DU-SERVEUR']
  : ['Standard installation','Update a standard installation','SERVER-IP']
 const install=readme.split('### '+title+'\n')[1]?.split('## '+end+'\n')[0]
 assert(install,'Parcours d’installation absent')
 const docker=install.split('### Docker\n')[1]
 assert(docker,'Section Docker absente')
 const blocks=[...install.matchAll(/```bash\n([\s\S]*?)\n```/g)].map(match=>match[1])
 for(const block of blocks)assert.doesNotMatch(block,/(?:\/v|copro-finance[:-])\d+\.\d+/i,'Version figée dans une commande d’installation')
 const launchers=blocks.filter(b=>b.includes('/main/bin/install-linux.sh'))
 assert.equal(launchers.length,1,'Une seule commande d’installation Linux est attendue')
 const [launcher]=launchers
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
 // Une commande par mode, aucun répertoire ni fichier de configuration à préparer.
 const visible=docker.split(/<details\b/i)[0]
 const profiles=[...visible.matchAll(/```bash\n([\s\S]*?)\n```/g)].map(m=>m[1])
 assert.equal(profiles.length,2,'Une commande native et une commande Compose')
 const [runBlock,compose]=profiles
 assert(runBlock.includes('docker run -d')&&runBlock.includes('ghcr.io/mikapst/copro-finance:latest'))
 assert(runBlock.includes('-v "${COPRO_FINANCE_DATA_DIR:-$PWD}:/var/lib/copro-finance"')&&runBlock.includes('-u 0'))
 assert(visible.includes('export COPRO_FINANCE_DATA_DIR=')&&visible.includes('\nCOPRO_FINANCE_DATA_DIR='))
 assert(runBlock.includes('-p 8080:8080'),'Port par défaut sur l’hôte et le conteneur')
 assert(!profiles.some(s=>/mkdir|chown|chmod|prepare\.php|read -|\$IP|\$DIR| -e |--env|COPRO_FINANCE_PORT/.test(s)||s.split('\n').length>4))
 assert.equal(compose,'docker compose up -d')
 assert(visible.includes('-p 8589:8080 -e COPRO_FINANCE_PORT=8589')&&visible.includes('\nCOPRO_FINANCE_PORT=8589\n'))
 assert(visible.includes('http://'+ip+':8080')&&visible.includes('http://localhost:8080/'))
 assert(visible.includes('/releases/latest/download/compose.yaml')&&visible.includes('/releases/latest/download/compose.mariadb.yaml'))
 assert(visible.includes('compose.mariadb.yaml')&&visible.includes('docker exec copro-finance copro-code'))
 for(const config of composeFiles){
  assert(config.includes('ghcr.io/mikapst/copro-finance:'+version+'}"'))
  for(const [,name] of config.matchAll(/\$\{(COPRO_FINANCE_\w+)/gm))assert(visible.includes('| `'+name+'` |'),'Variable absente du tableau '+name)
  for(const [,name] of config.matchAll(/^\s+(MARIADB_\w+|COPRO_FINANCE_\w+):/gm))assert(docker.includes('`'+name+'`'),name)
 }
}
const [en,fr]=guides.map(name=>read(name).replaceAll('\r\n','\n'))
assert(en.split('</div>')[0].includes('<a href="docs/README.fr.md" lang="fr">Français</a>'),'Lien vers le README français absent de l’en-tête')
assert(fr.split('</div>')[0].includes('<a href="../README.md" lang="en">English</a>'),'Lien vers le README anglais absent de l’en-tête')
checkInstall(en,'en')
checkInstall(fr,'fr')
const commands=text=>[...text.matchAll(/^```(?:bash|dotenv)\n[\s\S]*?\n```$/gm)].map(m=>m[0])
assert.deepEqual(commands(en),commands(fr),'Commandes différentes entre les deux README')
const settings=text=>[...text.matchAll(/^\| `(?:COPRO_FINANCE_|MARIADB_|COMPOSE_).*$/gm)].map(m=>m[0].split('|').slice(1,3).join('|').match(/`[^`]+`/g))
assert.deepEqual(settings(en),settings(fr),'Variables ou valeurs Docker différentes entre les deux README')
const shots=['installation','vue-ensemble','depenses','mobile','documents','actions','budgets','comparatifs','revue','travaux','mcp','contacts']
const paths=new Set()
for(const [locale,body,prefix] of [['fr',fr,''],['en',en,'docs/']]){
 const gallery=prefix+'captures/portail/'
 const header=body.split('\n## ')[0]
 assert(header.includes(prefix+'captures/copro-finance.png'),'Bandeau manquant')
 for(const shot of [...shots,'connect-'+locale]){
  const localized=locale==='en'&&!['revue','travaux','mcp','contacts','connect-en'].includes(shot)
  const name=shot+(localized?'-en':'')+'.png'
  const path=gallery+name
  assert(body.includes(path),path)
  if(shot==='vue-ensemble'||shot==='mobile'){
   assert(header.includes('href="'+path+'"')&&header.includes('src="'+path+'"'),'Aperçu cliquable absent · '+path)
  }
  paths.add('docs/captures/portail/'+name)
 }
}
for(const path of [...paths,'docs/captures/copro-finance.png']){
 const data=readFileSync(path)
 assert.equal(data.readUInt32BE(0),0x89504e47)
 const width=data.readUInt32BE(16),height=data.readUInt32BE(20)
 assert(path.endsWith('/copro-finance.png')?width>=1440&&width>=height*2:width>=400&&height>=750,path)
}
assert(read('LICENSE').includes('GNU AFFERO GENERAL PUBLIC LICENSE'))
assert(read('wordpress-integration/copro-finance-connect/LICENSE.txt').includes('Version 2, June 1991'))
console.log('README anglais et français, '+wikiPairs.length+' paires de pages du wiki, '+total+' liens internes, '+paths.size+' captures, un bandeau et deux licences vérifiés.')
