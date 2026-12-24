// Les chemins doivent être valides aussi dans les ZIP, sans serveur GitHub.
import {readFileSync,existsSync,readdirSync,mkdirSync,writeFileSync} from 'node:fs'
import {dirname,resolve,relative} from 'node:path'
import assert from 'node:assert/strict'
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
// Recréer ces fichiers à chaque changement de version avec node tests/docs.mjs --badges.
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
 if(process.argv.includes('--badges')){
  mkdirSync('docs/badges',{recursive:true})
  writeFileSync(file,svg)
 }
 assert.equal(read(file).replaceAll('\r\n','\n'),svg,'Actualisez les badges avec node tests/docs.mjs --badges')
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
const readme=read('README.md')
const docker=readme.split('### Docker\n')[1]?.split('## Une place pour chaque membre')[0]
assert(docker,'Section Docker absente')
const image='ghcr.io/mikapst/copro-finance:'+version
assert(docker.includes('docker pull '+image+' &&')&&docker.includes('docker run -d'))
assert(docker.includes(image+' php docker/prepare.php sqlite'))
assert(docker.includes('COPRO_FINANCE_INSTALL_TOKEN_FILE=/var/lib/copro-finance/docker-sqlite/installation'))
assert.equal(docker.split('```yaml\n')[1]?.split('```')[0].trim(),read('compose.yaml').trim(),'Exemple Compose différent du fichier livré')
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
